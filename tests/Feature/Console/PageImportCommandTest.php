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
use App\Models\AuditLog;
use App\Models\Media;
use App\Models\Member;
use App\Models\SiteSetting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\PendingCommand;
use Plugins\DixlasePages\App\Models\DixlasePagesPage;
use Plugins\DixlasePages\App\Models\DixlasePagesPageRevision;
use Plugins\DixlasePages\App\Models\DixlasePagesPageSetting;

class PageImportCommandTest extends PageCommandTestCase
{
    public function test_a_file_becomes_a_draft_page_with_its_images(): void
    {
        $this->image('images/figure.png');
        $file = $this->pageFile(<<<'MD'
            ---
            title: "About: us"
            slug: about
            lang: en
            ---

            Intro.

            ![A figure](./images/figure.png "Figure 1")

            ![Remote](https://example.com/remote.png)
            MD);

        $this->import($file)->assertSuccessful();

        $page = DixlasePagesPage::sole();
        $this->assertSame('About: us', $page->getAttributes()['title']);
        $this->assertSame('about', $page->slug);
        $this->assertNull($page->parent_id);
        $this->assertSame(ContentStatus::DRAFT, $page->status);
        $this->assertSame(ContentEditorType::MARKDOWN, $page->editor_type);
        $this->assertSame(ContentStorageType::DATABASE, $page->storage_type);

        $figure = Media::sole();
        $this->assertStringContainsString('![A figure](/storage/'.config('admin.files.mediaPath', 'media').'/'.$figure->path.' "Figure 1")', (string) $page->getAttributes()['content']);
        $this->assertStringContainsString('![Remote](https://example.com/remote.png)', (string) $page->getAttributes()['content']);

        $revision = DixlasePagesPageRevision::where('page_id', $page->id)->sole();
        $this->assertSame(DixlasePagesPageRevision::TYPE_IMPORT, $revision->type);
        $this->assertSame($this->admin->id, (int) $revision->created_by);

        $log = AuditLog::where('action', 'dixlase_pages.page.created')->sole();
        $this->assertSame($this->admin->id, (int) $log->actor_id);
    }

    public function test_a_page_is_named_by_its_parent_and_slug(): void
    {
        $company = $this->page('company');
        $team = $this->page('team');
        $companyAbout = $this->page('about', $company);
        $teamAbout = $this->page('about', $team);
        $this->markImported($companyAbout);

        $file = $this->pageFile("---\nparent: company\nslug: about\n---\n\nNew company text");
        $this->import($file)->assertSuccessful();

        $this->assertSame('New company text', $companyAbout->fresh()->getAttributes()['content']);
        // The title the file leaves out is kept.
        $this->assertSame('About', $companyAbout->fresh()->getAttributes()['title']);
        $this->assertSame('Body of about', $teamAbout->fresh()->getAttributes()['content']);
        $this->assertSame(4, DixlasePagesPage::count());
    }

    public function test_a_new_child_page_is_created_under_its_parent_by_id_or_path(): void
    {
        $company = $this->page('company');
        $history = $this->page('history', $company);

        $this->import($this->pageFile("---\ntitle: Founding\nparent: company/history\nslug: founding\n---\n\nText"))->assertSuccessful();
        $this->import($this->pageFile("---\ntitle: Staff\nparent: \"{$company->id}\"\nslug: staff\n---\n\nText"))->assertSuccessful();

        $this->assertSame('company/history/founding', DixlasePagesPage::where('slug', 'founding')->sole()->path());
        $this->assertSame((int) $history->id, (int) DixlasePagesPage::where('slug', 'founding')->sole()->parent_id);
        $this->assertSame('company/staff', DixlasePagesPage::where('slug', 'staff')->sole()->path());
    }

    public function test_an_unknown_parent_and_a_page_past_the_depth_limit_save_nothing(): void
    {
        $a = $this->page('a');
        $b = $this->page('b', $a);
        $this->page('c', $b);

        $this->import($this->pageFile("---\ntitle: X\nparent: missing\nslug: x\n---\n\nText"))
            ->expectsOutputToContain(__('dixlase-pages::commands.import.parent_not_found', ['parent' => 'missing']))
            ->assertFailed();
        $this->import($this->pageFile("---\ntitle: D\nparent: a/b/c\nslug: d\n---\n\nText"))
            ->expectsOutputToContain(__('dixlase-pages::admin/pages/validation.parent_depth_exceeded'))
            ->assertFailed();

        $this->assertSame(3, DixlasePagesPage::count());
    }

    public function test_an_unknown_key_and_a_missing_image_save_nothing(): void
    {
        $this->import($this->pageFile("---\ntitle: X\ntags: [a]\n---\n\nText"))->assertFailed();
        $this->import($this->pageFile("---\ntitle: X\n---\n\n![x](./images/missing.png)"))->assertFailed();

        $this->assertSame(0, DixlasePagesPage::count());
        $this->assertSame(0, Media::count());
    }

    public function test_an_invalid_field_imports_no_image(): void
    {
        $this->image('images/figure.png');

        $this->import($this->pageFile("---\ntitle: X\nslug: Not A Slug\n---\n\n![x](./images/figure.png)"))->assertFailed();

        $this->assertSame(0, DixlasePagesPage::count());
        $this->assertSame(0, Media::count());
    }

    public function test_a_dry_run_writes_nothing(): void
    {
        $this->image('images/figure.png');
        $file = $this->pageFile("---\ntitle: X\nslug: x\n---\n\n![x](./images/figure.png)");

        $this->import($file, ['--dry-run' => true])
            ->expectsOutputToContain(__('dixlase-pages::commands.import.would_create', ['path' => 'x']))
            ->assertSuccessful();

        $this->assertSame(0, DixlasePagesPage::count());
        $this->assertSame(0, Media::count());
    }

    public function test_json_output_names_the_page(): void
    {
        $file = $this->pageFile("---\ntitle: X\nslug: x\n---\n\nText");

        Artisan::call('dls:pages:page:import', ['paths' => [$file], '--as' => 'admin', '--json' => true, '--force' => true]);
        $result = json_decode(Artisan::output(), true);

        $this->assertTrue($result['ok']);
        $this->assertSame('create', $result['action']);
        $this->assertSame('x', $result['page']['path']);
        $this->assertSame('draft', $result['page']['status']);
    }

    public function test_outside_a_local_environment_it_asks_first_and_a_no_fails(): void
    {
        $file = $this->pageFile("---\ntitle: X\nslug: x\n---\n\nText");

        $this->artisan('dls:pages:page:import', ['paths' => [$file], '--as' => 'admin'])
            ->expectsConfirmation('Are you sure you want to run this command?', 'no')
            ->assertFailed();
        $this->assertSame(0, DixlasePagesPage::count());

        $this->app['env'] = 'local';
        $this->artisan('dls:pages:page:import', ['paths' => [$file], '--as' => 'admin'])->assertSuccessful();
        $this->assertSame(1, DixlasePagesPage::count());
    }

    public function test_the_member_is_named_by_id_e_mail_or_account_name(): void
    {
        foreach ([(string) $this->admin->id, 'admin@example.com', 'admin'] as $i => $as) {
            $this->import($this->pageFile("---\ntitle: P{$i}\nslug: p{$i}\n---\n\nText"), ['--as' => $as])->assertSuccessful();
        }
        $this->assertSame(3, DixlasePagesPage::count());

        // A value that is one member's ID and another's account name is refused.
        Member::factory()->create(['role' => MemberRole::ADMIN, 'status' => 1, 'account_name' => (string) $this->editor->id]);
        $this->import($this->pageFile("---\ntitle: Q\nslug: q\n---\n\nText"), ['--as' => (string) $this->editor->id])
            ->expectsOutputToContain(__('dixlase-pages::commands.member.ambiguous', ['identifier' => (string) $this->editor->id]))
            ->assertFailed();

        $this->import($this->pageFile("---\ntitle: Q\nslug: q\n---\n\nText"), ['--as' => 'nobody'])->assertFailed();
        $this->assertSame(3, DixlasePagesPage::count());
    }

    public function test_the_member_must_be_active_and_an_editor_or_higher(): void
    {
        Member::factory()->create(['role' => MemberRole::ADMIN, 'status' => 0, 'account_name' => 'gone']);
        Member::factory()->create(['role' => MemberRole::CONTRIBUTOR, 'status' => 1, 'account_name' => 'writer']);
        $file = $this->pageFile("---\ntitle: X\nslug: x\n---\n\nText");

        $this->import($file, ['--as' => 'gone'])->assertFailed();
        $this->import($file, ['--as' => 'writer'])
            ->expectsOutputToContain(__('dixlase-pages::commands.member.not_allowed', ['identifier' => 'writer']))
            ->assertFailed();
        $this->import($file, ['--as' => ''])->assertFailed();

        $this->assertSame(0, DixlasePagesPage::count());
    }

    public function test_a_member_below_the_publish_role_saves_a_draft_and_cannot_change_a_live_page(): void
    {
        DixlasePagesPageSetting::setValue('publish_min_role', (string) MemberRole::ADMIN->value);

        $this->import($this->pageFile("---\ntitle: X\nslug: x\nstatus: published\n---\n\nText"), ['--as' => 'editor'])
            ->expectsOutputToContain(__('dixlase-pages::commands.import.status_lowered', ['requested' => 'published', 'status' => 'draft']))
            ->assertSuccessful();
        $this->assertSame(ContentStatus::DRAFT, DixlasePagesPage::where('slug', 'x')->sole()->status);

        $live = $this->page('live', null, ['status' => ContentStatus::PUBLISHED, 'published_at' => now()->subDay()]);
        $this->markImported($live);
        $this->import($this->pageFile("---\nslug: live\n---\n\nChanged"), ['--as' => 'editor'])
            ->expectsOutputToContain(__('dixlase-pages::commands.import.live_page', ['path' => 'live']))
            ->assertFailed();
        $this->assertSame('Body of live', $live->fresh()->getAttributes()['content']);
    }

    public function test_a_file_from_an_older_version_and_a_hand_written_file_after_an_admin_save_are_refused(): void
    {
        $page = $this->page('about');

        // The latest revision is the admin's: a hand-written file is refused.
        $this->import($this->pageFile("---\nslug: about\n---\n\nMine"))
            ->expectsOutputToContain(__('dixlase-pages::commands.import.changed_in_admin', ['path' => 'about']))
            ->assertFailed();
        $this->assertSame('Body of about', $page->fresh()->getAttributes()['content']);

        $this->import($this->pageFile("---\nslug: about\nrevision: 000000000000\n---\n\nMine"))
            ->expectsOutputToContain('000000000000')
            ->assertFailed();

        $this->import($this->pageFile("---\nslug: about\n---\n\nMine"), ['--overwrite' => true])->assertSuccessful();
        $this->assertSame('Mine', $page->fresh()->getAttributes()['content']);

        // Now the import saved it last, so the next hand-written file goes in.
        $this->import($this->pageFile("---\nslug: about\n---\n\nMine again"))->assertSuccessful();
        $this->assertSame('Mine again', $page->fresh()->getAttributes()['content']);
    }

    public function test_draft_saves_a_draft_and_leaves_a_live_page_alone(): void
    {
        $this->import($this->pageFile("---\ntitle: X\nslug: x\nstatus: published\n---\n\nText"), ['--draft' => true])->assertSuccessful();
        $this->assertSame(ContentStatus::DRAFT, DixlasePagesPage::where('slug', 'x')->sole()->status);

        $live = $this->page('live', null, ['status' => ContentStatus::PUBLISHED, 'published_at' => now()->subDay()]);
        $this->markImported($live);
        $this->import($this->pageFile("---\nslug: live\n---\n\nChanged"), ['--draft' => true])
            ->expectsOutputToContain(__('dixlase-pages::commands.import.draft_live_page', ['path' => 'live']))
            ->assertFailed();
        $this->assertSame(ContentStatus::PUBLISHED, $live->fresh()->status);
    }

    public function test_storage_file_writes_the_page_files_and_simple_mode_refuses_it(): void
    {
        $this->import($this->pageFile("---\ntitle: X\nslug: x\n---\n\nFile body"), ['--storage' => 'file'])->assertSuccessful();

        $page = DixlasePagesPage::sole();
        $this->assertSame(ContentStorageType::FILE, $page->storage_type);
        $this->assertSame('File body', Storage::disk('local')->get('dixlase-pages/x.md'));

        $this->import($this->pageFile("---\ntitle: Y\nslug: y\n---\n\nText"), ['--storage' => 'nowhere'])->assertFailed();

        SiteSetting::setValue('admin_mode', '0');
        $this->import($this->pageFile("---\ntitle: Z\nslug: z\n---\n\nText"), ['--storage' => 'file'])
            ->expectsOutputToContain(__('dixlase-pages::commands.import.storage_simple_mode', ['storage' => 'file']))
            ->assertFailed();
        $this->assertSame(1, DixlasePagesPage::count());
    }

    public function test_an_html_page_takes_its_css_and_js_from_files_next_to_it(): void
    {
        File::put($this->dir.'/page.css', 'p { color: red; }');
        File::put($this->dir.'/page.js', 'console.log(1);');
        $file = $this->pageFile("---\ntitle: X\nslug: x\ncustom_css: ./page.css\ncustom_js: ./page.js\n---\n\n<p>Hi</p>", 'html');

        $this->import($file)->assertSuccessful();

        $page = DixlasePagesPage::sole();
        $this->assertSame(ContentEditorType::HTML, $page->editor_type);
        $this->assertSame('p { color: red; }', $page->getAttributes()['custom_css']);
        $this->assertSame('console.log(1);', $page->getAttributes()['custom_js']);
    }

    public function test_scripts_need_a_member_who_may_author_them(): void
    {
        File::put($this->dir.'/page.css', 'p { color: red; }');

        // An editor may not create an HTML page or set CSS.
        $this->import($this->pageFile("---\ntitle: X\nslug: x\n---\n\n<p>Hi</p>", 'html'), ['--as' => 'editor'])
            ->expectsOutputToContain(__('dixlase-pages::commands.import.html_not_allowed_new'))
            ->assertFailed();
        $this->import($this->pageFile("---\ntitle: Y\nslug: y\ncustom_css: ./page.css\n---\n\nText"), ['--as' => 'editor'])->assertFailed();
        // JavaScript belongs to HTML pages alone.
        $this->import($this->pageFile("---\ntitle: Z\nslug: z\ncustom_js: ./page.css\n---\n\nText"))
            ->expectsOutputToContain(__('dixlase-pages::commands.import.custom_js_html_only'))
            ->assertFailed();

        $html = $this->page('html', null, ['editor_type' => ContentEditorType::HTML, 'content' => '<p>Hi</p>']);
        $this->markImported($html);
        $this->import($this->pageFile("---\nslug: html\n---\n\n<p>Changed</p>"), ['--as' => 'editor'])
            ->expectsOutputToContain(__('dixlase-pages::commands.import.html_not_allowed', ['path' => 'html']))
            ->assertFailed();

        $this->assertSame(1, DixlasePagesPage::count());
        $this->assertSame('<p>Hi</p>', $html->fresh()->getAttributes()['content']);
    }

    public function test_a_saved_page_keeps_its_editor(): void
    {
        $page = $this->page('about');
        $this->markImported($page);

        $this->import($this->pageFile("---\nslug: about\neditor: html\n---\n\n<p>x</p>"))
            ->expectsOutputToContain(__('dixlase-pages::commands.import.editor_fixed', ['path' => 'about', 'editor' => 'markdown', 'named' => 'html']))
            ->assertFailed();
        $this->assertSame(ContentEditorType::MARKDOWN, $page->fresh()->editor_type);
    }

    public function test_several_files_and_a_directory_import_in_one_run_and_a_failure_does_not_stop_the_others(): void
    {
        $sub = $this->dir.'/batch';
        File::ensureDirectoryExists($sub);
        File::put($sub.'/a.md', "---\ntitle: A\nslug: a\n---\n\nA");
        File::put($sub.'/b.html', "---\ntitle: B\nslug: b\n---\n\n<p>B</p>");
        File::put($sub.'/c.md', "---\ntitle: C\nslug: Not Valid\n---\n\nC");
        File::put($sub.'/notes.txt', 'ignored');

        $this->import($sub)->assertFailed();

        $this->assertEqualsCanonicalizing(['a', 'b'], DixlasePagesPage::pluck('slug')->all());
        $this->assertSame(ContentEditorType::HTML, DixlasePagesPage::where('slug', 'b')->sole()->editor_type);
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function import(string $file, array $options = []): PendingCommand
    {
        return $this->artisan('dls:pages:page:import', array_replace(['paths' => [$file], '--as' => 'admin', '--force' => true], $options));
    }

    /**
     * Make the page's latest revision an import's, as if the import had
     * saved it last
     */
    private function markImported(DixlasePagesPage $page): void
    {
        DixlasePagesPageRevision::where('page_id', $page->id)->update(['type' => DixlasePagesPageRevision::TYPE_IMPORT]);
    }

    private function image(string $relative): void
    {
        // Held in a variable: the fake's temporary file goes when it does.
        $fake = UploadedFile::fake()->image(basename($relative), 10, 10);
        File::copy($fake->getPathname(), $this->dir.'/'.$relative);
    }
}
