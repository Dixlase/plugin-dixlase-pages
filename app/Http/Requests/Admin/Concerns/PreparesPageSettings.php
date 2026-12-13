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

declare(strict_types=1);

namespace Plugins\DixlasePages\App\Http\Requests\Admin\Concerns;

use App\Enums\ContentStatus;
use App\Enums\MemberRole;
use App\Http\Requests\Concerns\ValidatesPublishWindow;
use App\Http\Requests\Concerns\ValidatesSeoMeta;
use Illuminate\Support\Facades\Auth;
use Plugins\DixlasePages\App\Models\DixlasePagesPageSetting;

/**
 * What the page's create and update requests read the same way: the parent
 * page, the publish settings and the SEO meta
 *
 * Call preparePageSettings() from prepareForValidation(), and spread
 * pageSettingsRules() and pageSettingsMessages() into the request's own.
 *
 * @mixin \Illuminate\Foundation\Http\FormRequest
 */
trait PreparesPageSettings
{
    use ValidatesPublishWindow;
    use ValidatesSeoMeta;

    protected function preparePageSettings(): void
    {
        // The parent_id <select> emits "" for the "Top-level page" option.
        // Null lets the `nullable|integer` chain skip it, and keeps "" away
        // from MySQL, which refuses it for an integer column.
        if ($this->input('parent_id') === '') {
            $this->merge(['parent_id' => null]);
        }

        $this->normaliseSeoMetaInput();

        // A member below publish_min_role saves drafts only; the editor
        // offers them nothing else, and this holds whatever is submitted.
        $publishMinRole = (int) DixlasePagesPageSetting::getValue('publish_min_role', MemberRole::EDITOR->value);
        $member = Auth::guard('member')->user();
        if ($member && $member->role->value < $publishMinRole) {
            $this->merge(['status' => ContentStatus::DRAFT->slug()]);
        }

        // The date arrives as the wall clock of the site's display timezone
        // (datetime-local sends no offset) and is stored in UTC (#147).
        $this->readPublishWindowDates(['published_at']);

        // A page published with no date goes on the site now.
        if ($this->input('status') === ContentStatus::PUBLISHED->slug() && blank($this->input('published_at'))) {
            $this->merge(['published_at' => now()->toDateTimeString()]);
        }
    }

    /**
     * Only a scheduled date is checked against the clock: a date given to
     * a published page may lie in the past, and the one filled in above
     * would be refused whenever the second ticked over before the check
     * (#128).
     *
     * @return array<string, mixed>
     */
    protected function pageSettingsRules(): array
    {
        return [
            ...$this->publishWindowRules(futureWhenScheduled: true),
            ...$this->seoMetaRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function pageSettingsMessages(): array
    {
        return [
            'published_at.date' => __('dixlase-pages::admin/pages/validation.published_at_date'),
            'published_at.required_if' => __('dixlase-pages::admin/pages/validation.published_at_required'),
            'published_at.after_or_equal' => __('dixlase-pages::admin/pages/validation.published_at_future'),
        ];
    }
}
