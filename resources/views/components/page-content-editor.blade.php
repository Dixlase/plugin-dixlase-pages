{{--
This file is part of Dixlase Pages.

Copyright (C) 2026 exc-D inc. and Dixlase contributors
https://exc-d.com

Dixlase Pages is dual-licensed. You may use this file under either:

  (a) the GNU General Public License version 3, as published
      by the Free Software Foundation; or

  (b) a commercial license agreement obtained from exc-D inc.

Unless you have entered into a commercial license agreement, this
file is governed by the GPL terms below.

This program is free software: you can redistribute it and/or modify
it under the terms of the GNU General Public License as published by
the Free Software Foundation, version 3 of the License.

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
    // Parent id => URL path ("ancestor-slug/.../parent-slug"), for the
    // page's URL under the preview button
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
    // The page's front URL with publicUrlPlaceholder in place of its path
    'publicUrlTemplate' => '',
    'publicUrlPlaceholder' => 'dixlase-public-url-path',
    // Status and publish date (the stored UTC value, or old() input)
    'statusValue' => 'draft',
    'publishedAtValue' => null,
    // Whether the member may publish; drafts only otherwise
    'canPublish' => true,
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
    // The page (null on create) and its language, for the source-language
    // field
    'page' => null,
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

@php
    // The path in front of a page's own path ("/page" unless the route slug
    // was changed), taken from the front URL template so the parent help
    // shows the site's real URL (#175).
    $publicUrlPrefix = $publicUrlTemplate !== ''
        ? rtrim((string) parse_url(\Illuminate\Support\Str::before($publicUrlTemplate, $publicUrlPlaceholder), PHP_URL_PATH), '/')
        : '/page';
@endphp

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
        'slug' => old('slug', $slugValue),
        'isEditMode' => (bool) $isEditMode,
        'fileStorageBasePath' => $fileStorageBasePath,
        'isSimpleMode' => (bool) $isSimpleMode,
        'isAdvancedEditor' => (bool) $isAdvancedEditor,
    ];
@endphp
<div x-data="pageEditor" data-page-editor-config="{{ json_encode($pageEditorConfig) }}">

        {{-- ===== Main Content Area ===== --}}

        {{-- Title, at the top of the centre column as the blog's editor
             places it (#142). The content editor sends it to the live
             preview (titleField). --}}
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
            titleField="title"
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
                 read, or where any other will be once published (#142). It
                 follows the slug field and the parent page as they change;
                 an empty slug is made from the title when saving. --}}
            <x-content-editor.public-url
                :template="$publicUrlTemplate"
                :placeholder="$publicUrlPlaceholder"
                slugInput="slug"
                :slug="old('slug', $slugValue)"
                :savedSlug="(string) $savedSlug"
                :visible="(bool) $pageVisible"
                prefixInput="parent_id"
                :prefixes="$parentPaths"
                :prefix="(string) old('parent_id', $parentValue)"
                :savedPrefix="(string) $savedParentId"
                :emptyNote="$isSimpleMode && ! $isEditMode ? __('dixlase-pages::components/page-content-editor.slug_auto_generated') : null"
            />

            {{-- The rest opens and closes in core's content editor sections
                 (#113), as the blog's editor does. Only "Slug and parent
                 page" starts open, and only on the create screen; a section
                 holding a validation error opens, and each viewer's choice
                 is remembered. A closed section shows a
                 summary next to its title. --}}
            @php
                $pageInfoCard = collect($editorCardOptions)->firstWhere('value', $editorType);
                $pageInfoSummary = collect([
                    $isEditMode ? ($pageInfoCard['label'] ?? null) : null,
                    $multilingualEnabled && filled($langValue) ? \App\Helpers\LocaleHelper::getLocaleName((string) $langValue, false) : null,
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
                            class="block w-full rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 text-sm px-3 py-2 focus:ring-blue-500 focus:border-blue-500"
                        >
                            <option value="">{{ __('dixlase-pages::admin/pages/form.parent_id_top_level') }}</option>
                            @foreach($parentOptions as $optionId => $optionLabel)
                                <option value="{{ $optionId }}" @selected((string) $optionId === (string) $parentValue)>{{ $optionLabel }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            {{ __('dixlase-pages::admin/pages/form.parent_id_help', ['prefix' => $publicUrlPrefix]) }}
                        </p>
                        @include('components::form-error', ['name' => 'parent_id'])
                    </div>
                </div>
            </x-content-editor.sidebar-section>

            {{-- SEO meta, while the SEO plugin is on for pages. The section is
                 the SEO plugin's own; <x-dynamic-component> resolves it at
                 runtime, so this view compiles without that plugin, and an
                 SEO plugin too old to have it shows no section (saving then
                 leaves the stored meta alone). --}}
            @if($seoMetaEnabled && view()->exists('dixlase-seo::components.editor-section'))
                <x-dynamic-component
                    component="dixlase-seo::editor-section"
                    :seoMeta="$seoMeta"
                    :seoOgpMedia="$seoOgpMedia"
                    rememberKey="dixlase-pages.page.seo"
                />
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
                                {{-- Simple mode offers no storage choice; it shows where the page is --}}
                                @if($isSimpleMode)
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-gray-100 dark:bg-gray-800 text-gray-600 dark:text-gray-300 border border-gray-200 dark:border-gray-600">
                                        <i class="fas {{ $storageType === 'file' ? 'fa-file-code' : 'fa-database' }} text-gray-500 dark:text-gray-400"></i>
                                        {{ $storageOptions[$storageType] ?? $storageType }}
                                    </span>
                                @endif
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

                            {{-- Simple mode: the page stays where it is --}}
                            @if($isSimpleMode)
                                <input type="hidden" name="storage_type" value="{{ $storageType }}">
                            @endif
                        @endif

                        {{-- The storage method, on the create and the edit screen
                             (advanced mode only). Saving a page with another
                             method moves its body, CSS and JavaScript. --}}
                        @if(! $isSimpleMode)
                            <div>
                                @include('components::form-label', [
                                    'for' => 'storage_type',
                                    'text' => __('common.content_storage.label'),
                                ])

                                <x-form-select
                                    name="storage_type"
                                    :options="$storageOptions"
                                    :value="old('storage_type', $storageType)"
                                    xModel="storageType"
                                />
                                <ul class="mt-2 space-y-1 text-sm text-gray-500 dark:text-gray-400">
                                    @foreach ($storageDescriptions as $value => $description)
                                        <li><span class="font-medium text-gray-700 dark:text-gray-300">{{ $storageOptions[$value] }}</span> — {{ $description }}</li>
                                    @endforeach
                                </ul>
                                @include('components::form-error', ['name' => 'storage_type'])
                            </div>
                        @endif

                        {{-- The files a file-stored page keeps: the body, and the
                             CSS and JavaScript its editor type carries --}}
                        <div x-show="isFileStorage" x-cloak class="p-4 bg-blue-50 dark:bg-blue-900/20 border border-blue-200 dark:border-blue-800 rounded-lg">
                            <div class="flex items-start">
                                <i class="fas fa-info-circle text-blue-500 mt-1 mr-3"></i>
                                <div class="flex-1 min-w-0">
                                    <div class="font-medium text-blue-900 dark:text-blue-100 mb-2">
                                        {{ __('common.content_storage.file_info_title') }}
                                    </div>
                                    <div class="text-sm text-blue-800 dark:text-blue-200 space-y-1">
                                        <p>{{ __('common.content_storage.file_info_description') }}</p>
                                        <p class="font-mono text-xs bg-white dark:bg-gray-800 p-2 rounded mt-2 break-all" x-text="filePath" data-page-file-path></p>
                                        <p class="font-mono text-xs bg-white dark:bg-gray-800 p-2 rounded break-all" x-show="hasCssFile" data-page-css-path>
                                            CSS: <span x-text="cssFilePath"></span>
                                        </p>
                                        <p class="font-mono text-xs bg-white dark:bg-gray-800 p-2 rounded break-all" x-show="hasJsFile" data-page-js-path>
                                            JS: <span x-text="jsFilePath"></span>
                                        </p>
                                    </div>
                                    <p class="mt-3 text-xs text-amber-800 dark:text-amber-200">
                                        <i class="fas fa-triangle-exclamation mr-1"></i>
                                        {{ __('components/content-editor.storage_file_warning') }}
                                    </p>
                                </div>
                            </div>
                        </div>

                        {{-- The language the page is written in, while the site
                             serves more than one locale (the component renders
                             nothing otherwise; the requests then keep the page's
                             language, or the site default for a new page).
                             Changing it on a saved page moves its translations,
                             with a confirmation when the new language has none. --}}
                        <x-content-editor.source-language
                            :model="$page"
                            :fields="\Plugins\DixlasePages\App\Models\DixlasePagesPage::TRANSLATED_FIELDS"
                            :sourceLocale="$isEditMode ? $page?->lang : null"
                            :value="$langValue"
                        />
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

            {{-- Publish settings, last as in the blog's editor. A member who
                 may not publish is offered drafts only. --}}
            <x-content-editor.publish-settings
                :status="$statusValue"
                :statuses="$canPublish ? null : [\App\Enums\ContentStatus::DRAFT]"
                :publishedAt="$publishedAtValue"
                :open="false"
                rememberKey="dixlase-pages.page.publish"
            />

        </x-admin.right-sidebar>

</div>

@if($guiEditorAssetHtml)
    {!! $guiEditorAssetHtml !!}
@endif
