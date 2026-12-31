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

namespace Plugins\DixlasePages\App\Console\Concerns;

use Plugins\DixlasePages\App\Models\DixlasePagesPage;

/**
 * The page a command argument names: a slug path such as "company/about",
 * or an ID
 */
trait FindsPage
{
    /**
     * The page, or null after an error has been printed
     *
     * A slug may be digits only, so a value that is both a path and another
     * page's ID is refused rather than guessed.
     *
     * @param  callable(string): void  $error  Prints one error line
     */
    protected function findPage(string $identifier, callable $error): ?DixlasePagesPage
    {
        $byPath = DixlasePagesPage::findByPath($identifier);
        $byId = ctype_digit($identifier) ? DixlasePagesPage::query()->find((int) $identifier) : null;

        if ($byPath !== null && $byId !== null && $byPath->isNot($byId)) {
            $error(__('dixlase-pages::commands.page.ambiguous', ['identifier' => $identifier]));

            return null;
        }

        $page = $byPath ?? $byId;
        if (! $page instanceof DixlasePagesPage) {
            $error(__('dixlase-pages::commands.page.not_found', ['identifier' => $identifier]));

            return null;
        }

        return $page;
    }
}
