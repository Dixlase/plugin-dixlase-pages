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
use App\Facades\SiteSettings;
use App\Rules\UniqueContentSlug;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Plugins\DixlasePages\App\Http\Requests\Admin\Concerns\ChecksFileNameCollision;
use Plugins\DixlasePages\App\Http\Requests\Admin\Concerns\PreparesPageSettings;
use Plugins\DixlasePages\App\Services\ScriptAuthoringPolicy;

class DixlasePagesStorePageRequest extends FormRequest
{
    use ChecksFileNameCollision;
    use PreparesPageSettings;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // Slug is optional (auto-generated from title if empty).
            // Uniqueness is scoped by (parent_id, slug) so siblings cannot
            // collide but the same slug may appear under different parents
            // (and at the top level too — see withValidator for the
            // top-level safety net the DB unique key cannot enforce on
            // MySQL because NULL parent_id values are not equal).
            'slug' => [
                'nullable',
                'string',
                'max:255',
                'regex:/^[a-z0-9\-]*$/',
                UniqueContentSlug::for('plg_dixlase_pages')
                    ->where('parent_id', $this->input('parent_id')),
            ],
            'parent_id' => [
                'nullable',
                'integer',
                Rule::exists('plg_dixlase_pages', 'id')->whereNull('deleted_at'),
            ],
            'title' => ['nullable', 'string', 'max:255'],
            'content' => ['nullable', 'string'],
            'storage_type' => ['required', Rule::in(array_map(fn ($case) => $case->slug(), ContentStorageType::cases()))],
            // BLADE is never accepted: persisting it would make
            // Blade::render() run the stored body on every front-end request.
            // HTML is accepted only from members who may author scripts, and
            // not in Simple mode -- see ScriptAuthoringPolicy.
            'editor_type' => ['required', Rule::in(
                ScriptAuthoringPolicy::creatableEditorSlugs(Auth::guard('member')->user())
            )],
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
        $validator->after(function ($validator) {
            if (empty($this->title)) {
                $validator->errors()->add('title', __('dixlase-pages::admin/pages/validation.title_required'));
            }

            $this->checkFileNameCollision($validator, null);

            // Hierarchy depth limit: a new page becomes parent.depth() + 1
            // deep. Refuse parent assignments that would put the new page
            // beyond DixlasePagesPage::MAX_DEPTH.
            $parentId = $this->input('parent_id');
            if ($parentId !== null && $parentId !== '') {
                $parent = \Plugins\DixlasePages\App\Models\DixlasePagesPage::find($parentId);
                if ($parent !== null && $parent->depth() + 1 > \Plugins\DixlasePages\App\Models\DixlasePagesPage::MAX_DEPTH) {
                    $validator->errors()->add(
                        'parent_id',
                        __('dixlase-pages::admin/pages/validation.parent_depth_exceeded')
                    );
                }
            }
        });
    }

    /**
     * Pre-validation processing
     */
    protected function prepareForValidation(): void
    {
        // If language is not specified (e.g. multilingual disabled, so the
        // language picker is not rendered), default to the site-wide locale
        // setting rather than the admin's current UI locale.
        if (empty($this->lang)) {
            $this->merge(['lang' => SiteSettings::get('locale', app()->getLocale())]);
        }

        // If slug is empty, auto-generate from title
        if (empty($this->slug) && ! empty($this->title)) {
            $this->merge(['slug' => $this->convertToSlug($this->title)]);
        }

        // A page's own CSS and JavaScript: only members who may author
        // scripts set them, and only an editor type that serves them keeps
        // them (CSS for HTML and Markdown, JavaScript for HTML alone), so
        // nothing that would not be served is stored.
        $editorType = ContentEditorType::tryFromSlug((string) $this->input('editor_type'));
        $canAuthorScripts = ScriptAuthoringPolicy::canAuthorScripts(Auth::guard('member')->user());
        $this->merge([
            'custom_css' => $canAuthorScripts && ScriptAuthoringPolicy::carriesCustomCss($editorType) ? $this->input('custom_css') : null,
            'custom_js' => $canAuthorScripts && ScriptAuthoringPolicy::carriesCustomJs($editorType) ? $this->input('custom_js') : null,
        ]);

        // Simple mode stores pages in the database only (the form hides the
        // file option); enforce it rather than trusting the hidden input.
        if (ScriptAuthoringPolicy::isSimpleMode()) {
            $this->merge(['storage_type' => ContentStorageType::DATABASE->slug()]);
        }

        $this->preparePageSettings();
    }

    /**
     * Convert string to slug
     */
    protected function convertToSlug(string $text): string
    {
        // Romaji conversion map
        $romajiMap = [
            'あ' => 'a', 'い' => 'i', 'う' => 'u', 'え' => 'e', 'お' => 'o',
            'か' => 'ka', 'き' => 'ki', 'く' => 'ku', 'け' => 'ke', 'こ' => 'ko',
            'さ' => 'sa', 'し' => 'shi', 'す' => 'su', 'せ' => 'se', 'そ' => 'so',
            'た' => 'ta', 'ち' => 'chi', 'つ' => 'tsu', 'て' => 'te', 'と' => 'to',
            'な' => 'na', 'に' => 'ni', 'ぬ' => 'nu', 'ね' => 'ne', 'の' => 'no',
            'は' => 'ha', 'ひ' => 'hi', 'ふ' => 'fu', 'へ' => 'he', 'ほ' => 'ho',
            'ま' => 'ma', 'み' => 'mi', 'む' => 'mu', 'め' => 'me', 'も' => 'mo',
            'や' => 'ya', 'ゆ' => 'yu', 'よ' => 'yo',
            'ら' => 'ra', 'り' => 'ri', 'る' => 'ru', 'れ' => 're', 'ろ' => 'ro',
            'わ' => 'wa', 'を' => 'wo', 'ん' => 'n',
            'が' => 'ga', 'ぎ' => 'gi', 'ぐ' => 'gu', 'げ' => 'ge', 'ご' => 'go',
            'ざ' => 'za', 'じ' => 'ji', 'ず' => 'zu', 'ぜ' => 'ze', 'ぞ' => 'zo',
            'だ' => 'da', 'ぢ' => 'di', 'づ' => 'du', 'で' => 'de', 'ど' => 'do',
            'ば' => 'ba', 'び' => 'bi', 'ぶ' => 'bu', 'べ' => 'be', 'ぼ' => 'bo',
            'ぱ' => 'pa', 'ぴ' => 'pi', 'ぷ' => 'pu', 'ぺ' => 'pe', 'ぽ' => 'po',
            'っ' => '',
            'ア' => 'a', 'イ' => 'i', 'ウ' => 'u', 'エ' => 'e', 'オ' => 'o',
            'カ' => 'ka', 'キ' => 'ki', 'ク' => 'ku', 'ケ' => 'ke', 'コ' => 'ko',
            'サ' => 'sa', 'シ' => 'shi', 'ス' => 'su', 'セ' => 'se', 'ソ' => 'so',
            'タ' => 'ta', 'チ' => 'chi', 'ツ' => 'tsu', 'テ' => 'te', 'ト' => 'to',
            'ナ' => 'na', 'ニ' => 'ni', 'ヌ' => 'nu', 'ネ' => 'ne', 'ノ' => 'no',
            'ハ' => 'ha', 'ヒ' => 'hi', 'フ' => 'fu', 'ヘ' => 'he', 'ホ' => 'ho',
            'マ' => 'ma', 'ミ' => 'mi', 'ム' => 'mu', 'メ' => 'me', 'モ' => 'mo',
            'ヤ' => 'ya', 'ユ' => 'yu', 'ヨ' => 'yo',
            'ラ' => 'ra', 'リ' => 'ri', 'ル' => 'ru', 'レ' => 're', 'ロ' => 'ro',
            'ワ' => 'wa', 'ヲ' => 'wo', 'ン' => 'n',
            'ガ' => 'ga', 'ギ' => 'gi', 'グ' => 'gu', 'ゲ' => 'ge', 'ゴ' => 'go',
            'ザ' => 'za', 'ジ' => 'ji', 'ズ' => 'zu', 'ゼ' => 'ze', 'ゾ' => 'zo',
            'ダ' => 'da', 'ヂ' => 'di', 'ヅ' => 'du', 'デ' => 'de', 'ド' => 'do',
            'バ' => 'ba', 'ビ' => 'bi', 'ブ' => 'bu', 'ベ' => 'be', 'ボ' => 'bo',
            'パ' => 'pa', 'ピ' => 'pi', 'プ' => 'pu', 'ペ' => 'pe', 'ポ' => 'po',
            'ッ' => '',
        ];

        $result = mb_strtolower($text);

        // Convert hiragana and katakana to romaji
        foreach ($romajiMap as $kana => $romaji) {
            $result = str_replace($kana, $romaji, $result);
        }

        // Remove non-ASCII characters
        $result = preg_replace('/[^\x00-\x7F]/u', '', $result);

        // Convert spaces and underscores to hyphens
        $result = preg_replace('/[\s_]+/', '-', $result);

        // Remove anything other than alphanumeric characters and hyphens
        $result = preg_replace('/[^a-z0-9-]/', '', $result);

        // Collapse consecutive hyphens to one
        $result = preg_replace('/-+/', '-', $result);

        // Remove leading and trailing hyphens
        $result = trim($result, '-');

        return $result;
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
