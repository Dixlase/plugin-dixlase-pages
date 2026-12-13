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

use App\Enums\ContentStorageType;
use App\Enums\MemberRole;
use App\Models\Member;
use App\Models\SiteSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Plugins\DixlasePages\App\Models\DixlasePagesPage;
use Tests\TestCase;

/**
 * A saved page can change its storage method (#151): saving moves its
 * body, CSS and JavaScript between the database and its files. Simple
 * mode offers no choice and keeps the page where it is.
 */
class StorageTypeChangeTest extends TestCase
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

        // File-stored pages must never write into the real storage tree.
        Storage::fake('local');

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

        // File storage is offered in the advanced admin mode.
        SiteSetting::setValue('admin_mode', '1');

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

    public function test_a_database_page_moves_to_files_with_its_css_and_javascript(): void
    {
        $page = $this->createPage('database');

        $this->update($page, ['storage_type' => 'file']);

        $this->assertSame(ContentStorageType::FILE, $page->fresh()->storage_type);
        Storage::disk('local')->assertExists('dixlase-pages/about.html');
        Storage::disk('local')->assertExists('dixlase-pages/about.css');
        Storage::disk('local')->assertExists('dixlase-pages/about.js');
        $this->assertSame('<p>Body</p>', Storage::disk('local')->get('dixlase-pages/about.html'));
        $this->assertSame('p { color: red; }', Storage::disk('local')->get('dixlase-pages/about.css'));
    }

    public function test_a_file_page_moves_to_the_database_and_its_files_go(): void
    {
        $page = $this->createPage('file');
        Storage::disk('local')->assertExists('dixlase-pages/about.html');

        $this->update($page, ['storage_type' => 'database']);

        $page = $page->fresh();
        $this->assertSame(ContentStorageType::DATABASE, $page->storage_type);
        $this->assertSame('<p>Body</p>', $page->getAttributes()['content']);
        Storage::disk('local')->assertMissing('dixlase-pages/about.html');
        Storage::disk('local')->assertMissing('dixlase-pages/about.css');
        Storage::disk('local')->assertMissing('dixlase-pages/about.js');
    }

    public function test_a_form_without_the_field_keeps_the_storage_method(): void
    {
        $page = $this->createPage('file');

        $this->update($page, ['storage_type' => null]);

        $this->assertSame(ContentStorageType::FILE, $page->fresh()->storage_type);
    }

    public function test_simple_mode_keeps_the_page_where_it_is(): void
    {
        $page = $this->createPage('database');
        SiteSetting::setValue('admin_mode', '0');

        $this->update($page, ['storage_type' => 'file']);

        $this->assertSame(ContentStorageType::DATABASE, $page->fresh()->storage_type);
        Storage::disk('local')->assertMissing('dixlase-pages/about.html');
    }

    public function test_the_edit_screen_offers_the_storage_method_and_every_file_path(): void
    {
        $page = $this->createPage('file');

        $html = $this->actingAs($this->admin, 'member')
            ->get(route('dixlase-pages::admin.pages.edit', $page))
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression('/<select[^>]*name="storage_type"/', $html);
        $this->assertStringContainsString('data-page-file-path', $html);
        $this->assertStringContainsString('data-page-css-path', $html);
        $this->assertStringContainsString('data-page-js-path', $html);
    }

    private function createPage(string $storageType): DixlasePagesPage
    {
        $this->actingAs($this->admin, 'member')
            ->post(route('dixlase-pages::admin.pages.store'), [
                'title' => 'About',
                'slug' => 'about',
                'content' => '<p>Body</p>',
                'custom_css' => 'p { color: red; }',
                'custom_js' => 'console.log(1);',
                'storage_type' => $storageType,
                'editor_type' => 'html',
                'status' => 'draft',
                'lang' => 'en',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        return DixlasePagesPage::where('slug', 'about')->firstOrFail();
    }

    /**
     * @param  array<string, string|null>  $changes
     */
    private function update(DixlasePagesPage $page, array $changes): void
    {
        $form = array_merge([
            'title' => 'About',
            'slug' => 'about',
            'content' => '<p>Body</p>',
            'custom_css' => 'p { color: red; }',
            'custom_js' => 'console.log(1);',
            'status' => 'draft',
            'lang' => 'en',
        ], $changes);

        $this->actingAs($this->admin, 'member')
            ->patch(route('dixlase-pages::admin.pages.update', $page), array_filter($form, fn ($value) => $value !== null))
            ->assertRedirect()
            ->assertSessionHasNoErrors();
    }
}
