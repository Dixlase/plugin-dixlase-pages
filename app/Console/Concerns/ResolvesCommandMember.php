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

use App\Enums\MemberRole;
use App\Enums\MemberStatus;
use App\Models\Member;

/**
 * The member a command acts as, named by --as
 *
 * --as takes a member ID, an e-mail address or an account name, as core's
 * member commands do. An account name may be digits only, so a value that
 * is both one member's ID and another member's account name is refused
 * rather than guessed. The member must be active and hold at least the
 * role the admin requires to author pages (config/admin/roles.php gives
 * the page screens to editors).
 *
 * @mixin \Illuminate\Console\Command
 */
trait ResolvesCommandMember
{
    /**
     * The member, or null after an error has been printed
     *
     * @param  callable(string): void  $error  Prints one error line
     */
    protected function resolveMember(callable $error): ?Member
    {
        $identifier = trim((string) $this->option('as'));
        if ($identifier === '') {
            $error(__('dixlase-pages::commands.member.required'));

            return null;
        }

        if (str_contains($identifier, '@')) {
            $member = Member::where('email', $identifier)->first();
        } else {
            $byName = Member::where('account_name', $identifier)->first();
            $byId = ctype_digit($identifier) ? Member::find((int) $identifier) : null;

            if ($byName instanceof Member && $byId instanceof Member && $byName->isNot($byId)) {
                $error(__('dixlase-pages::commands.member.ambiguous', ['identifier' => $identifier]));

                return null;
            }

            $member = $byName ?? $byId;
        }

        if (! $member instanceof Member) {
            $error(__('dixlase-pages::commands.member.not_found', ['identifier' => $identifier]));

            return null;
        }
        if ($member->status !== MemberStatus::Active) {
            $error(__('dixlase-pages::commands.member.inactive', ['identifier' => $identifier]));

            return null;
        }
        if ($member->role->value < MemberRole::EDITOR->value) {
            $error(__('dixlase-pages::commands.member.not_allowed', ['identifier' => $identifier]));

            return null;
        }

        return $member;
    }
}
