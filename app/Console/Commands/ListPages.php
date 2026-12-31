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

namespace Plugins\DixlasePages\App\Console\Commands;

use App\Enums\ContentStatus;
use App\Helpers\DateTimeHelper;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Plugins\DixlasePages\App\Console\Concerns\FindsPage;
use Plugins\DixlasePages\App\Models\DixlasePagesPage;

/**
 * List the static pages, in tree order
 *
 * Each page is shown with its slug path, so the list reads as the site's
 * page tree: a parent comes first and its children follow, in slug order.
 */
class ListPages extends Command
{
    use FindsPage;

    protected $signature = 'dls:pages:page:list
                            {--status= : Only pages with this status: draft, published or scheduled}
                            {--parent= : Only the pages under this page (its slug path or ID)}
                            {--lang= : Only pages written in this language, such as ja}
                            {--trashed : List the pages in the trash instead}
                            {--json : Print the list as JSON}';

    protected $description = 'List the static pages with their path, status, language and storage, in tree order';

    public function handle(): int
    {
        $status = $this->option('status');
        $statusFilter = null;
        if (is_string($status) && $status !== '') {
            $statusFilter = ContentStatus::tryFromSlug($status);
            if ($statusFilter === null) {
                return $this->failWith(__('dixlase-pages::commands.list.invalid_status', [
                    'status' => $status,
                    'statuses' => implode(', ', array_map(fn (ContentStatus $case): string => $case->slug(), ContentStatus::cases())),
                ]));
            }
        }

        $under = null;
        $parent = $this->option('parent');
        if (is_string($parent) && trim($parent) !== '') {
            $error = null;
            $under = $this->findPage(trim($parent), function (string $message) use (&$error): void {
                $error = $message;
            });
            if ($under === null) {
                return $this->failWith((string) $error);
            }
        }

        // Every page, trashed ones included, so a path can be built for a
        // page whose parent is in the trash as well.
        /** @var Collection<int, DixlasePagesPage> $all */
        $all = DixlasePagesPage::withTrashed()->get()->keyBy('id');
        $trashed = (bool) $this->option('trashed');
        $lang = $this->option('lang');

        $rows = [];
        foreach ($this->treeOrder($all) as $page) {
            if ($page->trashed() !== $trashed) {
                continue;
            }
            if ($statusFilter !== null && $page->status !== $statusFilter) {
                continue;
            }
            if (is_string($lang) && $lang !== '' && (string) $page->lang !== $lang) {
                continue;
            }
            if ($under !== null && ! $this->isUnder($page, (int) $under->id, $all)) {
                continue;
            }

            $rows[] = [
                'id' => (int) $page->id,
                'title' => (string) ($page->getAttributes()['title'] ?? ''),
                'path' => $this->pathOf($page, $all),
                'status' => $page->status->slug(),
                'lang' => (string) $page->lang,
                'storage' => $page->storage_type->slug(),
                'editor' => $page->editor_type->slug(),
                'updated_at' => DateTimeHelper::display($page->updated_at, 'Y-m-d H:i'),
            ];
        }

        if ($this->option('json')) {
            $this->line((string) json_encode(['ok' => true, 'trashed' => $trashed, 'pages' => $rows], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            return self::SUCCESS;
        }

        if ($rows === []) {
            $this->info(__($trashed ? 'dixlase-pages::commands.list.none_trashed' : 'dixlase-pages::commands.list.none'));

            return self::SUCCESS;
        }

        $this->table(
            [
                __('dixlase-pages::commands.list.id'),
                __('dixlase-pages::commands.list.title'),
                __('dixlase-pages::commands.list.path'),
                __('dixlase-pages::commands.list.status'),
                __('dixlase-pages::commands.list.lang'),
                __('dixlase-pages::commands.list.storage'),
                __('dixlase-pages::commands.list.editor'),
                __('dixlase-pages::commands.list.updated_at'),
            ],
            array_map(fn (array $row): array => array_values($row), $rows),
        );

        return self::SUCCESS;
    }

    /**
     * The pages parent first, each followed by its children in slug order
     *
     * @param  Collection<int, DixlasePagesPage>  $all
     * @return list<DixlasePagesPage>
     */
    private function treeOrder(Collection $all): array
    {
        $children = [];
        foreach ($all as $page) {
            $parentId = $page->parent_id !== null && $all->has((int) $page->parent_id) ? (int) $page->parent_id : 0;
            $children[$parentId][] = $page;
        }

        $ordered = [];
        $walk = function (int $parentId) use (&$walk, &$ordered, $children): void {
            $siblings = $children[$parentId] ?? [];
            usort($siblings, fn (DixlasePagesPage $a, DixlasePagesPage $b): int => [(string) $a->slug, (int) $a->id] <=> [(string) $b->slug, (int) $b->id]);
            foreach ($siblings as $page) {
                $ordered[] = $page;
                $walk((int) $page->id);
            }
        };
        $walk(0);

        return $ordered;
    }

    /**
     * @param  Collection<int, DixlasePagesPage>  $all
     */
    private function pathOf(DixlasePagesPage $page, Collection $all): string
    {
        $segments = [(string) $page->slug];
        $seen = [(int) $page->id => true];
        $current = $page;
        while ($current->parent_id !== null && ($parent = $all->get((int) $current->parent_id)) !== null && ! isset($seen[(int) $parent->id])) {
            array_unshift($segments, (string) $parent->slug);
            $seen[(int) $parent->id] = true;
            $current = $parent;
        }

        return implode('/', $segments);
    }

    /**
     * @param  Collection<int, DixlasePagesPage>  $all
     */
    private function isUnder(DixlasePagesPage $page, int $ancestorId, Collection $all): bool
    {
        $seen = [];
        $current = $page;
        while ($current->parent_id !== null && ! isset($seen[(int) $current->id])) {
            $seen[(int) $current->id] = true;
            if ((int) $current->parent_id === $ancestorId) {
                return true;
            }
            $current = $all->get((int) $current->parent_id);
            if ($current === null) {
                return false;
            }
        }

        return false;
    }

    private function failWith(string $message): int
    {
        if ($this->option('json')) {
            $this->line((string) json_encode(['ok' => false, 'errors' => [$message]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        } else {
            $this->error($message);
        }

        return self::FAILURE;
    }
}
