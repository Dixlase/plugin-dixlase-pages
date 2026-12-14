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

use App\Enums\ContentStorageType;
use Illuminate\Validation\Validator;
use Plugins\DixlasePages\App\Models\DixlasePagesPage;

/**
 * Refuse a file-stored page whose files another page already keeps.
 *
 * A file-stored page's files are named after its slug alone, while a slug
 * is unique only among siblings, so without this check two pages under
 * different parents would read and write the same files (#155).
 */
trait ChecksFileNameCollision
{
    protected function checkFileNameCollision(Validator $validator, ?int $exceptId): void
    {
        if ($this->input('storage_type') !== ContentStorageType::FILE->slug()) {
            return;
        }

        $slug = $this->input('slug');
        if (! is_string($slug) || $slug === '' || $validator->errors()->has('slug')) {
            return;
        }

        $owner = DixlasePagesPage::fileNameOwner($slug, $exceptId);
        if ($owner === null) {
            return;
        }

        $validator->errors()->add('slug', __('dixlase-pages::admin/pages/validation.file_name_taken', [
            'title' => (string) ($owner->getAttributes()['title'] ?? $owner->slug),
            'lang' => (string) $owner->lang,
        ]));
    }
}
