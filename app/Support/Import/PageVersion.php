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

namespace Plugins\DixlasePages\App\Support\Import;

use Plugins\DixlasePages\App\Models\DixlasePagesPage;

/**
 * A short token for the version of a page a file was exported from
 *
 * The export writes it as `revision`, and the import compares it with the
 * page's current token: any save in between, in the admin or by another
 * import, changes what the page holds and so the token. Read from the
 * stored columns the revision history covers, plus the parent, so it does
 * not depend on whether the site keeps revisions.
 */
final class PageVersion
{
    public static function token(DixlasePagesPage $page): string
    {
        $attributes = $page->getAttributes();
        $fields = [];
        foreach ([...$page->revisionableFields(), 'parent_id'] as $field) {
            $value = $attributes[$field] ?? null;
            $fields[$field] = $value === null ? null : (string) $value;
        }

        return substr(hash('sha256', (string) json_encode($fields, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)), 0, 12);
    }
}
