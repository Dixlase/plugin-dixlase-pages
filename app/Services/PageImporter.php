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

namespace Plugins\DixlasePages\App\Services;

use App\Actors\MemberActor;
use App\Enums\ContentEditorType;
use App\Enums\ContentStatus;
use App\Enums\ContentStorageType;
use App\Enums\MemberRole;
use App\Helpers\DateTimeHelper;
use App\Models\Member;
use App\Services\Media\MediaImporter;
use App\Services\RevisionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Plugins\DixlasePages\App\Actions\Page\CreateDixlasePagesPageAction;
use Plugins\DixlasePages\App\Actions\Page\UpdateDixlasePagesPageAction;
use Plugins\DixlasePages\App\Http\Requests\Admin\DixlasePagesStorePageRequest;
use Plugins\DixlasePages\App\Http\Requests\Admin\DixlasePagesUpdatePageRequest;
use Plugins\DixlasePages\App\Models\DixlasePagesPage;
use Plugins\DixlasePages\App\Models\DixlasePagesPageRevision;
use Plugins\DixlasePages\App\Models\DixlasePagesPageSetting;
use Plugins\DixlasePages\App\Support\Import\FrontMatter;
use Plugins\DixlasePages\App\Support\Import\FrontMatterException;
use Plugins\DixlasePages\App\Support\Import\PageImportException;
use Plugins\DixlasePages\App\Support\Import\PageVersion;

/**
 * Create or update a page from a Markdown or HTML file with front matter
 *
 * The command-line counterpart of saving the editor. The file is checked
 * with the editor's own form requests and saved through the same create
 * and update actions, so the publish role, the script-authoring policy,
 * the depth limit, the file-name check for file-stored pages, revisions and
 * the audit log behave as they do in the admin. A field the front matter
 * leaves out keeps its current value.
 *
 * A slug is unique only among the pages under the same parent, so a file
 * names its page by `parent` and `slug` together: the page at that path is
 * updated, and a path with no page creates one. Moving or renaming a page
 * is done in the admin.
 *
 * Local images named in the body (`![alt](path)`, or `<img src="path">` in
 * an HTML body) are imported through core's {@see MediaImporter} and
 * replaced by the media item's path. Nothing is imported until the file has
 * passed validation once, so a broken file adds nothing to the media
 * library.
 */
class PageImporter
{
    /** Front matter keys a page file may use */
    public const KEYS = [
        'title', 'slug', 'parent', 'lang', 'status', 'published_at',
        'editor', 'custom_css', 'custom_js',
        // The version the export took the file from, read by the overwrite
        // check; the page has no column for it.
        'revision',
    ];

    /** The editors a page file may be written for */
    public const EDITORS = ['markdown', 'html'];

    /** The front matter keys that name a file of the page's own CSS / JS */
    public const ASSET_KEYS = ['custom_css', 'custom_js'];

    /** The storage methods --storage accepts */
    public const STORAGE_TYPES = ['file', 'database'];

    /** `![alt](path)` or `![alt](path "title")`; group 2 is the path */
    private const BODY_IMAGE = '/!\[([^\]]*)\]\(\s*<?([^\s)>]+)>?((?:\s+"[^"]*")?)\s*\)/u';

    /** `<img … src="path">` in an HTML body; group 3 is the path */
    private const HTML_IMAGE = '/(<img\b[^>]*?\ssrc\s*=\s*)(["\'])([^"\']+)\2/iu';

    public function __construct(
        private readonly DixlasePagesPageContentService $contentService,
        private readonly RevisionService $revisionService,
        private readonly MediaImporter $media,
    ) {}

    /**
     * @param  ?string  $storage  `file` or `database`, or null for the editor's
     *                            rule (the settings' default for a new page,
     *                            the page's own storage otherwise)
     * @param  bool  $overwrite  Import even when the page changed since the
     *                           file was taken
     * @param  bool  $draft  Save a draft whatever status the file gives, and
     *                       leave a live page alone
     * @return array{action: 'create'|'update', page: ?DixlasePagesPage, path: string, status: string, requested_status: string, storage: string, images: list<array{source: string, media_id: ?int, path: ?string, reused: bool}>}
     *
     * @throws PageImportException
     */
    public function import(string $file, Member $author, bool $dryRun = false, ?string $storage = null, bool $overwrite = false, bool $draft = false): array
    {
        if ($storage !== null && ! in_array($storage, self::STORAGE_TYPES, true)) {
            throw new PageImportException([__('dixlase-pages::commands.import.invalid_storage', ['storage' => $storage, 'types' => implode(', ', self::STORAGE_TYPES)])]);
        }

        $real = $this->realFile($file);

        try {
            $frontMatter = FrontMatter::parse((string) file_get_contents($real));
        } catch (FrontMatterException $e) {
            throw new PageImportException([$e->getMessage()]);
        }

        $fields = $frontMatter->fields;
        $this->checkKeys($fields);

        $parent = $this->parent($fields['parent'] ?? null);
        $page = $this->existingPage($fields['slug'] ?? null, $parent);
        $editor = $this->editor($fields, $page, $author, $real);
        $this->checkAssets($fields, $editor, $author);

        if ($page !== null && $page->status !== ContentStatus::DRAFT && ! self::canPublish($author)) {
            throw new PageImportException([__('dixlase-pages::commands.import.live_page', ['path' => $page->path()])]);
        }
        // Saving a live page as a draft would take it off the site; that is
        // for the admin to do on purpose, not a side effect of --draft.
        if ($draft && $page !== null && $page->status !== ContentStatus::DRAFT) {
            throw new PageImportException([__('dixlase-pages::commands.import.draft_live_page', ['path' => $page->path()])]);
        }
        if (! $overwrite) {
            $this->checkOverwrite($fields, $page);
        }
        $this->checkStorage($storage, $page);

        $baseDir = dirname($real);
        $images = $this->localImages($frontMatter->body, $baseDir, $editor);
        $data = $this->data($fields, $frontMatter->body, $page, $parent, $editor, $storage) + $this->assets($fields, $baseDir);
        if ($draft) {
            $data['status'] = ContentStatus::DRAFT->slug();
        }

        // Once without the images, so a file that cannot be saved imports
        // nothing into the media library.
        $checked = $this->validate($data, $page, $author);

        $plan = [
            'action' => $page === null ? 'create' : 'update',
            'page' => $page,
            'path' => $this->plannedPath($parent, (string) ($checked['slug'] ?? '')),
            'status' => (string) $checked['status'],
            'requested_status' => (string) $data['status'],
            'storage' => (string) $checked['storage_type'],
            'images' => array_map(fn (array $image): array => ['source' => $image['source'], 'media_id' => null, 'path' => null, 'reused' => false], $images),
        ];

        if ($dryRun) {
            return $plan;
        }

        $plan['images'] = $this->importImages($images, $author);
        $data = $this->withImages($data, $plan['images'], $editor);
        $validated = $this->validate($data, $page, $author);

        $actor = new MemberActor($author);
        $saved = $page === null
            ? (new CreateDixlasePagesPageAction($this->contentService, $this->revisionService, DixlasePagesPageRevision::TYPE_IMPORT))
                ->execute($actor, $validated)->model
            : (new UpdateDixlasePagesPageAction($page, $this->contentService, $this->revisionService, DixlasePagesPageRevision::TYPE_IMPORT))
                ->execute($actor, $validated)->model;

        /** @var DixlasePagesPage $saved */
        $saved = $saved->fresh() ?? $saved;
        $plan['page'] = $saved;
        $plan['path'] = $saved->path();
        $plan['status'] = $saved->status->slug();
        $plan['storage'] = $saved->storage_type->slug();

        return $plan;
    }

    /**
     * Whether a member may put a page on the site: the page settings'
     * minimum role to publish, as the editor applies it
     */
    public static function canPublish(Member $member): bool
    {
        $minRole = (int) DixlasePagesPageSetting::getValue('publish_min_role', MemberRole::EDITOR->value);

        return $member->role->value >= $minRole;
    }

    /**
     * @throws PageImportException
     */
    private function realFile(string $file): string
    {
        $real = realpath($file);
        if ($real === false || ! is_file($real) || ! is_readable($real)) {
            throw new PageImportException([__('dixlase-pages::commands.import.file_not_found', ['path' => $file])]);
        }

        return $real;
    }

    /**
     * @param  array<string, mixed>  $fields
     *
     * @throws PageImportException
     */
    private function checkKeys(array $fields): void
    {
        $errors = [];

        foreach (array_keys($fields) as $key) {
            if (! in_array($key, self::KEYS, true)) {
                $errors[] = __('dixlase-pages::commands.import.unknown_key', ['key' => $key, 'keys' => implode(', ', self::KEYS)]);
            }
        }

        foreach (self::KEYS as $key) {
            if (isset($fields[$key]) && ! is_string($fields[$key])) {
                $errors[] = __('dixlase-pages::commands.import.not_text', ['key' => $key]);
            }
        }

        if ($errors !== []) {
            throw new PageImportException($errors);
        }
    }

    /**
     * The parent page the file names, or null for a top-level page
     *
     * `parent` is a slug path such as "company/about", or a page ID. A slug
     * may be digits only, so a value that is both a path and another page's
     * ID is refused rather than guessed.
     *
     * @throws PageImportException
     */
    private function parent(mixed $parent): ?DixlasePagesPage
    {
        if ($parent === null || $parent === '') {
            return null;
        }

        $value = trim((string) $parent);
        $byPath = DixlasePagesPage::findByPath($value);
        $byId = ctype_digit($value) ? DixlasePagesPage::query()->find((int) $value) : null;

        if ($byPath !== null && $byId !== null && $byPath->isNot($byId)) {
            throw new PageImportException([__('dixlase-pages::commands.import.parent_ambiguous', ['parent' => $value])]);
        }

        $found = $byPath ?? $byId;
        if (! $found instanceof DixlasePagesPage) {
            throw new PageImportException([__('dixlase-pages::commands.import.parent_not_found', ['parent' => $value])]);
        }

        return $found;
    }

    private function existingPage(mixed $slug, ?DixlasePagesPage $parent): ?DixlasePagesPage
    {
        if (! is_string($slug) || $slug === '') {
            return null;
        }

        $query = DixlasePagesPage::query()->where('slug', $slug);
        if ($parent === null) {
            $query->whereNull('parent_id');
        } else {
            $query->where('parent_id', $parent->id);
        }

        return $query->orderBy('id')->first();
    }

    private function plannedPath(?DixlasePagesPage $parent, string $slug): string
    {
        return ltrim(($parent?->path() ?? '').'/'.$slug, '/');
    }

    /**
     * Refuse a file that would undo a change made to the page since
     *
     * A file from the export carries `revision`, the page's version when it
     * was taken; any change since moves the page to another version. A file
     * without it was written by hand, and is refused when the page's latest
     * revision was not recorded by an import, i.e. someone saved it in the
     * admin since. On a site that keeps no revisions that cannot be told,
     * and the file is imported.
     *
     * @param  array<string, mixed>  $fields
     *
     * @throws PageImportException
     */
    private function checkOverwrite(array $fields, ?DixlasePagesPage $page): void
    {
        if ($page === null) {
            return;
        }

        if (array_key_exists('revision', $fields)) {
            $current = PageVersion::token($page);
            if ((string) $fields['revision'] !== $current) {
                throw new PageImportException([__('dixlase-pages::commands.import.stale_revision', [
                    'path' => $page->path(),
                    'revision' => (string) $fields['revision'],
                    'current' => $current,
                ])]);
            }

            return;
        }

        $latest = DixlasePagesPageRevision::query()
            ->where('page_id', $page->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();
        if ($latest !== null && $latest->type !== DixlasePagesPageRevision::TYPE_IMPORT) {
            throw new PageImportException([__('dixlase-pages::commands.import.changed_in_admin', ['path' => $page->path()])]);
        }
    }

    /**
     * The editor offers no storage choice in the simple admin mode, and its
     * form requests quietly keep the database there. A storage named on
     * the command line is an explicit request, so refuse it rather than
     * ignore it when it would not be honoured.
     *
     * @throws PageImportException
     */
    private function checkStorage(?string $storage, ?DixlasePagesPage $page): void
    {
        if ($storage === null || ! ScriptAuthoringPolicy::isSimpleMode()) {
            return;
        }

        $kept = $page?->storage_type->slug() ?? ContentStorageType::DATABASE->slug();
        if ($storage !== $kept) {
            throw new PageImportException([__('dixlase-pages::commands.import.storage_simple_mode', ['storage' => $storage])]);
        }
    }

    /**
     * The editor the page is written for
     *
     * A new page takes the file's `editor`; without one, a `.html` file is
     * an HTML page and anything else Markdown. Whether the author may
     * choose HTML is the policy's to say, as in the admin. A saved page
     * keeps its editor, so a file naming another one is refused, and an
     * HTML page is changed only by a member who may author scripts. GUI
     * and Blade pages have no text body to write by hand.
     *
     * @param  array<string, mixed>  $fields
     *
     * @throws PageImportException
     */
    private function editor(array $fields, ?DixlasePagesPage $page, Member $author, string $file): ContentEditorType
    {
        $named = $fields['editor'] ?? null;
        if ($named !== null && ! in_array($named, self::EDITORS, true)) {
            throw new PageImportException([__('dixlase-pages::commands.import.invalid_editor', ['editor' => (string) $named, 'editors' => implode(', ', self::EDITORS)])]);
        }

        if ($page === null) {
            $slug = (string) ($named ?? (strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'html' ? 'html' : 'markdown'));
            if (! in_array($slug, ScriptAuthoringPolicy::creatableEditorSlugs($author), true)) {
                throw new PageImportException([__('dixlase-pages::commands.import.html_not_allowed_new')]);
            }

            return ContentEditorType::tryFromSlug($slug) ?? ContentEditorType::MARKDOWN;
        }

        $current = $page->editor_type->slug();
        if (! in_array($current, self::EDITORS, true)) {
            throw new PageImportException([__('dixlase-pages::commands.import.editor_not_importable', ['path' => $page->path(), 'editor' => $current])]);
        }
        if ($named !== null && $named !== $current) {
            throw new PageImportException([__('dixlase-pages::commands.import.editor_fixed', ['path' => $page->path(), 'editor' => $current, 'named' => $named])]);
        }
        if (! ScriptAuthoringPolicy::canEditEditorType($author, $page->editor_type)) {
            throw new PageImportException([__('dixlase-pages::commands.import.html_not_allowed', ['path' => $page->path()])]);
        }

        return $page->editor_type;
    }

    /**
     * Refuse CSS or JavaScript the editor would not take
     *
     * The editor's form requests drop what an author may not write. A file
     * that names it asks for it explicitly, so it is refused rather than
     * quietly ignored.
     *
     * @param  array<string, mixed>  $fields
     *
     * @throws PageImportException
     */
    private function checkAssets(array $fields, ContentEditorType $editor, Member $author): void
    {
        $named = array_values(array_filter(self::ASSET_KEYS, fn (string $key): bool => array_key_exists($key, $fields)));
        if ($named === []) {
            return;
        }

        $errors = [];
        if (array_key_exists('custom_js', $fields) && ! ScriptAuthoringPolicy::carriesCustomJs($editor)) {
            $errors[] = __('dixlase-pages::commands.import.custom_js_html_only');
        }
        if (array_key_exists('custom_css', $fields) && ! ScriptAuthoringPolicy::carriesCustomCss($editor)) {
            $errors[] = __('dixlase-pages::commands.import.custom_css_not_carried', ['editor' => $editor->slug()]);
        }
        if (! ScriptAuthoringPolicy::canAuthorScripts($author)) {
            $errors[] = __('dixlase-pages::commands.import.custom_assets_not_allowed', ['keys' => implode(', ', $named)]);
        }

        if ($errors !== []) {
            throw new PageImportException($errors);
        }
    }

    /**
     * The CSS / JavaScript files the front matter names, read as form input
     *
     * A value is a path relative to the page file; an empty value clears
     * the page's CSS / JS. A key left out is left out of the input, so the
     * form request keeps the current value.
     *
     * @param  array<string, mixed>  $fields
     * @return array<string, ?string>
     *
     * @throws PageImportException
     */
    private function assets(array $fields, string $baseDir): array
    {
        $data = [];
        $errors = [];

        foreach (self::ASSET_KEYS as $key) {
            if (! array_key_exists($key, $fields)) {
                continue;
            }

            $path = $fields[$key];
            if ($path === null || $path === '') {
                $data[$key] = null;

                continue;
            }

            $path = (string) $path;
            if (! self::isLocal($path)) {
                $errors[] = __('dixlase-pages::commands.import.asset_must_be_local', ['key' => $key]);

                continue;
            }

            $file = realpath($baseDir.DIRECTORY_SEPARATOR.rawurldecode($path));
            if ($file === false || ! is_file($file) || ! is_readable($file)) {
                $errors[] = __('dixlase-pages::commands.import.asset_not_found', ['key' => $key, 'path' => $path]);

                continue;
            }

            $data[$key] = (string) file_get_contents($file);
        }

        if ($errors !== []) {
            throw new PageImportException($errors);
        }

        return $data;
    }

    /**
     * Whether a path points at a local file: relative, not a URL, a site
     * path or a fragment
     */
    public static function isLocal(string $path): bool
    {
        return $path !== ''
            && preg_match('/^[A-Za-z][A-Za-z0-9+.-]*:/', $path) !== 1
            && ! str_starts_with($path, '/')
            && ! str_starts_with($path, '#');
    }

    /**
     * The local image files the body points at
     *
     * @return list<array{source: string, file: string}>
     *
     * @throws PageImportException
     */
    private function localImages(string $body, string $baseDir, ContentEditorType $editor): array
    {
        $paths = [];
        if ($editor === ContentEditorType::HTML) {
            preg_match_all(self::HTML_IMAGE, $body, $matches);
            foreach ($matches[3] as $path) {
                $paths[] = html_entity_decode($path, ENT_QUOTES | ENT_HTML5);
            }
        } else {
            preg_match_all(self::BODY_IMAGE, $body, $matches);
            $paths = $matches[2];
        }

        $images = [];
        $errors = [];
        foreach ($paths as $path) {
            if (! self::isLocal($path)) {
                continue;
            }

            $file = realpath($baseDir.DIRECTORY_SEPARATOR.rawurldecode($path));
            if ($file === false || ! is_file($file)) {
                $errors[] = __('dixlase-pages::commands.import.image_not_found', ['path' => $path]);

                continue;
            }

            $images[] = ['source' => $path, 'file' => $file];
        }

        if ($errors !== []) {
            throw new PageImportException($errors);
        }

        return $images;
    }

    /**
     * The editor's form input, before the images are known
     *
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function data(array $fields, string $body, ?DixlasePagesPage $page, ?DixlasePagesPage $parent, ContentEditorType $editor, ?string $storage): array
    {
        $data = [
            'title' => $fields['title'] ?? $page?->getAttributes()['title'] ?? null,
            'slug' => $fields['slug'] ?? null,
            'parent_id' => $parent?->id,
            'content' => $body,
            'editor_type' => $editor->slug(),
            'status' => $fields['status'] ?? $page?->status->slug() ?? ContentStatus::DRAFT->slug(),
            'storage_type' => $storage
                ?? $page?->storage_type->slug()
                ?? (ContentStorageType::tryFromSlug((string) DixlasePagesPageSetting::getValue('default_storage_type', 'database')) ?? ContentStorageType::DATABASE)->slug(),
        ];

        if (array_key_exists('lang', $fields)) {
            $data['lang'] = $fields['lang'];
            if ($page !== null) {
                // Naming the language in the file is the confirmation the
                // editor asks for when it changes.
                $data['confirm_lang_change'] = true;
            }
        }

        if (array_key_exists('published_at', $fields)) {
            $data['published_at'] = $fields['published_at'];
        } elseif ($page?->published_at !== null) {
            // The editor sends the wall clock of the display timezone.
            $data['published_at'] = DateTimeHelper::display($page->published_at, 'Y-m-d H:i:s');
        }

        return $data;
    }

    /**
     * @param  list<array{source: string, file: string}>  $images
     * @return list<array{source: string, media_id: ?int, path: ?string, reused: bool}>
     *
     * @throws PageImportException
     */
    private function importImages(array $images, Member $author): array
    {
        $done = [];
        $results = [];
        $errors = [];

        foreach ($images as $image) {
            $result = $done[$image['file']] ??= $this->media->import($image['file'], $author);

            if ($result->media === null) {
                $errors[] = __('dixlase-pages::commands.import.image_failed', ['path' => $image['source'], 'error' => (string) $result->error]);

                continue;
            }

            $results[] = [
                'source' => $image['source'],
                'media_id' => (int) $result->media->id,
                'path' => MediaImporter::pathOf($result->media),
                'reused' => $result->reused,
            ];
        }

        if ($errors !== []) {
            throw new PageImportException($errors);
        }

        return $results;
    }

    /**
     * Put the imported media's paths into the body
     *
     * @param  array<string, mixed>  $data
     * @param  list<array{source: string, media_id: ?int, path: ?string, reused: bool}>  $images
     * @return array<string, mixed>
     */
    private function withImages(array $data, array $images, ContentEditorType $editor): array
    {
        $paths = [];
        foreach ($images as $image) {
            $paths[$image['source']] = $image['path'];
        }
        if ($paths === []) {
            return $data;
        }

        $data['content'] = $editor === ContentEditorType::HTML
            ? preg_replace_callback(
                self::HTML_IMAGE,
                function (array $m) use ($paths): string {
                    $path = html_entity_decode($m[3], ENT_QUOTES | ENT_HTML5);

                    return isset($paths[$path])
                        ? $m[1].$m[2].htmlspecialchars((string) $paths[$path], ENT_QUOTES | ENT_HTML5).$m[2]
                        : $m[0];
                },
                (string) $data['content'],
            ) ?? $data['content']
            : preg_replace_callback(
                self::BODY_IMAGE,
                fn (array $m): string => isset($paths[$m[2]])
                    ? '!['.$m[1].']('.$paths[$m[2]].$m[3].')'
                    : $m[0],
                (string) $data['content'],
            ) ?? $data['content'];

        return $data;
    }

    /**
     * Run the editor's form request on the input, as the author
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws PageImportException
     */
    private function validate(array $data, ?DixlasePagesPage $page, Member $author): array
    {
        /** @var class-string<FormRequest> $class */
        $class = $page === null ? DixlasePagesStorePageRequest::class : DixlasePagesUpdatePageRequest::class;

        $request = $class::create('/', $page === null ? 'POST' : 'PATCH', $data);
        $request->setContainer(app())->setRedirector(app('redirect'));
        $request->setUserResolver(fn () => $author);

        if ($page !== null) {
            $route = new Route('PATCH', 'pages/{page}', []);
            $route->bind($request);
            $route->setParameter('page', $page);
            $request->setRouteResolver(fn () => $route);
        }

        $guard = Auth::guard('member');
        $previous = $guard->user();
        $guard->setUser($author);

        try {
            $request->validateResolved();

            return $request->validated();
        } catch (ValidationException $e) {
            $errors = [];
            foreach ($e->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $errors[] = $field.': '.$message;
                }
            }

            throw new PageImportException($errors);
        } catch (AuthorizationException) {
            throw new PageImportException([__('dixlase-pages::commands.import.html_not_allowed', ['path' => $page?->path() ?? ''])]);
        } finally {
            if ($previous !== null) {
                $guard->setUser($previous);
            } else {
                $guard->forgetUser();
            }
        }
    }
}
