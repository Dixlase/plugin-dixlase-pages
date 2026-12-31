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

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Plugins\DixlasePages\App\Console\Concerns\FindsPage;
use Plugins\DixlasePages\App\Services\PageExporter;
use Plugins\DixlasePages\App\Support\Import\PageImportException;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Write a page as the file dls:pages:page:import reads
 *
 * Without --output the file goes to standard output. With it, the page's
 * own CSS and JavaScript are written next to the file, named after it.
 */
class ExportPage extends Command
{
    use FindsPage;

    protected $signature = 'dls:pages:page:export
                            {page : The page\'s slug path (such as company/about) or ID}
                            {--output= : Write to this file instead of standard output; the page\'s CSS and JavaScript go next to it}
                            {--force : Overwrite the output files if they exist}';

    protected $description = 'Write a static page as a Markdown or HTML file with front matter, as the import reads it';

    public function handle(PageExporter $exporter): int
    {
        $page = $this->findPage(trim((string) $this->argument('page')), fn (string $message) => $this->error($message));
        if ($page === null) {
            return self::FAILURE;
        }

        $output = trim((string) $this->option('output'));

        try {
            $export = $exporter->export($page, $output === '' ? null : pathinfo($output, PATHINFO_FILENAME));
        } catch (PageImportException $e) {
            foreach ($e->errors as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        if ($output === '') {
            $this->output->write($export['contents'], false, OutputInterface::OUTPUT_RAW);
            if ($export['omitted'] !== []) {
                // On standard error, so a file written from standard output stays clean.
                $this->getOutput()->getErrorStyle()->warning(__('dixlase-pages::commands.export.assets_omitted', ['keys' => implode(', ', $export['omitted'])]));
            }

            return self::SUCCESS;
        }

        $dir = dirname($output);
        $files = [$output => $export['contents']];
        foreach ($export['assets'] as $name => $contents) {
            $files[$dir.DIRECTORY_SEPARATOR.$name] = $contents;
        }

        // Nothing is written unless every file may be.
        if (! $this->option('force')) {
            foreach (array_keys($files) as $path) {
                if (File::exists($path)) {
                    $this->error(__('dixlase-pages::commands.export.file_exists', ['path' => $path]));

                    return self::FAILURE;
                }
            }
        }

        File::ensureDirectoryExists($dir);
        foreach ($files as $path => $contents) {
            File::put($path, $contents);
        }
        $this->info(__('dixlase-pages::commands.export.written', ['id' => $page->id, 'path' => $page->path(), 'file' => $output]));
        foreach (array_keys($export['assets']) as $name) {
            $this->line('  '.$dir.DIRECTORY_SEPARATOR.$name);
        }

        return self::SUCCESS;
    }
}
