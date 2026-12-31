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

namespace Plugins\DixlasePages\App\Services;

use App\Enums\ContentEditorType;
use App\Helpers\DateTimeHelper;
use App\Services\Content\FileContentPublisher;
use Plugins\DixlasePages\App\Models\DixlasePagesPage;
use Plugins\DixlasePages\App\Support\Import\PageImportException;
use Plugins\DixlasePages\App\Support\Import\PageVersion;

/**
 * Write a page as the file the import reads
 *
 * The way back from {@see PageImporter}: a page edited in the admin can be
 * continued in a file, and importing that file again leaves the page as it
 * is. The front matter names the page by `parent` (its parent's slug path,
 * left out for a top-level page) and `slug`, and carries `revision`, the
 * page's version when the file was taken.
 *
 * Markdown and HTML pages are exported, with `editor` naming which. Images
 * in the body keep their site paths, which the import leaves alone. The
 * page's own CSS and JavaScript are returned as files to write next to the
 * page file, named by `custom_css` / `custom_js`; without a name for them
 * they are left out, and the import keeps the page's current ones.
 */
class PageExporter
{
    /**
     * The file, and the CSS / JavaScript files to write next to it
     *
     * `assets` maps a file name to its contents; `omitted` lists the keys
     * left out because no name was given for their files.
     *
     * @param  ?string  $assetName  The name, without extension, of the CSS /
     *                              JavaScript files; null leaves them out
     * @return array{contents: string, extension: string, assets: array<string, string>, omitted: list<string>}
     *
     * @throws PageImportException
     */
    public function export(DixlasePagesPage $page, ?string $assetName = null): array
    {
        if (! in_array($page->editor_type, [ContentEditorType::MARKDOWN, ContentEditorType::HTML], true)) {
            throw new PageImportException([__('dixlase-pages::commands.export.editor_not_exportable', ['path' => $page->path(), 'editor' => $page->editor_type->slug()])]);
        }

        $parts = $this->parts($page);
        $attributes = $page->getAttributes();

        $lines = ['title: '.$this->quote((string) ($attributes['title'] ?? ''))];
        $segments = $page->pathSegments();
        array_pop($segments);
        if ($segments !== []) {
            $lines[] = 'parent: '.$this->quote(implode('/', $segments));
        }
        $lines[] = 'slug: '.$this->quote((string) $page->slug);
        $lines[] = 'lang: '.$this->quote((string) $page->lang);
        $lines[] = 'status: '.$page->status->slug();
        $lines[] = 'editor: '.$page->editor_type->slug();

        $publishedAt = DateTimeHelper::display($page->published_at, 'Y-m-d H:i:s');
        if ($publishedAt !== null) {
            $lines[] = 'published_at: '.$this->quote($publishedAt);
        }

        $assets = [];
        $omitted = [];
        foreach (['custom_css' => 'css', 'custom_js' => 'js'] as $key => $extension) {
            $value = $parts[$key] ?? '';
            if ($value === '') {
                continue;
            }
            if ($assetName === null) {
                $omitted[] = $key;

                continue;
            }

            $name = $assetName.'.'.$extension;
            $assets[$name] = $value;
            $lines[] = $key.': '.$this->quote('./'.$name);
        }

        $lines[] = 'revision: '.PageVersion::token($page);

        return [
            'contents' => "---\n".implode("\n", $lines)."\n---\n\n".($parts['content'] ?? ''),
            'extension' => $page->editor_type === ContentEditorType::HTML ? 'html' : 'md',
            'assets' => $assets,
            'omitted' => $omitted,
        ];
    }

    /**
     * The body, CSS and JavaScript the editor shows: a page stored as files
     * is edited from its working copy, which may hold a change not applied
     * yet. Written as stored, so importing them again changes nothing.
     *
     * @return array<string, string>
     */
    private function parts(DixlasePagesPage $page): array
    {
        if ($page->usesFileStorage()) {
            return app(FileContentPublisher::class)->readFiles($page);
        }

        $attributes = $page->getAttributes();
        $parts = ['content' => (string) ($attributes['content'] ?? '')];
        foreach (array_keys($page->fileContentParts()) as $part) {
            $parts[$part] = (string) ($attributes[$part] ?? '');
        }

        return $parts;
    }

    /**
     * A double-quoted value the front matter reads back unchanged
     */
    private function quote(string $value): string
    {
        return '"'.addcslashes($value, "\\\"\n\r\t").'"';
    }
}
