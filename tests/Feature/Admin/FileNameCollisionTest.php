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
use Plugins\DixlasePages\App\Models\DixlasePagesPageRevision;
use Tests\TestCase;

/**
 * Pages that share a slug under different parents must not share their
 * files (#155). File names come from the
 * slug alone, so storing a second page as a file under a slug another page
 * already keeps its files under is refused, and deleting files never
 * removes another page's.
 */
class FileNameCollisionTest extends TestCase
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

    public function test_a_second_file_page_under_another_parent_is_refused(): void
    {
        $company = $this->store(['slug' => 'company', 'storage_type' => 'database']);
        $team = $this->store(['slug' => 'team', 'storage_type' => 'database']);
        $this->store(['slug' => 'about', 'parent_id' => $company->id, 'content' => '<p>Company</p>']);

        $this->post(route('dixlase-pages::admin.pages.store'), $this->input([
            'slug' => 'about', 'parent_id' => $team->id, 'content' => '<p>Team</p>',
        ]))->assertSessionHasErrors('slug');

        $this->assertSame(1, DixlasePagesPage::where('slug', 'about')->count());
        $this->assertSame('<p>Company</p>', Storage::disk('local')->get('dixlase-pages/about.html'));
    }

    public function test_a_second_page_under_the_slug_may_stay_in_the_database(): void
    {
        $company = $this->store(['slug' => 'company', 'storage_type' => 'database']);
        $team = $this->store(['slug' => 'team', 'storage_type' => 'database']);
        $this->store(['slug' => 'about', 'parent_id' => $company->id, 'content' => '<p>Company</p>']);

        $this->store(['slug' => 'about', 'parent_id' => $team->id, 'storage_type' => 'database', 'content' => '<p>Team</p>']);

        $this->assertSame(2, DixlasePagesPage::where('slug', 'about')->count());
        $this->assertSame('<p>Company</p>', Storage::disk('local')->get('dixlase-pages/about.html'));
    }

    public function test_switching_a_page_to_files_under_a_taken_name_is_refused(): void
    {
        $company = $this->store(['slug' => 'company', 'storage_type' => 'database']);
        $team = $this->store(['slug' => 'team', 'storage_type' => 'database']);
        $this->store(['slug' => 'about', 'parent_id' => $company->id, 'content' => '<p>Company</p>']);
        $other = $this->store(['slug' => 'about', 'parent_id' => $team->id, 'storage_type' => 'database', 'content' => '<p>Team</p>']);

        $this->patch(route('dixlase-pages::admin.pages.update', $other), $this->input([
            'slug' => 'about', 'parent_id' => $team->id, 'content' => '<p>Team</p>',
        ]))->assertSessionHasErrors('slug');

        $this->assertSame(ContentStorageType::DATABASE, $other->fresh()->storage_type);
        $this->assertSame('<p>Company</p>', Storage::disk('local')->get('dixlase-pages/about.html'));
    }

    public function test_a_page_in_the_trash_keeps_its_name(): void
    {
        $page = $this->store(['slug' => 'about', 'content' => '<p>Trashed</p>']);
        $page->delete();

        $this->post(route('dixlase-pages::admin.pages.store'), $this->input([
            'slug' => 'about', 'content' => '<p>New</p>',
        ]))->assertSessionHasErrors('slug');

        $this->assertSame('<p>Trashed</p>', Storage::disk('local')->get('dixlase-pages/about.html'));
    }

    public function test_an_existing_pair_keeps_its_files_when_one_moves_to_the_database(): void
    {
        [$first, $second] = $this->existingPair();

        $this->patch(route('dixlase-pages::admin.pages.update', $second), $this->input([
            'slug' => 'about', 'parent_id' => $second->parent_id, 'storage_type' => 'database',
        ]))->assertSessionHasNoErrors();

        $this->assertSame(ContentStorageType::DATABASE, $second->fresh()->storage_type);
        Storage::disk('local')->assertExists('dixlase-pages/about.html');
        Storage::disk('local')->assertExists('dixlase-pages/about.css');
    }

    public function test_an_existing_pair_keeps_its_files_when_one_changes_slug(): void
    {
        [$first, $second] = $this->existingPair();

        $this->patch(route('dixlase-pages::admin.pages.update', $second), $this->input([
            'slug' => 'about-team', 'parent_id' => $second->parent_id, 'content' => '<p>Team</p>',
        ]))->assertSessionHasNoErrors();

        Storage::disk('local')->assertExists('dixlase-pages/about.html');
        $this->assertSame('<p>Team</p>', Storage::disk('local')->get('dixlase-pages/about-team.html'));
    }

    public function test_an_existing_pair_keeps_its_files_when_one_is_deleted_permanently(): void
    {
        [$first, $second] = $this->existingPair();

        $second->forceDelete();

        Storage::disk('local')->assertExists('dixlase-pages/about.html');
        Storage::disk('local')->assertExists('dixlase-pages/about.css');
    }

    public function test_the_last_owner_still_removes_its_files(): void
    {
        $page = $this->store(['slug' => 'about']);

        $page->forceDelete();

        Storage::disk('local')->assertMissing('dixlase-pages/about.html');
    }

    public function test_restoring_a_revision_onto_a_taken_name_is_refused(): void
    {
        $page = $this->store(['slug' => 'about', 'content' => '<p>First</p>']);
        $first = DixlasePagesPageRevision::where('page_id', $page->id)->latest('id')->firstOrFail();
        $this->patch(route('dixlase-pages::admin.pages.update', $page), $this->input([
            'slug' => 'company', 'content' => '<p>Second</p>',
        ]))->assertSessionHasNoErrors();
        $this->store(['slug' => 'about', 'content' => '<p>Other</p>']);

        $this->post(route('dixlase-pages::admin.pages.revisions.restore', [$page, $first->id]))
            ->assertSessionHasErrors('revision');

        $this->assertSame('company', $page->fresh()->slug);
        $this->assertSame('<p>Other</p>', Storage::disk('local')->get('dixlase-pages/about.html'));
    }

    /**
     * Two file-stored pages under one slug, as a site may already have.
     *
     * @return array{0: DixlasePagesPage, 1: DixlasePagesPage}
     */
    private function existingPair(): array
    {
        $company = $this->store(['slug' => 'company', 'storage_type' => 'database']);
        $team = $this->store(['slug' => 'team', 'storage_type' => 'database']);
        $first = $this->store(['slug' => 'about', 'parent_id' => $company->id]);
        $second = $this->store(['slug' => 'about', 'parent_id' => $team->id, 'storage_type' => 'database']);
        $second->forceFill(['storage_type' => ContentStorageType::FILE])->saveQuietly();

        return [$first, $second->fresh()];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function store(array $overrides): DixlasePagesPage
    {
        $this->actingAs($this->admin, 'member')
            ->post(route('dixlase-pages::admin.pages.store'), $this->input($overrides))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        return DixlasePagesPage::query()->latest('id')->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function input(array $overrides): array
    {
        $this->actingAs($this->admin, 'member');

        return array_merge([
            'title' => ucfirst((string) ($overrides['slug'] ?? 'page')),
            'content' => '<p>Body</p>',
            'custom_css' => 'p { color: red; }',
            'custom_js' => 'console.log(1);',
            'storage_type' => 'file',
            'editor_type' => 'html',
            'status' => 'draft',
            'lang' => 'en',
        ], $overrides);
    }
}
