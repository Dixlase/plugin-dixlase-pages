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

namespace Plugins\DixlasePages\Tests\Feature\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Plugins\DixlasePages\App\Http\Requests\Admin\DixlasePagesStorePageRequest;
use Plugins\DixlasePages\App\Http\Requests\Admin\DixlasePagesUpdatePageRequest;
use Tests\TestCase;

/**
 * A published page's published_at is set to now() by the request itself,
 * so it must never be refused as past when the second ticks over before
 * the rules read the clock again (#128). A scheduled page's date, which the
 * member types, is still checked.
 */
class PublishedAtValidationTest extends TestCase
{
    /**
     * @return array<string, array{class-string<FormRequest>}>
     */
    public static function requests(): array
    {
        return [
            'store' => [DixlasePagesStorePageRequest::class],
            'update' => [DixlasePagesUpdatePageRequest::class],
        ];
    }

    /**
     * @param  class-string<FormRequest>  $class
     */
    #[DataProvider('requests')]
    public function test_a_published_page_is_not_refused_when_the_second_ticks_over(string $class): void
    {
        // The value prepareForValidation() set, read again a second later.
        $data = ['status' => 'published', 'published_at' => now()->subSecond()->toDateTimeString()];

        $this->assertFalse($this->validate($class, $data)->fails());
    }

    /**
     * @param  class-string<FormRequest>  $class
     */
    #[DataProvider('requests')]
    public function test_a_scheduled_date_in_the_past_is_still_refused(string $class): void
    {
        $data = ['status' => 'scheduled', 'published_at' => now()->subHour()->toDateTimeString()];

        $validator = $this->validate($class, $data);

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('published_at', $validator->failed());
        $this->assertArrayHasKey('After_or_equal', $validator->failed()['published_at']);
    }

    /**
     * @param  class-string<FormRequest>  $class
     */
    #[DataProvider('requests')]
    public function test_a_scheduled_date_in_the_future_passes(string $class): void
    {
        $data = ['status' => 'scheduled', 'published_at' => now()->addHour()->toDateTimeString()];

        $this->assertFalse($this->validate($class, $data)->fails());
    }

    /**
     * Validate published_at alone, with the rules the request builds for
     * this input.
     *
     * @param  class-string<FormRequest>  $class
     * @param  array<string, string>  $data
     */
    private function validate(string $class, array $data): \Illuminate\Validation\Validator
    {
        $request = $class::create('/', 'POST', $data);

        return Validator::make($data, ['published_at' => $request->rules()['published_at']]);
    }
}
