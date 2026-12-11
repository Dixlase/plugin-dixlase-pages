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

return [
    'publish_section' => 'Publish Settings',
    'title' => 'Title',
    'title_placeholder' => 'Enter page title',
    'slug' => 'Slug',
    'slug_help' => 'URL identifier. Only lowercase letters, numbers, and hyphens. Auto-generated from title if empty.',
    'status' => 'Status',
    'published_at' => 'Publish Date & Time',
    'published_at_help' => 'Set the date and time for scheduled publishing.',
    'sidebar_open' => 'Open settings sidebar',
    'sidebar_close' => 'Close settings sidebar',
    'editor_type_help' => 'The editor type can only be selected when creating a new page and cannot be changed after saving.',
    'public_url_label' => 'Public URL',
    'planned_url_label' => 'URL when published',
    'url_from_title' => 'With no slug, one is made from the title when the page is saved.',
    'url_changes_on_save' => 'Saving changes the URL of this page.',
    'public_url_open' => 'Open the page in a new tab',
    'public_url_copy' => 'Copy the URL',
    'public_url_copied' => 'Copied',
    'preview' => 'Preview',
    'preview_help' => 'Preview current content in a new window before saving.',
    'tab_content' => 'Content',
    'tab_css' => 'CSS',
    'tab_js' => 'JavaScript',
    'css_placeholder' => 'Enter custom CSS for this page...',
    'js_placeholder' => 'Enter custom JavaScript for this page...',
    'lang' => 'Language',
    'lang_help' => 'Language for this page.',
    'lang_edit_help' => 'Source language for this page. Changing it affects which locale serves this row at /{locale}/page/... and may orphan existing translation overlays attached to the old language.',
    'simple_mode_notice' => 'Some settings are automatically configured in Simple mode. Switch to Advanced mode to customize all settings.',
    'advanced_editor_notice' => 'This page uses an advanced editor type. You can continue editing it, but new pages in Simple mode are limited to GUI and Markdown editors.',
    'slug_auto_generated' => 'The slug will be auto-generated from the title.',
    'meta_section' => 'Page Information',
    'meta_locked_help' => 'Editor type, language, and storage method can only be selected at initial creation. To change them, create a new page.',
    'revisions_section' => 'Revisions',
    'slug_section' => 'Slug and Parent Page',
    'summary_scheduled' => 'Scheduled: :date',
    'summary_set' => 'Set',
    'summary_none' => 'None',
    'seo_section' => 'SEO',
    'revisions_button' => 'Revision History',
    'revisions_help' => 'View save history and restore a previous version.',
];
