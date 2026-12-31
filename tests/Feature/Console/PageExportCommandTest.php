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
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Plugins\DixlasePages\App\Models\DixlasePagesPageRevision;

class PageExportCommandTest extends PageCommandTestCase
{
    public function test_a_page_is_written_with_its_parent_path_and_imported_again_unchanged(): void
    {
        $company = $this->page('company');
        $about = $this->page('about', $company, ['title' => 'About "us"', 'status' => ContentStatus::PUBLISHED, 'published_at' => '2026-12-01 03:00:00']);

        $this->assertSame(0, Artisan::call('dls:pages:page:export', ['page' => 'company/about']));
        $contents = Artisan::output();

        $this->assertStringContainsString('title: "About \\"us\\""', $contents);
        $this->assertStringContainsString('parent: "company"', $contents);
        $this->assertStringContainsString('slug: "about"', $contents);
        $this->assertStringContainsString('status: published', $contents);
        $this->assertStringContainsString('editor: markdown', $contents);
        $this->assertStringContainsString('Body of about', $contents);
        $this->assertMatchesRegularExpression('/^revision: [0-9a-f]{12}$/m', $contents);

        // The export carries the version, so the admin's last save does not stop it.
        $file = $this->pageFile($contents);
        $revisions = DixlasePagesPageRevision::where('page_id', $about->id)->count();
        $this->artisan('dls:pages:page:import', ['paths' => [$file], '--as' => 'admin', '--force' => true])->assertSuccessful();

        $fresh = $about->fresh();
        $this->assertSame('About "us"', $fresh->getAttributes()['title']);
        $this->assertSame('Body of about', $fresh->getAttributes()['content']);
        $this->assertSame(ContentStatus::PUBLISHED, $fresh->status);
        $this->assertSame('2026-12-01 03:00:00', $fresh->published_at->format('Y-m-d H:i:s'));
        $this->assertSame((int) $company->id, (int) $fresh->parent_id);
        // Nothing changed, so no revision was added.
        $this->assertSame($revisions, DixlasePagesPageRevision::where('page_id', $about->id)->count());
    }

    public function test_output_writes_the_css_and_js_next_to_the_file_and_refuses_to_overwrite(): void
    {
        $page = $this->page('styled', null, [
            'editor_type' => ContentEditorType::HTML,
            'content' => '<p>Hi</p>',
            'custom_css' => 'p { color: red; }',
            'custom_js' => 'console.log(1);',
        ]);
        $output = $this->dir.'/out/styled.html';

        $this->artisan('dls:pages:page:export', ['page' => (string) $page->id, '--output' => $output])->assertSuccessful();

        $this->assertStringContainsString('custom_css: "./styled.css"', File::get($output));
        $this->assertStringContainsString('custom_js: "./styled.js"', File::get($output));
        $this->assertSame('p { color: red; }', File::get($this->dir.'/out/styled.css'));
        $this->assertSame('console.log(1);', File::get($this->dir.'/out/styled.js'));

        $this->artisan('dls:pages:page:export', ['page' => 'styled', '--output' => $output])->assertFailed();
        $this->artisan('dls:pages:page:export', ['page' => 'styled', '--output' => $output, '--force' => true])->assertSuccessful();
    }

    public function test_a_file_stored_page_is_written_from_its_working_copy(): void
    {
        $page = $this->page('filed', null, ['storage_type' => ContentStorageType::FILE, 'content' => 'Saved']);
        Storage::disk('local')->put('dixlase-pages/filed.md', 'Edited on disk');

        Artisan::call('dls:pages:page:export', ['page' => 'filed']);

        $this->assertStringContainsString('Edited on disk', Artisan::output());
        $this->assertSame('Saved', $page->fresh()->getAttributes()['content']);
    }

    public function test_an_unknown_page_an_ambiguous_one_and_a_gui_page_are_refused(): void
    {
        $this->artisan('dls:pages:page:export', ['page' => 'missing'])
            ->expectsOutputToContain(__('dixlase-pages::commands.page.not_found', ['identifier' => 'missing']))
            ->assertFailed();

        // A page whose slug is another page's ID
        $first = $this->page('first');
        $digits = (string) $first->id;
        $this->page($digits);
        $this->artisan('dls:pages:page:export', ['page' => $digits])
            ->expectsOutputToContain(__('dixlase-pages::commands.page.ambiguous', ['identifier' => $digits]))
            ->assertFailed();

        $this->page('blocks', null, ['editor_type' => ContentEditorType::GUI]);
        $this->artisan('dls:pages:page:export', ['page' => 'blocks'])->assertFailed();
    }
}
