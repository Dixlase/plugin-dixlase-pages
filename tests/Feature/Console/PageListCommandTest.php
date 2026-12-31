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

use App\Enums\ContentStatus;
use Illuminate\Support\Facades\Artisan;

class PageListCommandTest extends PageCommandTestCase
{
    public function test_pages_are_listed_in_tree_order_with_their_paths(): void
    {
        $company = $this->page('company');
        $this->page('team', $company);
        $this->page('about', $company);
        $this->page('blog-intro');

        $this->assertSame(['blog-intro', 'company', 'company/about', 'company/team'], array_column($this->listed(), 'path'));
    }

    public function test_status_language_and_parent_narrow_the_list(): void
    {
        $company = $this->page('company');
        $history = $this->page('history', $company, ['status' => ContentStatus::PUBLISHED, 'published_at' => now()->subDay()]);
        $this->page('founding', $history, ['lang' => 'ja']);
        $this->page('contact');

        $this->assertSame(['company/history'], array_column($this->listed(['--status' => 'published']), 'path'));
        $this->assertSame(['company/history/founding'], array_column($this->listed(['--lang' => 'ja']), 'path'));
        $this->assertSame(['company/history', 'company/history/founding'], array_column($this->listed(['--parent' => 'company']), 'path'));
        $this->assertSame(['company/history/founding'], array_column($this->listed(['--parent' => (string) $history->id]), 'path'));
    }

    public function test_the_trash_is_listed_on_its_own(): void
    {
        $this->page('kept');
        $this->page('gone')->delete();

        $this->assertSame(['kept'], array_column($this->listed(), 'path'));
        $this->assertSame(['gone'], array_column($this->listed(['--trashed' => true]), 'path'));
    }

    public function test_the_table_and_its_errors(): void
    {
        $this->page('about');

        $this->artisan('dls:pages:page:list')->expectsOutputToContain('about')->assertSuccessful();
        $this->artisan('dls:pages:page:list', ['--status' => 'live'])->assertFailed();
        $this->artisan('dls:pages:page:list', ['--parent' => 'missing'])->assertFailed();
    }

    /**
     * @param  array<string, mixed>  $options
     * @return list<array<string, mixed>>
     */
    private function listed(array $options = []): array
    {
        $this->assertSame(0, Artisan::call('dls:pages:page:list', $options + ['--json' => true]));
        $result = json_decode(Artisan::output(), true);
        $this->assertTrue($result['ok']);

        return $result['pages'];
    }
}
