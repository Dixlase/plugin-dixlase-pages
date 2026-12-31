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

use App\Models\Member;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Plugins\DixlasePages\App\Console\Concerns\ResolvesCommandMember;
use Plugins\DixlasePages\App\Models\DixlasePagesPage;
use Plugins\DixlasePages\App\Services\PageImporter;
use Plugins\DixlasePages\App\Support\Import\PageImportException;
use Throwable;

/**
 * Create or update a page from a Markdown or HTML file with front matter
 *
 * For writing pages outside the admin, by hand, with a script or with an
 * assistant. A new page is saved as a draft unless the file says
 * otherwise; read it in the admin before publishing. See
 * {@see PageImporter} for what the file may contain.
 *
 * Outside APP_ENV=local the command asks before it writes, as Laravel's
 * migrate does in production, and --force answers for it.
 */
class ImportPage extends Command
{
    use ConfirmableTrait;
    use ResolvesCommandMember;

    protected $signature = 'dls:pages:page:import
                            {paths* : Page files to import (.md or .html), or directories whose .md and .html files are imported}
                            {--as= : The member the pages are saved as: an ID, e-mail address or account name}
                            {--storage= : Where the page is stored: file or database (default: the page settings\' default for a new page, unchanged for an existing one)}
                            {--overwrite : Import even when the page was changed since the file was exported}
                            {--draft : Save every page as a draft, whatever status the file gives}
                            {--dry-run : Check the files and show what would change, writing nothing}
                            {--json : Print the result as JSON}
                            {--force : Run without asking when APP_ENV is not "local"}';

    protected $description = 'Create or update static pages from Markdown or HTML files with front matter';

    public function handle(PageImporter $importer): int
    {
        // A run that cannot answer (-n, no TTY) is treated as a no.
        if (! $this->confirmToProceed(__('dixlase-pages::commands.import.not_local', ['env' => (string) app()->environment()]), fn (): bool => ! app()->environment('local'))) {
            return self::FAILURE;
        }

        $member = $this->resolveMember(fn (string $message) => $this->option('json')
            ? $this->line((string) json_encode(['ok' => false, 'errors' => [$message]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))
            : $this->error($message));
        if ($member === null) {
            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        [$files, $many] = $this->files((array) $this->argument('paths'));

        if (! $many) {
            $outcome = $this->importOne($importer, $files[0], $member, $dryRun);
            if (! $outcome['ok']) {
                return $this->failWith($outcome['errors']);
            }
            $this->option('json') ? $this->printJson($outcome['result'], $dryRun) : $this->printText($outcome['result'], $dryRun);

            return self::SUCCESS;
        }

        // Several files: each is imported on its own, and one that fails
        // saves nothing and does not stop the others.
        $outcomes = [];
        foreach ($files as $file) {
            if (! $this->option('json')) {
                $this->newLine();
                $this->line('<comment>'.$file.'</comment>');
            }

            $outcome = $this->importOne($importer, $file, $member, $dryRun);
            $outcomes[] = ['file' => $file] + $outcome;

            if ($this->option('json')) {
                continue;
            }
            if ($outcome['ok']) {
                $this->printText($outcome['result'], $dryRun);
            } else {
                foreach ($outcome['errors'] as $error) {
                    $this->error($error);
                }
            }
        }

        $failed = count(array_filter($outcomes, fn (array $outcome): bool => ! $outcome['ok']));

        if ($this->option('json')) {
            $this->line((string) json_encode([
                'ok' => $failed === 0,
                'dry_run' => $dryRun,
                'results' => array_map(fn (array $outcome): array => $outcome['ok']
                    ? ['file' => $outcome['file']] + $this->jsonResult($outcome['result'], $dryRun)
                    : ['file' => $outcome['file'], 'ok' => false, 'errors' => $outcome['errors']], $outcomes),
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        } else {
            $this->newLine();
            $this->line(__($dryRun ? 'dixlase-pages::commands.import.summary_dry_run' : 'dixlase-pages::commands.import.summary', [
                'ok' => count($outcomes) - $failed,
                'failed' => $failed,
            ]));
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * The files to import, and whether there is more than one
     *
     * A directory stands for the `.md` and `.html` files directly inside
     * it, in name order; it counts as several even when it holds one, so a
     * script gets the same output shape whatever the directory holds.
     *
     * @param  array<int, mixed>  $paths
     * @return array{0: non-empty-list<string>, 1: bool}
     */
    private function files(array $paths): array
    {
        $files = [];
        $many = count($paths) > 1;

        foreach ($paths as $path) {
            $path = (string) $path;
            if (! is_dir($path)) {
                $files[] = $path;

                continue;
            }

            $many = true;
            $dir = rtrim($path, '/');
            $found = array_merge(glob($dir.'/*.md') ?: [], glob($dir.'/*.html') ?: []);
            sort($found);
            // An empty directory is reported as a failure of its own.
            array_push($files, ...($found !== [] ? $found : [$path]));
        }

        return [$files === [] ? [''] : $files, $many];
    }

    /**
     * @return array{ok: true, result: array<string, mixed>}|array{ok: false, errors: list<string>}
     */
    private function importOne(PageImporter $importer, string $file, Member $member, bool $dryRun): array
    {
        if (is_dir($file)) {
            return ['ok' => false, 'errors' => [__('dixlase-pages::commands.import.no_page_files', ['path' => $file])]];
        }

        $storage = $this->option('storage');
        $storage = is_string($storage) && trim($storage) !== '' ? trim($storage) : null;

        try {
            return ['ok' => true, 'result' => $importer->import($file, $member, $dryRun, $storage, (bool) $this->option('overwrite'), (bool) $this->option('draft'))];
        } catch (PageImportException $e) {
            return ['ok' => false, 'errors' => $e->errors];
        } catch (Throwable $e) {
            report($e);

            return ['ok' => false, 'errors' => [$e->getMessage()]];
        }
    }

    /**
     * @param  list<string>  $errors
     */
    private function failWith(array $errors): int
    {
        if ($this->option('json')) {
            $this->line((string) json_encode(['ok' => false, 'errors' => $errors], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            return self::FAILURE;
        }

        foreach ($errors as $error) {
            $this->error($error);
        }
        $this->line(__('dixlase-pages::commands.import.failed'));

        return self::FAILURE;
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function printJson(array $result, bool $dryRun): void
    {
        $this->line((string) json_encode($this->jsonResult($result, $dryRun), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function jsonResult(array $result, bool $dryRun): array
    {
        /** @var ?DixlasePagesPage $page */
        $page = $result['page'];

        return [
            'ok' => true,
            'dry_run' => $dryRun,
            'action' => $result['action'],
            'path' => $result['path'],
            'status' => $result['status'],
            'requested_status' => $result['requested_status'],
            'storage' => $result['storage'],
            'page' => $page === null ? null : [
                'id' => $page->id,
                'path' => $page->path(),
                'title' => $page->getAttributes()['title'] ?? null,
                'lang' => $page->lang,
                'status' => $page->status->slug(),
                'storage' => $page->storage_type->slug(),
                'editor' => $page->editor_type->slug(),
                'edit_path' => $this->editPath((int) $page->id),
            ],
            'images' => $result['images'],
        ];
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function printText(array $result, bool $dryRun): void
    {
        /** @var ?DixlasePagesPage $page */
        $page = $result['page'];

        if ($dryRun) {
            $this->info($page === null
                ? __('dixlase-pages::commands.import.would_create', ['path' => $result['path']])
                : __('dixlase-pages::commands.import.would_update', ['id' => $page->id, 'path' => $page->path()]));
            $this->line(__('dixlase-pages::commands.import.status_line', ['status' => $result['status']]));
            $this->line(__('dixlase-pages::commands.import.storage_line', ['storage' => $result['storage']]));
            $this->lowered($result);

            if ($result['images'] !== []) {
                $this->line(__('dixlase-pages::commands.import.would_import', ['count' => count($result['images'])]));
                foreach ($result['images'] as $image) {
                    $this->line('  '.$image['source']);
                }
            }

            return;
        }

        if ($page === null) {
            return;
        }

        $this->info(__($result['action'] === 'create' ? 'dixlase-pages::commands.import.created' : 'dixlase-pages::commands.import.updated', [
            'id' => $page->id,
            'path' => $page->path(),
            'status' => $page->status->slug(),
        ]));
        $this->line(__('dixlase-pages::commands.import.storage_line', ['storage' => $page->storage_type->slug()]));
        $this->lowered($result);

        if ($result['images'] !== []) {
            $reused = count(array_filter($result['images'], fn (array $image): bool => (bool) $image['reused']));
            $this->line(__('dixlase-pages::commands.import.images', ['imported' => count($result['images']) - $reused, 'reused' => $reused]));
        }

        $path = $this->editPath((int) $page->id);
        if ($path !== null) {
            $this->line($path);
        }
    }

    /**
     * Say so when the page is saved with another status than the file
     * asked for: a member below the publish role saves drafts only
     *
     * @param  array<string, mixed>  $result
     */
    private function lowered(array $result): void
    {
        if ($result['status'] !== $result['requested_status']) {
            $this->warn(__('dixlase-pages::commands.import.status_lowered', ['requested' => $result['requested_status'], 'status' => $result['status']]));
        }
    }

    /**
     * The edit screen's path, when the admin routes are registered
     */
    private function editPath(int $id): ?string
    {
        try {
            return route('dixlase-pages::admin.pages.edit', ['page' => $id], false);
        } catch (Throwable) {
            return null;
        }
    }
}
