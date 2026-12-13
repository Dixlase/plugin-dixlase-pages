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

use App\Contracts\TranslationResolver;
use App\Enums\ContentEditorType;
use App\Enums\ContentStatus;
use App\Enums\ContentStorageType;
use App\Enums\MemberRole;
use App\Models\Member;
use App\Models\SiteSetting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Plugins\DixlasePages\App\Models\DixlasePagesPage;
use Plugins\DixlasePages\App\Models\DixlasePagesPageSetting;
use Tests\TestCase;

/**
 * The editor built from core's shared parts (#149): the publish settings,
 * the source language and the preview frame
 */
class SharedEditorPartsTest extends TestCase
{
    use RefreshDatabase;

    private Member $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $_ENV['INSTALLED'] = 'true';
        $_SERVER['INSTALLED'] = 'true';

        // Pin a 32-byte AES-256-CBC key so the session encrypter does not
        // depend on the APP_KEY of the environment the suite runs in.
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

        // The admin views use core's view namespaces, which are registered
        // by providers this test does not boot (as in FileContentPublishTest).
        $this->app['view']->addNamespace('components', base_path('resources/views/components'));
        $this->app['view']->addNamespace('admin', base_path('resources/views/admin'));
        $this->app['view']->addNamespace('layouts', base_path('resources/views/layouts'));
        $this->app['view']->addNamespace('themes', __DIR__.'/../../stubs/theme');

        // Dates in the forms below are wall clocks of the display timezone;
        // UTC keeps them equal to the stored values.
        config(['app.display_timezone' => 'UTC']);
        SiteSetting::setValue('display_timezone', 'UTC');

        $this->admin = Member::factory()->create(['role' => MemberRole::ADMIN]);
    }

    public function test_a_published_page_keeps_the_date_it_is_given(): void
    {
        $page = $this->page(ContentStatus::PUBLISHED, now()->subDays(3)->startOfMinute());
        $date = now()->subDays(10)->startOfMinute();

        $this->actingAs($this->admin, 'member')
            ->patch(route('dixlase-pages::admin.pages.update', $page), $this->form('published', $date->format('Y-m-d\TH:i')))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertTrue($date->equalTo($page->fresh()->published_at));
        $this->assertTrue($page->fresh()->isPublished());
    }

    public function test_a_page_published_without_a_date_goes_on_the_site_now(): void
    {
        $this->actingAs($this->admin, 'member')
            ->post(route('dixlase-pages::admin.pages.store'), ['slug' => 'fresh', 'editor_type' => 'markdown'] + $this->form('published', ''))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $page = DixlasePagesPage::where('slug', 'fresh')->firstOrFail();
        $this->assertNotNull($page->published_at);
        $this->assertTrue($page->isPublished());
        $this->assertSame(1, DixlasePagesPage::published()->count());
    }

    public function test_a_published_page_saved_without_a_date_elsewhere_gets_one(): void
    {
        $page = DixlasePagesPage::create([
            'slug' => 'imported',
            'lang' => 'en',
            'title' => 'Imported',
            'content' => 'Body',
            'storage_type' => ContentStorageType::DATABASE,
            'editor_type' => ContentEditorType::MARKDOWN,
            'status' => ContentStatus::PUBLISHED,
        ]);

        $this->assertNotNull($page->published_at);
        $this->assertTrue($page->isPublished());
    }

    public function test_a_member_who_may_not_publish_saves_drafts_only(): void
    {
        DixlasePagesPageSetting::setValue('publish_min_role', MemberRole::ADMIN->value);
        $editor = Member::factory()->create(['role' => MemberRole::EDITOR]);
        $page = $this->page(ContentStatus::DRAFT, null);

        $html = $this->actingAs($editor, 'member')
            ->get(route('dixlase-pages::admin.pages.edit', $page))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('<option value="draft"', $html);
        $this->assertStringNotContainsString('<option value="published"', $html);

        $this->actingAs($editor, 'member')
            ->patch(route('dixlase-pages::admin.pages.update', $page), $this->form('published', ''))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(ContentStatus::DRAFT, $page->fresh()->status);
    }

    public function test_the_publish_date_field_shows_for_a_draft_too(): void
    {
        $page = $this->page(ContentStatus::DRAFT, null);

        $html = $this->actingAs($this->admin, 'member')
            ->get(route('dixlase-pages::admin.pages.edit', $page))
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression('/<input(?=[^>]*type="datetime-local")(?=[^>]*name="published_at")[^>]*>/', $html);
    }

    public function test_an_update_without_a_language_keeps_the_page_language(): void
    {
        $page = $this->page(ContentStatus::DRAFT, null, 'fr');
        $form = $this->form('draft', '');
        unset($form['lang']);

        $this->actingAs($this->admin, 'member')
            ->patch(route('dixlase-pages::admin.pages.update', $page), $form)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('fr', $page->fresh()->lang);
    }

    public function test_changing_to_a_language_with_no_translation_needs_the_confirmation(): void
    {
        $this->bindResolver();
        $page = $this->page(ContentStatus::DRAFT, null, 'en');

        $this->actingAs($this->admin, 'member')
            ->patch(route('dixlase-pages::admin.pages.update', $page), ['lang' => 'ja'] + $this->form('draft', ''))
            ->assertRedirect()
            ->assertSessionHasErrors('lang');
        $this->assertSame('en', $page->fresh()->lang);
    }

    public function test_a_confirmed_change_to_a_language_with_no_translation_is_saved(): void
    {
        $this->bindResolver();
        $page = $this->page(ContentStatus::DRAFT, null, 'en');

        $this->actingAs($this->admin, 'member')
            ->patch(route('dixlase-pages::admin.pages.update', $page), ['lang' => 'ja', 'confirm_lang_change' => '1'] + $this->form('draft', ''))
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->assertSame('ja', $page->fresh()->lang);
    }

    public function test_changing_to_a_translated_language_moves_the_translation_to_the_old_one(): void
    {
        $resolver = $this->bindResolver();
        $page = $this->page(ContentStatus::DRAFT, null, 'en');
        $resolver->store($page, 'title', 'Japanese title', 'ja');

        $this->actingAs($this->admin, 'member')
            ->patch(route('dixlase-pages::admin.pages.update', $page), ['lang' => 'ja'] + $this->form('draft', ''))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('ja', $page->fresh()->lang);
        $this->assertSame(['en' => 'Japanese title'], $resolver->all($page, 'title'));
    }

    public function test_the_preview_frame_marks_what_the_editor_fills(): void
    {
        $page = $this->page(ContentStatus::DRAFT, null);

        $html = view('dixlase-pages::admin.pages.preview-frame', [
            'page' => $page,
            'initialRenderedContent' => '<p>Body</p>',
        ])->render();

        $this->assertMatchesRegularExpression('/<h1[^>]*data-preview-title/', $html);
        $this->assertMatchesRegularExpression('/<div[^>]*data-preview-content/', $html);
    }

    private function page(ContentStatus $status, mixed $publishedAt, string $lang = 'en'): DixlasePagesPage
    {
        return DixlasePagesPage::create([
            'slug' => 'about',
            'lang' => $lang,
            'title' => 'About',
            'content' => 'Body',
            'storage_type' => ContentStorageType::DATABASE,
            'editor_type' => ContentEditorType::MARKDOWN,
            'status' => $status,
            'published_at' => $publishedAt,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function form(string $status, string $publishedAt): array
    {
        return [
            'title' => 'About',
            'slug' => 'about',
            'content' => 'Body',
            'storage_type' => 'database',
            'status' => $status,
            'published_at' => $publishedAt,
            'lang' => 'en',
        ];
    }

    /**
     * A translation store kept in memory, standing in for a translation
     * provider
     */
    private function bindResolver(): TranslationResolver
    {
        $resolver = new class implements TranslationResolver
        {
            /** @var array<string, array<string, mixed>> */
            private array $values = [];

            public function resolve(Model $model, string $field, string $locale): mixed
            {
                return $this->values[$this->key($model, $field)][$locale] ?? null;
            }

            public function store(Model $model, string $field, mixed $value, string $locale): void
            {
                $this->values[$this->key($model, $field)][$locale] = $value;
            }

            public function all(Model $model, string $field): array
            {
                return $this->values[$this->key($model, $field)] ?? [];
            }

            public function exists(Model $model, string $field, string $locale): bool
            {
                return array_key_exists($locale, $this->values[$this->key($model, $field)] ?? []);
            }

            public function delete(Model $model, string $field, ?string $locale = null): void
            {
                if ($locale === null) {
                    unset($this->values[$this->key($model, $field)]);

                    return;
                }
                unset($this->values[$this->key($model, $field)][$locale]);
            }

            public function getAvailableLocales(Model $model): array
            {
                return [];
            }

            public function copy(Model $source, Model $target, ?array $fields = null, ?array $locales = null): void {}

            private function key(Model $model, string $field): string
            {
                return $model->getMorphClass().':'.$model->getKey().':'.$field;
            }
        };

        $this->app->instance(TranslationResolver::class, $resolver);

        return $resolver;
    }
}
