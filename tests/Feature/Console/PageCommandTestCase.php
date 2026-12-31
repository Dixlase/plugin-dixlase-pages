<?php

/**
 * This file is part of Dixlase Pages.
 *
 * Copyright (C) 2026 exc-D inc. and Dixlase contributors
 * https://exc-d.com
 *
 * Dixlase Pages is dual-licensed. You may use this file under either:
 *
 *   (a) the GNU General Public License version 3, as published
 *       by the Free Software Foundation; or
 *
 *   (b) a commercial license agreement obtained from exc-D inc.
 *
 * Unless you have entered into a commercial license agreement, this
 * file is governed by the GPL terms below.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, version 3 of the License.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

declare(strict_types=1);

namespace Plugins\DixlasePages\Tests\Feature\Console;

use App\Enums\ContentEditorType;
use App\Enums\ContentStatus;
use App\Enums\ContentStorageType;
use App\Enums\MemberRole;
use App\Models\Member;
use App\Models\SiteSetting;
use App\Services\RevisionService;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Plugins\DixlasePages\App\Console\Commands\ExportPage;
use Plugins\DixlasePages\App\Console\Commands\ImportPage;
use Plugins\DixlasePages\App\Console\Commands\ListPages;
use Plugins\DixlasePages\App\Models\DixlasePagesPage;
use Tests\TestCase;

/**
 * What the dls:pages:page:* command tests share: the plugin's tables and
 * commands, an admin and an editor, and a throwaway directory for page
 * files under storage/framework/testing
 */
abstract class PageCommandTestCase extends TestCase
{
    use RefreshDatabase;

    protected Member $admin;

    protected Member $editor;

    protected string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        // File-stored pages and imported images never reach the real storage tree.
        Storage::fake('local');
        Storage::fake(config('admin.files.storageDisk', 'public'));

        Artisan::call('migrate', [
            '--path' => 'plugins/DixlasePages/database/migrations',
            '--realpath' => false,
        ]);
        $this->app->register(\Plugins\DixlasePages\App\Providers\DixlasePagesServiceProvider::class);

        $kernel = $this->app->make(ConsoleKernel::class);
        foreach ([ImportPage::class, ExportPage::class, ListPages::class] as $command) {
            $kernel->registerCommand($this->app->make($command));
        }

        // File storage and HTML pages need the advanced admin mode.
        SiteSetting::setValue('admin_mode', '1');

        $this->admin = Member::factory()->create(['role' => MemberRole::ADMIN, 'status' => 1, 'email' => 'admin@example.com', 'account_name' => 'admin']);
        $this->editor = Member::factory()->create(['role' => MemberRole::EDITOR, 'status' => 1, 'email' => 'editor@example.com', 'account_name' => 'editor']);

        $this->dir = storage_path('framework/testing/pages-commands-'.uniqid());
        File::ensureDirectoryExists($this->dir.'/images');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);

        parent::tearDown();
    }

    /**
     * A page as the admin would have saved it, with a manual revision
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function page(string $slug, ?DixlasePagesPage $parent = null, array $attributes = []): DixlasePagesPage
    {
        $page = DixlasePagesPage::create(array_merge([
            'parent_id' => $parent?->id,
            'slug' => $slug,
            'lang' => 'en',
            'title' => ucfirst($slug),
            'storage_type' => ContentStorageType::DATABASE,
            'editor_type' => ContentEditorType::MARKDOWN,
            'status' => ContentStatus::DRAFT,
            'content' => 'Body of '.$slug,
            'custom_css' => '',
            'custom_js' => '',
        ], $attributes));

        app(RevisionService::class)->record($page->fresh(), RevisionService::TYPE_MANUAL, $this->admin->id);

        return $page->fresh();
    }

    protected function pageFile(string $contents, string $extension = 'md'): string
    {
        $path = $this->dir.'/page-'.uniqid().'.'.$extension;
        File::put($path, $contents);

        return $path;
    }
}
