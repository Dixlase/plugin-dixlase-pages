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

use App\Enums\MemberRole;
use App\Models\Member;
use App\Models\SiteSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Plugins\DixlasePages\App\Models\DixlasePagesPage;
use Tests\TestCase;

/**
 * The publish date field holds the wall clock of the site's display
 * timezone; the database holds UTC (#147). A scheduled time must be stored
 * converted and shown back unchanged, on create and on update, and the
 * "not in the past" check must compare the converted value.
 */
class PublishedAtTimezoneTest extends TestCase
{
    use RefreshDatabase;

    private Member $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $_ENV['INSTALLED'] = 'true';
        $_SERVER['INSTALLED'] = 'true';

        // Pin a 32-byte AES-256-CBC key so the session encrypter does not
        // depend on the APP_KEY of the environment the suite runs in.
        $rawKey = random_bytes(32);
        config([
            'app.key' => 'base64:'.base64_encode($rawKey),
            'app.cipher' => 'AES-256-CBC',
        ]);
        $this->app->instance('encrypter', new \Illuminate\Encryption\Encrypter($rawKey, 'AES-256-CBC'));

        Artisan::call('migrate', [
            '--path' => 'plugins/DixlasePages/database/migrations',
            '--realpath' => false,
        ]);

        $this->app->register(\Plugins\DixlasePages\App\Providers\DixlasePagesServiceProvider::class);

        $adminUrl = (string) config('admin.admin_url', 'admin');
        $router = app('router');
        $router->group([
            'prefix' => $adminUrl,
            'middleware' => ['web', 'auth:member'],
        ], function () {
            include base_path('plugins/DixlasePages/routes/admin.php');
        });
        $router->getRoutes()->refreshNameLookups();
        $router->getRoutes()->refreshActionLookups();

        // The admin views use core's view namespaces, which are registered
        // by providers this test does not boot (as in FileContentPublishTest).
        $this->app['view']->addNamespace('components', base_path('resources/views/components'));
        $this->app['view']->addNamespace('admin', base_path('resources/views/admin'));
        $this->app['view']->addNamespace('layouts', base_path('resources/views/layouts'));
        $this->app['view']->addNamespace('themes', __DIR__.'/../../stubs/theme');

        // A site nine hours ahead of UTC, where the bug moved a page by nine hours.
        config(['app.display_timezone' => 'Asia/Tokyo']);
        SiteSetting::setValue('display_timezone', 'Asia/Tokyo');

        $this->admin = Member::factory()->create(['role' => MemberRole::ADMIN]);
    }

    public function test_a_scheduled_time_is_stored_in_utc_and_shown_back_on_create(): void
    {
        $this->actingAs($this->admin, 'member')
            ->post(route('dixlase-pages::admin.pages.store'), $this->form('about', '2030-01-10T10:00'))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $page = DixlasePagesPage::where('slug', 'about')->firstOrFail();
        $this->assertSame('2030-01-10 01:00:00', $page->published_at->utc()->format('Y-m-d H:i:s'));

        $this->assertEditScreenShows($page, '2030-01-10T10:00', '2030-01-10T01:00');
    }

    public function test_a_scheduled_time_is_stored_in_utc_and_shown_back_on_update(): void
    {
        $this->actingAs($this->admin, 'member')
            ->post(route('dixlase-pages::admin.pages.store'), $this->form('about', null, 'draft'))
            ->assertSessionHasNoErrors();
        $page = DixlasePagesPage::where('slug', 'about')->firstOrFail();

        $this->actingAs($this->admin, 'member')
            ->patch(route('dixlase-pages::admin.pages.update', $page), $this->form('about', '2030-02-01T09:30'))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $page->refresh();
        $this->assertSame('2030-02-01 00:30:00', $page->published_at->utc()->format('Y-m-d H:i:s'));

        $this->assertEditScreenShows($page, '2030-02-01T09:30', '2030-02-01T00:30');
    }

    public function test_the_past_check_compares_the_converted_time(): void
    {
        // Three hours ago on the site's clock. Read as UTC it would be six
        // hours ahead, and pass.
        $wallClock = now()->setTimezone('Asia/Tokyo')->subHours(3)->format('Y-m-d\TH:i');

        $this->actingAs($this->admin, 'member')
            ->post(route('dixlase-pages::admin.pages.store'), $this->form('about', $wallClock))
            ->assertSessionHasErrors('published_at');

        $this->assertFalse(DixlasePagesPage::where('slug', 'about')->exists());
    }

    public function test_an_unreadable_time_reaches_the_date_rule(): void
    {
        $this->actingAs($this->admin, 'member')
            ->post(route('dixlase-pages::admin.pages.store'), $this->form('about', 'not-a-date'))
            ->assertSessionHasErrors('published_at');

        $this->assertFalse(DixlasePagesPage::where('slug', 'about')->exists());
    }

    /**
     * @return array<string, string|null>
     */
    private function form(string $slug, ?string $publishedAt, string $status = 'scheduled'): array
    {
        return [
            'title' => ucfirst($slug),
            'slug' => $slug,
            'content' => 'Body',
            'storage_type' => 'database',
            'editor_type' => 'markdown',
            'status' => $status,
            'published_at' => $publishedAt,
            'lang' => 'en',
        ];
    }

    private function assertEditScreenShows(DixlasePagesPage $page, string $wallClock, string $utc): void
    {
        $html = $this->actingAs($this->admin, 'member')
            ->get(route('dixlase-pages::admin.pages.edit', $page))
            ->assertOk()
            ->getContent();

        // The publish settings' datetime-local field holds the site's clock.
        $this->assertMatchesRegularExpression('/<input(?=[^>]*name="published_at")(?=[^>]*value="'.preg_quote($wallClock, '/').'")[^>]*>/', $html);
        $this->assertStringNotContainsString($utc, $html);
    }
}
