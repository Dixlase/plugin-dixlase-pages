{{--
This file is part of Dixlase Pages.

Copyright (C) 2026 exc-D inc. and Dixlase contributors
https://exc-d.com

Dixlase Pages is dual-licensed. You may use this file under either:

  (a) the GNU General Public License version 3 or later, as published
      by the Free Software Foundation; or

  (b) a commercial license agreement obtained from exc-D inc.

Unless you have entered into a commercial license agreement, this
file is governed by the GPL terms below.

This program is free software: you can redistribute it and/or modify
it under the terms of the GNU General Public License as published by
the Free Software Foundation, either version 3 of the License, or
(at your option) any later version.

This program is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
GNU General Public License for more details.

You should have received a copy of the GNU General Public License
along with this program. If not, see <https://www.gnu.org/licenses/>.
--}}

@props([
    // 親ページ候補オプション (id => 表示ラベル)
    'parentOptions' => [],
    // 現在選択中の親ページ id (null = トップレベル)
    'parentValue' => null,
    // 親 id → 公開 URL パス (id => "ancestor-slug/.../parent-slug")
    // URL プレビューが親階層を含めるために使う。
    'parentPaths' => [],
    // タイトル
    'title' => '',
    // エディター & ストレージ
    'storageType' => 'database',
    'editorType' => 'html',
    'content' => '',
    'identifier' => '',
    'editorCardOptions' => [],
    'storageOptions' => [],
    'storageDescriptions' => [],
    // スラッグ
    'slugValue' => '',
    'slugBaseUrl' => '',
    // ステータス
    'statusValue' => 'draft',
    'statusOptions' => [],
    'publishedAtValue' => '',
    // ページID（API用）
    'pageId' => null,
    // 編集モードフラグ
    'isEditMode' => false,
    // The saved page's slug and parent ('' / null for a new page), and
    // whether it is on the site now: the URL under the preview button
    // offers its open link only while the form still names that address.
    'savedSlug' => '',
    'savedParentId' => null,
    'pageVisible' => false,
    // ファイル保存時の表示用ベースパス
    'fileStorageBasePath' => '',
    // プレビューURL（別タブ）
    'previewUrl' => '',
    // iframeプレビューフレームURL
    'previewFrameUrl' => '',
    // サーバーサイドレンダリングURL
    'previewRenderUrl' => '',
    // カスタムCSS/JS
    'customCss' => '',
    'customJs' => '',
    // 言語オプション
    'languageOptions' => [],
    'langValue' => '',
    // Whether the multilingual plugin is active; toggles language UI visibility.
    'multilingualEnabled' => false,
    // 簡単モード
    'isSimpleMode' => false,
    'isAdvancedEditor' => false,
    // The CSS tab for Markdown too (members who may author scripts)
    'markdownCss' => false,
    // GUI editor plugin info
    'guiEditorInfo' => null,
    'guiEditorAssetHtml' => '',
    'hasGuiEditor' => false,
    // SEOメタ（SEOプラグイン連携、optional依存）
    'seoMetaEnabled' => false,
    'seoMeta' => null,
    'seoOgpMedia' => null,
])

{{--
Layout:
+----------------------------------+---+----------------------+
| Main Content                     |[>]| Right Sidebar        |
|  Title                           |   | Preview              |
|  Editor Type (radio cards)       |   | Page URL             |
|  Content Editor                  |   | > Slug and parent    |
|                                  |   | > SEO                |
|                                  |   | > Page information   |
|                                  |   | > Revisions          |
|                                  |   | > Publish settings   |
+----------------------------------+---+----------------------+
--}}

@php
    // pageEditor's initial state, read by its init() from one data
    // attribute so the directive carries no object literal.
    $pageEditorConfig = [
        'storageType' => old('storage_type', $storageType),
        'editorType' => old('editor_type', $editorType),
        'identifier' => $identifier,
        'status' => $statusValue,
        'slug' => old('slug', $slugValue),
        'publishedAt' => $publishedAtValue,
        'slugBaseUrl' => $slugBaseUrl,
        'parentId' => old('parent_id', $parentValue),
        'parentPaths' => $parentPaths,
        'isEditMode' => (bool) $isEditMode,
        'savedSlug' => (string) $savedSlug,
        'savedParentId' => $savedParentId,
        'visible' => (bool) $pageVisible,
        'fileStorageBasePath' => $fileStorageBasePath,
        'lang' => $langValue,
        'isSimpleMode' => (bool) $isSimpleMode,
        'isAdvancedEditor' => (bool) $isAdvancedEditor,
    ];
@endphp
<div x-data="pageEditor" data-page-editor-config="{{ json_encode($pageEditorConfig) }}">

        {{-- ===== Main Content Area ===== --}}

        {{-- Title, at the top of the centre column as the blog's editor
             places it (#142). pageEditor sends it to the live preview. --}}
        <div class="mb-6">
            <x-form-label for="title" :text="__('dixlase-pages::components/page-content-editor.title')" :required="true" />
            @include('components::form-text', [
                'name' => 'title',
                'value' => $title,
                'placeholder' => __('dixlase-pages::components/page-content-editor.title_placeholder'),
            ])
            @include('components::form-error', ['name' => 'title'])
        </div>

        {{-- Core's shared content editor: editor type cards (create; the
             cards the form offers, already narrowed by mode and role), the
             Markdown / HTML field with "Insert image", the CSS / JS tabs
             (advanced mode, HTML) and the split-pane live preview (edit).
             Every preview render goes through previewRenderUrl, so it
             follows the published page's rules (raw HTML inside Markdown is
             escaped). pageEditor keeps the page's own state (slug, parent,
             status, storage) and hears the editor type through
             editor-type-changed. --}}
        <x-form-content-editor
            :storageType="old('storage_type', $storageType)"
            :editorType="old('editor_type', $editorType)"
            :content="old('content', $content)"
            :identifier="$identifier"
            :showStorageSelector="false"
            :showEditorSelector="! $isEditMode"
            :editors="collect($editorCardOptions)->pluck('value')->all()"
            :editorHelp="$isEditMode ? null : __('dixlase-pages::components/page-content-editor.editor_type_help')"
            :guiEditorInfo="$guiEditorInfo"
            :preview="(bool) $previewFrameUrl"
            :previewFrameUrl="$previewFrameUrl"
            :previewUrl="$previewRenderUrl"
            previewRender="server"
            :assetTabs="! $isSimpleMode"
            :markdownCss="$markdownCss"
            :customCss="old('custom_css', $customCss)"
            :customJs="old('custom_js', $customJs)"
            :cssPlaceholder="__('dixlase-pages::components/page-content-editor.css_placeholder')"
            :jsPlaceholder="__('dixlase-pages::components/page-content-editor.js_placeholder')"
        />
        @include('components::form-error', ['name' => 'editor_type'])
        @include('components::form-error', ['name' => 'content'])

        {{-- ===== Right Sidebar ===== --}}
        <x-admin.right-sidebar
            :openLabel="__('dixlase-pages::components/page-content-editor.sidebar_open')"
            :closeLabel="__('dixlase-pages::components/page-content-editor.sidebar_close')"
            panelClass="page-editor-right-sidebar"
        >

            {{-- Simple mode notice --}}
            @if($isSimpleMode)
                <x-ui-message type="info" :message="__('dixlase-pages::components/page-content-editor.simple_mode_notice')" textSize="text-xs" />
            @endif

            {{-- Advanced editor notice (HTML/Blade page in simple mode) --}}
            @if($isSimpleMode && $isAdvancedEditor)
                <x-ui-message type="warning" :message="__('dixlase-pages::components/page-content-editor.advanced_editor_notice')" textSize="text-xs" />
            @endif

            {{-- Preview in new tab --}}
            <x-content-editor.new-tab-preview :url="$previewUrl" />

            {{-- The page's URL, for every page: where a page on the site is
                 read, or where any other will be once published (#142).
                 pageEditor follows the slug field and the parent page as
                 they change. The open link is for a page on the site whose
                 slug and parent are unchanged; any other URL answers 404
                 until saved and published, and the preview button shows the
                 page meanwhile. An empty slug is made from the title when
                 saving, which the screen cannot predict. --}}
            @php
                $currentSlug = trim((string) old('slug', $slugValue));
                $currentParentId = (string) old('parent_id', $parentValue);
                $currentParentPath = $currentParentId !== '' ? ($parentPaths[$currentParentId] ?? '') : '';
                $currentUrl = $currentSlug === ''
                    ? ''
                    : $slugBaseUrl.($currentParentPath !== '' ? $currentParentPath.'/' : '').$currentSlug;
                $urlCanOpen = $pageVisible
                    && $currentSlug === (string) $savedSlug
                    && $currentParentId === (string) $savedParentId;
            @endphp
            <div class="mt-3" data-page-url>
                <p class="text-xs font-semibold text-gray-700 dark:text-gray-300">
                    {{ __($pageVisible ? 'dixlase-pages::components/page-content-editor.public_url_label' : 'dixlase-pages::components/page-content-editor.planned_url_label') }}
                </p>

                {{-- The whole URL, wrapped where it has to be; the buttons stay at its top. --}}
                <p class="mt-1 flex min-w-0 items-start gap-2 text-xs" x-show="hasUrl" @if ($currentUrl === '') x-cloak @endif>
                    <span class="min-w-0 flex-1 break-all text-gray-600 dark:text-gray-400" x-text="pageUrl">{{ $currentUrl }}</span>
                    {{-- Only a URL that can be opened is written as a link; the
                         script sets it as the slug changes, while the link is hidden. --}}
                    <a @if ($urlCanOpen) href="{{ $currentUrl }}" @endif :href="openUrl" target="_blank" rel="noopener"
                       x-show="canOpenUrl" @if (! $urlCanOpen) x-cloak @endif
                       class="shrink-0 text-blue-600 hover:text-blue-800 dark:text-blue-400 dark:hover:text-blue-300"
                       title="{{ __('dixlase-pages::components/page-content-editor.public_url_open') }}"
                       aria-label="{{ __('dixlase-pages::components/page-content-editor.public_url_open') }}">
                        <i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i>
                    </a>
                    <button type="button"
                            @click="copyPageUrl"
                            class="shrink-0 text-gray-500 hover:text-gray-800 dark:text-gray-400 dark:hover:text-gray-200"
                            title="{{ __('dixlase-pages::components/page-content-editor.public_url_copy') }}"
                            aria-label="{{ __('dixlase-pages::components/page-content-editor.public_url_copy') }}">
                        <i x-show="!urlCopied" class="fas fa-copy" aria-hidden="true"></i>
                        <i x-show="urlCopied" x-cloak class="fas fa-check text-green-600 dark:text-green-400" aria-hidden="true"></i>
                        <span x-show="urlCopied" x-cloak class="sr-only" role="status">{{ __('dixlase-pages::components/page-content-editor.public_url_copied') }}</span>
                    </button>
                </p>

                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400" x-show="!hasUrl" @if ($currentUrl !== '') x-cloak @endif>
                    {{ __($isSimpleMode && ! $isEditMode ? 'dixlase-pages::components/page-content-editor.slug_auto_generated' : 'dixlase-pages::components/page-content-editor.url_from_title') }}
                </p>
                <p class="mt-1 text-xs text-amber-700 dark:text-amber-300" x-show="urlChangesOnSave" @if (! ($pageVisible && $currentUrl !== '' && ! $urlCanOpen)) x-cloak @endif>
                    {{ __('dixlase-pages::components/page-content-editor.url_changes_on_save') }}
                </p>
            </div>

            {{-- The rest opens and closes in core's content editor sections
                 (#113), as the blog's editor does. Only "Slug and parent
                 page" starts open, and only on the create screen; a section
                 holding a validation error opens, and each viewer's choice
                 is remembered. A closed section shows a
                 summary next to its title. --}}
            @php
                $publishSummary = $statusOptions[$statusValue] ?? $statusValue;
                if ($statusValue === 'scheduled' && filled($publishedAtValue)) {
                    $publishSummary = __('dixlase-pages::components/page-content-editor.summary_scheduled', [
                        'date' => str_replace('T', ' ', (string) $publishedAtValue),
                    ]);
                }
                $seoSummary = filled(old('seo_meta.description', $seoMeta?->description ?? null))
                    ? __('dixlase-pages::components/page-content-editor.summary_set')
                    : __('dixlase-pages::components/page-content-editor.summary_none');
                $pageInfoCard = collect($editorCardOptions)->firstWhere('value', $editorType);
                $pageInfoSummary = collect([
                    $isEditMode ? ($pageInfoCard['label'] ?? null) : null,
                    $multilingualEnabled ? ($languageOptions[$langValue] ?? null) : null,
                    $isSimpleMode ? null : ($storageOptions[$storageType] ?? null),
                ])->filter()->implode(' · ');
            @endphp

            {{-- Slug and parent page: both shape the page's URL --}}
            <x-content-editor.sidebar-section
                :title="__('dixlase-pages::components/page-content-editor.slug_section')"
                icon="fas fa-link"
                :open="! $isEditMode"
                :summary="(string) old('slug', $slugValue)"
                :errorFields="['slug', 'parent_id']"
                rememberKey="dixlase-pages.page.slug"
            >
                <div class="space-y-5">
                    {{-- Slug --}}
                    @if($isSimpleMode && !$isEditMode)
                        {{-- Simple mode (new page): slug auto-generated from title --}}
                        <div>
                            <p class="text-sm text-gray-500 dark:text-gray-400">
                                <i class="fas fa-info-circle mr-1"></i>
                                {{ __('dixlase-pages::components/page-content-editor.slug_auto_generated') }}
                            </p>
                            @include('components::form-error', ['name' => 'slug'])
                        </div>
                    @else
                        <div>
                            @include('components::form-label', [
                                'for' => 'slug',
                                'text' => __('dixlase-pages::components/page-content-editor.slug'),
                            ])
                            @include('components::form-text', [
                                'name' => 'slug',
                                'value' => $slugValue,
                                'xModel' => 'slug',
                            ])
                            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                                {{ __('dixlase-pages::components/page-content-editor.slug_help') }}
                            </p>
                            @include('components::form-error', ['name' => 'slug'])
                        </div>
                    @endif

                    {{-- Parent page (hierarchy). Kept with the slug because it shapes
                         the page's URL under the preview button.
                         The candidate list is built server-side and already excludes
                         the current page and its descendants (cycle prevention) plus
                         anything that would push the subtree past MAX_DEPTH. --}}
                    <div>
                        <label for="parent_id" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                            {{ __('dixlase-pages::admin/pages/form.parent_id') }}
                        </label>
                        <select
                            id="parent_id"
                            name="parent_id"
                            x-model="parentId"
                            class="block w-full rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 text-sm px-3 py-2 focus:ring-blue-500 focus:border-blue-500"
                        >
                            <option value="">{{ __('dixlase-pages::admin/pages/form.parent_id_top_level') }}</option>
                            @foreach($parentOptions as $optionId => $optionLabel)
                                <option value="{{ $optionId }}">{{ $optionLabel }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            {{ __('dixlase-pages::admin/pages/form.parent_id_help') }}
                        </p>
                        @include('components::form-error', ['name' => 'parent_id'])
                    </div>
                </div>
            </x-content-editor.sidebar-section>

            {{-- SEO meta settings (shown only when the SEO plugin is enabled and declares seo-meta) --}}
            {{-- <x-dynamic-component> resolves components at runtime, so it's safe even when the SEO plugin is disabled --}}
            @if($seoMetaEnabled)
                <x-content-editor.sidebar-section
                    :title="__('dixlase-pages::components/page-content-editor.seo_section')"
                    icon="fas fa-magnifying-glass"
                    :summary="$seoSummary"
                    :errorFields="['seo_meta', 'seo_meta.*']"
                    rememberKey="dixlase-pages.page.seo"
                >
                    <div class="space-y-5">
                        <x-dynamic-component
                            component="dixlase-seo::meta-fields"
                            :description="$seoMeta?->description"
                            :ogpMediaId="$seoMeta?->ogpMediaId"
                            :ogpMedia="$seoOgpMedia"
                        />
                    </div>
                </x-content-editor.sidebar-section>
            @endif

            {{-- Simple mode: save format is fixed via hidden input --}}
            @if($isSimpleMode)
                <input type="hidden" name="storage_type" value="database">
            @endif

            {{-- Page information --}}
            @if($isEditMode || ! $isSimpleMode || $multilingualEnabled)
                <x-content-editor.sidebar-section
                    :title="__('dixlase-pages::components/page-content-editor.meta_section')"
                    icon="fas fa-circle-info"
                    :summary="$pageInfoSummary"
                    :errorFields="['storage_type', 'lang']"
                    rememberKey="dixlase-pages.page.info"
                >
                    <div class="space-y-5">
                        {{-- Edit: what was fixed at creation, and the translate button --}}
                        @if($isEditMode)
                            <div class="flex flex-wrap items-center gap-2 text-xs">
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-gray-100 dark:bg-gray-800 text-gray-600 dark:text-gray-300 border border-gray-200 dark:border-gray-600">
                                    <i class="{{ $pageInfoCard['icon'] ?? 'fas fa-file' }}" style="color: {{ $editorColors[$editorType] ?? 'gray' }}"></i>
                                    {{ $pageInfoCard['label'] ?? $editorType }}
                                </span>
                                @if($multilingualEnabled)
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-gray-100 dark:bg-gray-800 text-gray-600 dark:text-gray-300 border border-gray-200 dark:border-gray-600">
                                        <i class="fas fa-globe"></i>
                                        {{ $languageOptions[$langValue] ?? $langValue }}
                                    </span>
                                @endif
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-gray-100 dark:bg-gray-800 text-gray-600 dark:text-gray-300 border border-gray-200 dark:border-gray-600">
                                    <i class="fas {{ $storageType === 'file' ? 'fa-file-code' : 'fa-database' }} text-gray-500 dark:text-gray-400"></i>
                                    {{ $storageOptions[$storageType] ?? $storageType }}
                                </span>
                            </div>
                            <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                                {{ __('dixlase-pages::components/page-content-editor.meta_locked_help') }}
                            </p>

                            {{-- Translate button, through core's seam: it renders nothing unless
                                 an extension translates pages (#83) --}}
                            <div class="mt-3">
                                <x-admin.translate-button
                                    type="dixlase-pages:page"
                                    :id="$pageId"
                                    :source-locale="$langValue"
                                />
                            </div>

                            {{-- In edit mode, send meta info via hidden input --}}
                            <input type="hidden" name="storage_type" value="{{ $storageType }}">
                            <input type="hidden" name="lang" value="{{ $langValue }}">

                            {{-- Display info for file storage --}}
                            @if($storageType === 'file')
                                <div class="mt-3 p-4 bg-blue-50 dark:bg-blue-900/20 border border-blue-200 dark:border-blue-800 rounded-lg">
                                    <div class="flex items-start">
                                        <i class="fas fa-info-circle text-blue-500 mt-1 mr-3"></i>
                                        <div class="flex-1">
                                            <div class="font-medium text-blue-900 dark:text-blue-100 mb-2">
                                                {{ __('common.content_storage.file_info_title') }}
                                            </div>
                                            <div class="text-sm text-blue-800 dark:text-blue-200 space-y-1">
                                                <p>{{ __('common.content_storage.file_info_description') }}</p>
                                                <p class="font-mono text-xs bg-white dark:bg-gray-800 p-2 rounded mt-2 break-all" x-text="filePath"></p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @endif
                        @endif

                        {{-- Create: the save method is selectable (fixed in simple mode) --}}
                        @if(! $isSimpleMode && ! $isEditMode)
                            <div>
                                @include('components::form-label', [
                                    'for' => 'storage_type',
                                    'text' => __('common.content_storage.label'),
                                ])

                                <x-form-select
                                    name="storage_type"
                                    :options="$storageOptions"
                                    :value="$storageType"
                                    xModel="storageType"
                                />
                                <ul class="mt-2 space-y-1 text-sm text-gray-500 dark:text-gray-400">
                                    @foreach ($storageDescriptions as $value => $description)
                                        <li><span class="font-medium text-gray-700 dark:text-gray-300">{{ $storageOptions[$value] }}</span> — {{ $description }}</li>
                                    @endforeach
                                </ul>

                                {{-- Display info for file storage --}}
                                <div x-show="isFileStorage" x-cloak class="mt-3 p-4 bg-blue-50 dark:bg-blue-900/20 border border-blue-200 dark:border-blue-800 rounded-lg">
                                    <div class="flex items-start">
                                        <i class="fas fa-info-circle text-blue-500 mt-1 mr-3"></i>
                                        <div class="flex-1">
                                            <div class="font-medium text-blue-900 dark:text-blue-100 mb-2">
                                                {{ __('common.content_storage.file_info_title') }}
                                            </div>
                                            <div class="text-sm text-blue-800 dark:text-blue-200 space-y-1">
                                                <p>{{ __('common.content_storage.file_info_description') }}</p>
                                                <p class="font-mono text-xs bg-white dark:bg-gray-800 p-2 rounded mt-2 break-all" x-text="filePath"></p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                @include('components::form-error', ['name' => 'storage_type'])
                            </div>
                        @endif

                        {{-- Language selection --}}
                        {{-- Hidden when the multilingual plugin is inactive: the site only --}}
                        {{-- has one language so the picker would be misleading. The store --}}
                        {{-- request fills `lang` from the site default in that case. --}}
                        @if($multilingualEnabled)
                            <div>
                                @include('components::form-label', [
                                    'for' => 'lang',
                                    'text' => __('dixlase-pages::components/page-content-editor.lang'),
                                ])

                                <x-form-select
                                    name="lang"
                                    :options="$languageOptions"
                                    :value="$langValue"
                                    xModel="lang"
                                />
                                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                    @if($isEditMode)
                                        {{ __('dixlase-pages::components/page-content-editor.lang_edit_help') }}
                                    @else
                                        {{ __('dixlase-pages::components/page-content-editor.lang_help') }}
                                    @endif
                                </p>
                                @include('components::form-error', ['name' => 'lang'])
                            </div>
                        @endif
                    </div>
                </x-content-editor.sidebar-section>
            @endif

            {{-- Revisions (edit only) --}}
            @if($isEditMode && $pageId)
                <x-content-editor.sidebar-section
                    :title="__('dixlase-pages::components/page-content-editor.revisions_section')"
                    icon="fas fa-clock-rotate-left"
                    rememberKey="dixlase-pages.page.revisions"
                >
                    <div class="space-y-5">
                        <x-form-button
                            type="link"
                            icon="fas fa-clock-rotate-left"
                            variant="secondary"
                            size="sm"
                            :href="route('dixlase-pages::admin.pages.revisions.index', ['page' => $pageId])"
                            class="w-full"
                        >
                            {{ __('dixlase-pages::components/page-content-editor.revisions_button') }}
                        </x-form-button>
                        <x-form-help-text :text="__('dixlase-pages::components/page-content-editor.revisions_help')" />
                    </div>
                </x-content-editor.sidebar-section>
            @endif

            {{-- Publish settings, last as in the blog's editor --}}
            <x-content-editor.sidebar-section
                :title="__('dixlase-pages::components/page-content-editor.publish_section')"
                icon="fas fa-calendar-check"
                :summary="$publishSummary"
                :errorFields="['status', 'published_at']"
                rememberKey="dixlase-pages.page.publish"
            >
                <div class="space-y-5">
                    {{-- Status --}}
                    <div>
                        @include('components::form-label', [
                            'for' => 'status',
                            'text' => __('dixlase-pages::components/page-content-editor.status'),
                        ])

                        <x-form-select
                            name="status"
                            :options="$statusOptions"
                            :value="$statusValue"
                            xModel="status"
                        />
                        @include('components::form-error', ['name' => 'status'])
                    </div>

                    {{-- Publication date/time (shown only for scheduled public) --}}
                    <div x-show="status === 'scheduled'" x-cloak x-transition>
                        @include('components::form-label', [
                            'for' => 'published_at',
                            'text' => __('dixlase-pages::components/page-content-editor.published_at'),
                        ])
                        <input type="datetime-local"
                               id="published_at"
                               name="published_at"
                               x-model="publishedAt"
                               class="input-common input-full my-2">
                        <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                            {{ __('dixlase-pages::components/page-content-editor.published_at_help') }}
                        </p>
                        @include('components::form-error', ['name' => 'published_at'])
                    </div>
                </div>
            </x-content-editor.sidebar-section>

        </x-admin.right-sidebar>

</div>

@if($guiEditorAssetHtml)
    {!! $guiEditorAssetHtml !!}
@endif
