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

return [
    'member' => [
        'required' => 'Name the member to act as with --as (an ID, e-mail address or account name).',
        'ambiguous' => '":identifier" is one member\'s ID and another member\'s account name. Use the e-mail address instead.',
        'not_found' => 'No member has the ID, e-mail address or account name ":identifier".',
        'inactive' => 'The member ":identifier" is not active.',
        'not_allowed' => 'The member ":identifier" may not author pages; that needs the editor role or higher.',
    ],

    'page' => [
        'not_found' => 'No page has the path or ID ":identifier".',
        'ambiguous' => '":identifier" is one page\'s path and another page\'s ID. Use the full path or the other value instead.',
    ],

    'import' => [
        'not_local' => 'This site is not local (APP_ENV is ":env"). Importing writes into its database. Pass --force to run without asking.',
        'invalid_storage' => '--storage must be one of: :types (given ":storage").',
        'file_not_found' => 'Not a readable file: :path',
        'no_page_files' => 'No .md or .html files in the directory :path',
        'front_matter_unclosed' => 'The front matter starts with "---" but has no closing "---" line.',
        'front_matter_line' => 'Front matter line :line cannot be read: :text',
        'front_matter_duplicate' => 'Front matter line :line repeats the key ":key".',
        'unknown_key' => 'Unknown front matter key ":key". Allowed: :keys',
        'not_text' => '":key" must be a single value, not a list.',
        'parent_not_found' => 'No page has the path or ID ":parent" given as "parent".',
        'parent_ambiguous' => '"parent: :parent" is one page\'s path and another page\'s ID. Write the full path of the parent instead.',
        'invalid_editor' => '"editor" must be one of: :editors (given ":editor").',
        'html_not_allowed_new' => 'Only a member who may author scripts (admin and above), in the advanced admin mode, can create an HTML page. Write the page in Markdown instead.',
        'editor_not_importable' => 'The page ":path" uses the :editor editor, which has no text body to update from a file. Only Markdown and HTML pages can be.',
        'editor_fixed' => 'The page ":path" is written in :editor, and a saved page\'s editor cannot change, so "editor: :named" cannot be honoured. Leave "editor" out, or write it as :editor.',
        'html_not_allowed' => 'The page ":path" is an HTML page, which only a member who may author scripts (admin and above) can change.',
        'custom_js_html_only' => '"custom_js" is only for HTML pages; a Markdown page never runs a script.',
        'custom_css_not_carried' => '"custom_css" cannot be used with the :editor editor.',
        'custom_assets_not_allowed' => 'Only a member who may author scripts (admin and above) can set :keys.',
        'asset_must_be_local' => ':key must be a path to a local file, relative to the page file.',
        'asset_not_found' => ':key: file not found: :path',
        'live_page' => 'The page ":path" is published or scheduled, and the member\'s role cannot publish, so it cannot be changed.',
        'draft_live_page' => 'The page ":path" is published or scheduled. --draft would take it off the site, so it was left alone; unpublish it in the admin first, or import without --draft.',
        'stale_revision' => 'The page ":path" has changed since this file was exported (file revision :revision, page now :current). Export it again and edit that file, or pass --overwrite to overwrite the changes.',
        'changed_in_admin' => 'The page ":path" was last saved outside the import, for example in the admin. Export it and edit that file, or pass --overwrite to overwrite the changes.',
        'storage_simple_mode' => 'The admin is in simple mode, where a page\'s storage cannot be chosen, so --storage=:storage cannot be honoured. Switch to the advanced mode, or leave --storage out.',
        'image_not_found' => 'Image not found: :path',
        'image_failed' => ':path could not be imported: :error',
        'failed' => 'Nothing was saved.',
        'would_create' => 'Would create the page ":path".',
        'would_update' => 'Would update page #:id (:path).',
        'would_import' => 'Would import :count image(s):',
        'created' => 'Created page #:id (:path) as :status.',
        'updated' => 'Updated page #:id (:path); it is :status.',
        'status_line' => 'Status: :status',
        'storage_line' => 'Storage: :storage',
        'status_lowered' => 'The file asks for :requested, but the member\'s role cannot publish, so the page is :status.',
        'images' => 'Images: :imported imported, :reused already in the library.',
        'summary' => 'Done: :ok imported, :failed failed.',
        'summary_dry_run' => 'Checked: :ok would be imported, :failed would fail.',
    ],

    'export' => [
        'editor_not_exportable' => 'The page ":path" uses the :editor editor, which has no text body to write to a file. Only Markdown and HTML pages can be exported.',
        'assets_omitted' => 'Left out: :keys. Pass --output to write them to files next to the page file; importing this file keeps the page\'s current ones.',
        'file_exists' => ':path already exists. Pass --force to overwrite it.',
        'written' => 'Exported page #:id (:path) to :file.',
    ],

    'list' => [
        'invalid_status' => '--status must be one of: :statuses (given ":status").',
        'none' => 'No pages.',
        'none_trashed' => 'No pages in the trash.',
        'id' => 'ID',
        'title' => 'Title',
        'path' => 'Path',
        'status' => 'Status',
        'lang' => 'Language',
        'storage' => 'Storage',
        'editor' => 'Editor',
        'updated_at' => 'Updated',
    ],
];
