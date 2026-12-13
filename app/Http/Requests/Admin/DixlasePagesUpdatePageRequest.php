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

namespace Plugins\DixlasePages\App\Http\Requests\Admin;

use App\Enums\ContentEditorType;
use App\Enums\ContentStatus;
use App\Enums\ContentStorageType;
use App\Http\Requests\Concerns\ValidatesSourceLanguageChange;
use App\Rules\UniqueContentSlug;
use App\Services\Content\FileContentPublisher;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Plugins\DixlasePages\App\Http\Requests\Admin\Concerns\PreparesPageSettings;
use Plugins\DixlasePages\App\Models\DixlasePagesPage;
use Plugins\DixlasePages\App\Services\ScriptAuthoringPolicy;

class DixlasePagesUpdatePageRequest extends FormRequest
{
    use PreparesPageSettings;
    use ValidatesSourceLanguageChange;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        // An HTML (or legacy Blade) body is script-capable: only members who
        // may author scripts may change such a page. See ScriptAuthoringPolicy.
        $page = $this->route('page');
        if ($page instanceof DixlasePagesPage) {
            return ScriptAuthoringPolicy::canEditEditorType(
                Auth::guard('member')->user(),
                $page->editor_type
            );
        }

        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $pageId = $this->route('page')?->id;

        // Slug uniqueness is scoped by (parent_id, slug) so siblings
        // cannot collide; cycle/depth/self checks live in withValidator.
        $slugRule = UniqueContentSlug::for('plg_dixlase_pages')
            ->where('parent_id', $this->input('parent_id'));
        if ($pageId !== null) {
            $slugRule = $slugRule->ignore($pageId);
        }

        return [
            // Slug is required (existing slug is present during updates)
            // Exclude soft-deleted records from unique check
            'slug' => [
                'required',
                'string',
                'max:255',
                'regex:/^[a-z0-9\-]+$/',
                $slugRule,
            ],
            'parent_id' => [
                'nullable',
                'integer',
                Rule::exists('plg_dixlase_pages', 'id')->whereNull('deleted_at'),
            ],
            'title' => ['nullable', 'string', 'max:255'],
            'content' => ['nullable', 'string'],
            'storage_type' => ['required', Rule::in(array_map(fn ($case) => $case->slug(), ContentStorageType::cases()))],
            'status' => ['required', Rule::in(array_map(fn ($case) => $case->slug(), ContentStatus::cases()))],
            'custom_css' => ['nullable', 'string'],
            'custom_js' => ['nullable', 'string'],
            'lang' => ['required', 'string', 'max:10'],
            // Publish date and SEO meta (the SEO rules pass when the SEO
            // plugin is off)
            ...$this->pageSettingsRules(),
        ];
    }

    /**
     * Additional checks after validation
     */
    public function withValidator($validator): void
    {
        // Changing the language to one the page has no translation in
        // leaves the old language with no text of its own, so it needs
        // the editor's confirmation.
        $page = $this->route('page');
        if ($page instanceof DixlasePagesPage) {
            $this->checkSourceLanguageChange($validator, $page, (string) $page->lang, DixlasePagesPage::TRANSLATED_FIELDS);
        }

        $validator->after(function ($validator) {
            if (empty($this->title)) {
                $validator->errors()->add('title', __('dixlase-pages::admin/pages/validation.title_required'));
            }

            $parentId = $this->input('parent_id');
            $page = $this->route('page');
            if (! ($page instanceof \Plugins\DixlasePages\App\Models\DixlasePagesPage)) {
                return;
            }

            if ($parentId === null || $parentId === '') {
                return;
            }

            $parentId = (int) $parentId;

            // Self-parent: the page cannot be its own parent.
            if ($parentId === (int) $page->id) {
                $validator->errors()->add(
                    'parent_id',
                    __('dixlase-pages::admin/pages/validation.parent_self')
                );

                return;
            }

            // Cycle: parent must not live inside this page's own subtree,
            // otherwise the ancestors() walk would loop forever.
            if (in_array($parentId, $page->subtreeIds(), true)) {
                $validator->errors()->add(
                    'parent_id',
                    __('dixlase-pages::admin/pages/validation.parent_cycle')
                );

                return;
            }

            // Depth limit: moving the subtree under the new parent must
            // keep every descendant within MAX_DEPTH. The deepest
            // descendant's new depth equals parent.depth() + 1 + this
            // page's subtreeMaxDepth().
            $parent = \Plugins\DixlasePages\App\Models\DixlasePagesPage::find($parentId);
            if ($parent !== null) {
                $newDeepest = $parent->depth() + 1 + $page->subtreeMaxDepth();
                if ($newDeepest > \Plugins\DixlasePages\App\Models\DixlasePagesPage::MAX_DEPTH) {
                    $validator->errors()->add(
                        'parent_id',
                        __('dixlase-pages::admin/pages/validation.parent_depth_exceeded')
                    );
                }
            }
        });
    }

    /**
     * A page's own CSS and JavaScript (the editor type cannot change on
     * update). An editor type keeps only what it serves: CSS for HTML and
     * Markdown, JavaScript for HTML alone. Only members who may author
     * scripts set them; from anyone else, and from a form without the
     * field (Simple mode hides the tabs), the stored one is carried over,
     * since the update action writes whatever arrives. A file-stored page
     * carries over its working copy, as the edit screen shows it.
     */
    private function keepCustomAssetsToTheirAuthors(DixlasePagesPage $page): void
    {
        $canAuthorScripts = ScriptAuthoringPolicy::canAuthorScripts(Auth::guard('member')->user());
        $stored = $page->storage_type === ContentStorageType::FILE
            ? app(FileContentPublisher::class)->readFiles($page)
            : [];

        $carries = [
            'custom_css' => ScriptAuthoringPolicy::carriesCustomCss($page->editor_type),
            'custom_js' => ScriptAuthoringPolicy::carriesCustomJs($page->editor_type),
        ];

        $merge = [];
        foreach ($carries as $field => $carried) {
            $merge[$field] = match (true) {
                ! $carried => null,
                $canAuthorScripts && $this->has($field) => $this->input($field),
                default => $stored[$field] ?? $page->getAttribute($field),
            };
        }

        $this->merge($merge);
    }

    /**
     * Processing before validation
     */
    protected function prepareForValidation(): void
    {
        $page = $this->route('page');
        if ($page instanceof DixlasePagesPage) {
            $this->keepCustomAssetsToTheirAuthors($page);

            // Simple mode hides the file option: a database page stays in the
            // database. (An existing file page keeps its choice.)
            if (ScriptAuthoringPolicy::isSimpleMode() && $page->storage_type === ContentStorageType::DATABASE) {
                $this->merge(['storage_type' => ContentStorageType::DATABASE->slug()]);
            }
        }

        // The language field is shown only while the site serves more than
        // one locale; without it the page keeps the language it has.
        if (empty($this->lang)) {
            $page = $this->route('page');
            $this->merge(['lang' => $page instanceof DixlasePagesPage && filled($page->lang) ? $page->lang : app()->getLocale()]);
        }

        // Save format is locked after creation: overwrite with existing page value during edit
        $page = $this->route('page');
        if ($page instanceof \Plugins\DixlasePages\App\Models\DixlasePagesPage && $page->exists) {
            $this->merge(['storage_type' => $page->storage_type->slug()]);
        }

        $this->preparePageSettings();
    }

    /**
     * Custom validation messages
     */
    public function messages(): array
    {
        return [
            'title.required' => __('dixlase-pages::admin/pages/validation.title_required'),
            'title.max' => __('dixlase-pages::admin/pages/validation.title_max'),
            'slug.regex' => __('dixlase-pages::admin/pages/validation.slug_format'),
            'content.required' => __('dixlase-pages::admin/pages/validation.content_required'),
            'status.required' => __('dixlase-pages::admin/pages/validation.status_required'),
            ...$this->pageSettingsMessages(),
        ];
    }
}
