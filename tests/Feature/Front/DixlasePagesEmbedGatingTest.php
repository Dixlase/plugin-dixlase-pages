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

namespace Plugins\DixlasePages\Tests\Feature\Front;

use App\Contracts\Cookie\ConsentStateProviderInterface;
use App\DTO\Front\FrontPageBodyContext;
use App\Enums\ContentEditorType;
use App\Enums\ContentStorageType;
use App\Http\Middleware\CheckInstallationReady;
use App\Http\Middleware\CheckMaintenanceMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\View;
use Plugins\DixlasePages\App\Models\DixlasePagesPage;
use Plugins\DixlasePages\App\Providers\DixlasePagesServiceProvider;
use Plugins\DixlasePages\App\Services\DixlasePagesFrontPageBodyProvider;
use Tests\TestCase;

/**
 * The published surfaces defer a page body's YouTube embed behind cookie
 * consent; the admin preview, which shares the same partial, does not.
 *
 * The body HTML is finalised inside the `front/_page-body` partial, which the
 * published page route, a theme's front-page body, and the admin preview all
 * render. Only the first two pass the `gateEmbeds` flag, so the gate reaches
 * exactly the surfaces whose request carries the cookie activation script.
 */
class DixlasePagesEmbedGatingTest extends TestCase
{
    use RefreshDatabase;

    /** A core YouTube embed as it appears in a rendered body (deterministic). */
    private const YOUTUBE = '<div class="dls-embed dls-embed-youtube" style="position:relative;width:100%;aspect-ratio:16 / 9"><iframe src="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ" title="A video" loading="lazy" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen style="position:absolute;inset:0;width:100%;height:100%;border:0"></iframe></div>';

    /** A raw, author-pasted official X embed: a tweet blockquote + loader. */
    private const TWEET = '<blockquote class="twitter-tweet"><a href="https://twitter.com/jack/status/20"></a></blockquote>';

    private const X_LOADER = '<script async src="https://platform.twitter.com/widgets.js" charset="utf-8"></script>';

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate', [
            '--path' => base_path('plugins/DixlasePages/database/migrations'),
            '--realpath' => true,
        ]);

        $this->app['translator']->addNamespace(
            'dixlase-pages',
            base_path('plugins/DixlasePages/lang')
        );

        $this->app['view']->addNamespace(
            'dixlase-pages',
            base_path('plugins/DixlasePages/resources/views')
        );

        // The front-page-body provider is reached through the capability tag,
        // set in register(); a bare test app does not boot the plugin.
        (new DixlasePagesServiceProvider($this->app))->register();

        $this->withoutMiddleware([
            CheckInstallationReady::class,
            CheckMaintenanceMode::class,
        ]);

        App::setLocale('en');
    }

    /**
     * Bind a consent provider. $bannerEnabled drives the duck-typed
     * isBannerEnabled() probe the gate uses.
     */
    private function bindProvider(bool $bannerEnabled = true): void
    {
        $this->app->instance(
            ConsentStateProviderInterface::class,
            new class($bannerEnabled) implements ConsentStateProviderInterface {
                public function __construct(private bool $bannerEnabled) {}

                public function has(string $category): bool
                {
                    return false;
                }

                public function snapshot(): array
                {
                    return [];
                }

                public function version(): int
                {
                    return 1;
                }

                public function isBannerEnabled(): bool
                {
                    return $this->bannerEnabled;
                }
            },
        );
    }

    private function publishPageWithEmbed(): DixlasePagesPage
    {
        return DixlasePagesPage::factory()->published()->create([
            'slug' => 'watch',
            'title' => 'Watch',
            'lang' => 'en',
            'storage_type' => ContentStorageType::DATABASE,
            'editor_type' => ContentEditorType::HTML,
            'content' => '<p>intro</p>'.self::YOUTUBE,
        ]);
    }

    private function renderFrontPageBody(DixlasePagesPage $page): string
    {
        return app(DixlasePagesFrontPageBodyProvider::class)
            ->renderFrontPageBody((string) $page->getKey(), new FrontPageBodyContext)
            ->content;
    }

    /** Render the body partial the way the admin preview does: no flag. */
    private function renderPartial(DixlasePagesPage $page, array $overrides = []): string
    {
        return View::make('dixlase-pages::front._page-body', array_merge([
            'page' => $page,
            'editorType' => 'html',
            'content' => '<p>intro</p>'.self::YOUTUBE,
            'showHeading' => false,
        ], $overrides))->render();
    }

    public function test_the_front_page_body_gates_the_embed_when_consent_is_active(): void
    {
        $this->bindProvider(true);

        $body = $this->renderFrontPageBody($this->publishPageWithEmbed());

        $this->assertStringContainsString('data-dxlc-embed="embed_youtube"', $body);
        $this->assertStringContainsString('<template data-dxlc-embed-content>', $body);
        // The real iframe survives, now deferred inside the template.
        $this->assertStringContainsString('www.youtube-nocookie.com/embed/dQw4w9WgXcQ', $body);
    }

    public function test_the_front_page_body_leaves_the_embed_ungated_without_a_provider(): void
    {
        // No consent provider bound: the body renders as before, so the embed
        // is never stranded in an un-activatable template.
        $body = $this->renderFrontPageBody($this->publishPageWithEmbed());

        $this->assertStringContainsString('dls-embed-youtube', $body);
        $this->assertStringNotContainsString('data-dxlc-embed', $body);
    }

    public function test_the_partial_does_not_gate_without_the_flag(): void
    {
        // This is the admin preview's shape: a consent provider is active, but
        // the partial is rendered without the gateEmbeds flag. The embed must
        // load as-is, because the preview frame has no activation script.
        $this->bindProvider(true);

        $body = $this->renderPartial($this->publishPageWithEmbed());

        $this->assertStringContainsString('dls-embed-youtube', $body);
        $this->assertStringNotContainsString('data-dxlc-embed', $body);
    }

    public function test_the_partial_gates_with_the_flag(): void
    {
        $this->bindProvider(true);

        $body = $this->renderPartial($this->publishPageWithEmbed(), ['gateEmbeds' => true]);

        $this->assertStringContainsString('data-dxlc-embed="embed_youtube"', $body);
        $this->assertStringContainsString('<template data-dxlc-embed-content>', $body);
    }

    public function test_the_front_page_body_gates_a_raw_x_embed(): void
    {
        $this->bindProvider(true);

        $page = DixlasePagesPage::factory()->published()->create([
            'slug' => 'tweet',
            'title' => 'Tweet',
            'lang' => 'en',
            'storage_type' => ContentStorageType::DATABASE,
            'editor_type' => ContentEditorType::HTML,
            'content' => '<p>intro</p>'.self::TWEET.self::X_LOADER,
        ]);

        $body = $this->renderFrontPageBody($page);

        $this->assertStringContainsString('data-dxlc-embed="embed_x"', $body);
        $this->assertStringContainsString('<template data-dxlc-embed-content>', $body);
        // The loader is deferred inside the wrapper, not standalone: every
        // widgets.js in the body is a wrapper's own copy.
        $this->assertSame(
            substr_count($body, 'data-dxlc-embed="embed_x"'),
            substr_count($body, 'widgets.js'),
        );
    }
}
