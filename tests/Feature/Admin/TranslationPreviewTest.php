<?php

/**
 * This file is part of Dixlase Pages.
 *
 * Copyright (C) 2026 exc-D inc. and Dixlase contributors
 * https://exc-d.com
 *
 * Dixlase Pages is dual-licensed. You may use this file under either:
 *
 *   (a) the GNU General Public License version 3 or later, as published
 *       by the Free Software Foundation; or
 *
 *   (b) a commercial license agreement obtained from exc-D inc.
 *
 * Unless you have entered into a commercial license agreement, this
 * file is governed by the GPL terms below.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

namespace Plugins\DixlasePages\Tests\Feature\Admin;

use App\Enums\MemberRole;
use App\Models\Member;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Plugins\DixlasePages\App\Models\DixlasePagesPage;
use Tests\TestCase;

/**
 * Covers the translation editor's "Preview" endpoint for pages. The
 * translation editor (a separate provider plugin) POSTs `locale`,
 * `translatable_type`, `translatable_id` and every `fields[*]` here as
 * the FormData of the editor form; the handler primes a per-request
 * overlay on the loaded page and renders the page view.
 */
class TranslationPreviewTest extends TestCase
{
    use RefreshDatabase;

    private Member $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $_ENV['INSTALLED'] = 'true';
        $_SERVER['INSTALLED'] = 'true';

        $rawKey = random_bytes(32);
        config([
            'app.key' => 'base64:'.base64_encode($rawKey),
            'app.cipher' => 'AES-256-CBC',
        ]);
        $this->app->instance('encrypter', new \Illuminate\Encryption\Encrypter($rawKey, 'AES-256-CBC'));

        Artisan::call('migrate', [
            '--path' => 'plugins/DixlasePages/database/migrations',
            '--realpath' => false,
        ]);

        $this->app->register(\Plugins\DixlasePages\App\Providers\DixlasePagesServiceProvider::class);

        $adminUrl = (string) config('admin.admin_url', 'admin');
        $router = app('router');
        $router->group([
            'prefix' => $adminUrl,
            'middleware' => ['web', 'auth:member'],
        ], function () {
            include base_path('plugins/DixlasePages/routes/admin.php');
        });
        $router->getRoutes()->refreshNameLookups();
        $router->getRoutes()->refreshActionLookups();

        // Register the view namespaces the admin views and the front view
        // reach for (as in AdminGetRoutesSmokeTest / PreviewEmptyInputTest).
        $this->app['view']->addNamespace('components', base_path('resources/views/components'));
        $this->app['view']->addNamespace('admin', base_path('resources/views/admin'));
        $this->app['view']->addNamespace('layouts', base_path('resources/views/layouts'));
        $this->app['view']->addNamespace('themes', __DIR__.'/../../stubs/theme');

        $this->admin = Member::factory()->create(['role' => MemberRole::ADMIN]);
    }

    protected function tearDown(): void
    {
        $_ENV['INSTALLED'] = 'false';
        $_SERVER['INSTALLED'] = 'false';
        parent::tearDown();
    }

    private function createPage(array $attrs = []): DixlasePagesPage
    {
        return DixlasePagesPage::factory()->published()->create(array_merge([
            'slug' => 'about',
            'lang' => 'en',
            'title' => 'About us',
            'content' => '<p>Stored primary-locale content.</p>',
        ], $attrs));
    }

    public function test_the_preview_renders_the_submitted_translation_values(): void
    {
        $page = $this->createPage();

        $response = $this->actingAs($this->admin, 'member')
            ->post(route('dixlase-pages::admin.pages.translation-preview'), [
                'locale' => 'ja',
                'translatable_type' => 'dixlase-pages:page',
                'translatable_id' => $page->id,
                'fields' => [
                    'title' => '会社について (preview)',
                    'content' => '<p>プレビュー中の本文</p>',
                ],
            ]);

        $response->assertStatus(200);
        $response->assertSee('会社について (preview)', false);
        $response->assertSee('プレビュー中の本文', false);
        // The stored primary-locale copy is not what the preview shows.
        $response->assertDontSee('Stored primary-locale content.', false);
        // Crawler and cache headers mark this as an unpublished preview.
        $this->assertSame('noindex, nofollow', $response->headers->get('X-Robots-Tag'));
        $this->assertSame('no-store, private', $response->headers->get('Cache-Control'));
    }

    public function test_the_preview_does_not_write_anything_to_the_stored_translation(): void
    {
        $page = $this->createPage();

        $this->actingAs($this->admin, 'member')
            ->post(route('dixlase-pages::admin.pages.translation-preview'), [
                'locale' => 'ja',
                'translatable_type' => 'dixlase-pages:page',
                'translatable_id' => $page->id,
                'fields' => [
                    'title' => '保存されない',
                    'content' => '<p>保存されない本文</p>',
                ],
            ])
            ->assertStatus(200);

        $fresh = DixlasePagesPage::find($page->id);
        // Primary-locale (source) columns are untouched. getRawOriginal()
        // reads straight from the attributes loaded at hydration, so it
        // bypasses the TranslatableTrait / overlay / cast machinery.
        $this->assertSame('About us', $fresh->getRawOriginal('title'));
        $this->assertSame('<p>Stored primary-locale content.</p>', $fresh->getRawOriginal('content'));
    }

    public function test_an_empty_field_falls_back_to_the_primary_locale_value(): void
    {
        $page = $this->createPage();

        // The translator has typed a title but left content empty in the
        // editor. The preview should show the primary-locale content in
        // place of the missing translation, same as the site would.
        $response = $this->actingAs($this->admin, 'member')
            ->post(route('dixlase-pages::admin.pages.translation-preview'), [
                'locale' => 'ja',
                'translatable_type' => 'dixlase-pages:page',
                'translatable_id' => $page->id,
                'fields' => [
                    'title' => 'タイトルだけ翻訳',
                    'content' => '',
                ],
            ]);

        $response->assertStatus(200);
        $response->assertSee('タイトルだけ翻訳', false);
        $response->assertSee('Stored primary-locale content.', false);
    }

    public function test_an_unknown_page_id_returns_404(): void
    {
        $this->actingAs($this->admin, 'member')
            ->post(route('dixlase-pages::admin.pages.translation-preview'), [
                'locale' => 'ja',
                'translatable_type' => 'dixlase-pages:page',
                'translatable_id' => 999999,
                'fields' => ['title' => 'x'],
            ])
            ->assertStatus(404);
    }

    public function test_a_non_pages_type_is_rejected(): void
    {
        $page = $this->createPage();

        $this->actingAs($this->admin, 'member')
            ->postJson(route('dixlase-pages::admin.pages.translation-preview'), [
                'locale' => 'ja',
                'translatable_type' => 'dixlase-blog:post',
                'translatable_id' => $page->id,
                'fields' => ['title' => 'x'],
            ])
            ->assertStatus(422);

        // No side effect even on a rejected request.
        $this->assertSame('About us', DixlasePagesPage::find($page->id)->getRawOriginal('title'));
    }

    public function test_an_unsupported_locale_is_rejected(): void
    {
        $page = $this->createPage();

        // 'zz' passes the `max:10` validation but is not in
        // LocaleHelper::supportedLocales(), so the controller's own
        // supported-locale check rejects it with 422.
        $this->actingAs($this->admin, 'member')
            ->postJson(route('dixlase-pages::admin.pages.translation-preview'), [
                'locale' => 'zz',
                'translatable_type' => 'dixlase-pages:page',
                'translatable_id' => $page->id,
                'fields' => ['title' => 'x'],
            ])
            ->assertStatus(422);

        $this->assertSame('About us', DixlasePagesPage::find($page->id)->getRawOriginal('title'));
    }
}
