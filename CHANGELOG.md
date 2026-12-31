# Changelog

All notable changes to the Dixlase Pages plugin are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this plugin follows Semantic Versioning.

## [0.5.7] — 2027-01-01

Version 0.5.7 is named by the maintainer; it collects every change since 0.5.6 (#186, #187).

### Added

- Pages has commands of its own, shaped like Blog's: `dls:pages:page:import <paths>... --as=<member>` creates
  or updates pages from Markdown or HTML files with front matter, `dls:pages:page:export <page>` writes a page
  as the file the import reads, and `dls:pages:page:list` lists pages in tree order. An import records
  "Import" revisions, which the overwrite check reads (#187)

### Fixed

- The delete, empty trash, restore and delete permanently modals open under the strict (CSP) Alpine build:
  the buttons call core's `$openModal` magic (#186)

## [0.5.6] — 2026-12-31

Version 0.5.6 is named by the maintainer; it collects every change since 0.5.5 (#176, #177, #178, #179).

### Added

- The "File-stored pages" settings section (advanced mode) shows core's `<x-content.scheduler-notice>` while
  the scheduler is not running, as the front page settings and Blog's storage settings already do (#179).

### Fixed

- The Parent page help builds its example URL from the site's route slug instead of a fixed `/page/`, and
  the page list description no longer mentions bulk operations the list does not have (#176).
- Applying a file change now says the changes have been applied, matching the button and core, and the
  README describes how the file save mode actually takes a change in (#177).
- The dashboard lists a static page with a waiting file change by its title, linked to its edit screen,
  instead of by its class name (#178).

## [0.5.5] — 2026-12-21

Version 0.5.5 is named by the maintainer; it collects every change since 0.5.4 (#167).

### Added

- The page list shows which editor each entry is written in, with core's `<x-content-editor.type-icon>`
  beside the title; the editor's name is the tooltip and the screen-reader text. `requires.dixlase` is now
  `>=0.3.5`, the first core release with the component (#167).

## [0.5.4] — 2026-12-18

Version 0.5.4 is named by the maintainer; it collects every change since 0.5.3 (#158, #163).

### Changed

- The plugin is licensed under the GNU General Public License version 3, without "or later". The
  source headers and the license fields in the manifests now say `GPL-3.0-only`; the text of
  `LICENSE` is unchanged (#163).

### Development

- Vite is updated to 8.3.7 for CVE-2026-140097, which concerns a development server exposed to the
  network (#158).

## [0.5.3] — 2026-12-17

Version 0.5.3 is named by the maintainer; it collects every change since 0.5.2 (#156, #157).

### Fixed

- Two pages stored as files under the same slug, below different parents, no longer share and
  overwrite the same files. Saving a page as a file is refused when another page, trashed ones
  included, already keeps its files under that slug, and the message names that page. Storing the
  page in the database is still possible. Restoring a revision follows the same rule (#156, fixes
  #155).
- On a site that already has such a pair, deleting, renaming or moving one page leaves the files the
  other page still uses (#156).

### Development

- The deploy workflow brings the recorded versions in line with the manifests after placing the
  files (#157).

## [0.5.2] — 2026-12-13

Version 0.5.2 is named by the maintainer; it collects every change since 0.5.1 (#146, #148, #150,
#152). It requires core 0.3.2 or later.

### Added

- A saved page can change its storage method in the advanced admin mode. Saving moves the page
  between the database and files; with file storage chosen, the CSS and JavaScript paths are shown
  beside the body file. Simple mode keeps the page where it is (#152, fixes #151).

### Changed

- The page editor uses core's shared editor parts: the public-URL block (with the parent page's
  path), the preview's title and frame listener, the publish-settings section and its date
  handling, the SEO helper with the SEO plugin's editor section when it has one, and the
  source-language field, so an existing page can change its language (#150, fixes #149).

### Fixed

- Publishing a page no longer fails now and then with "Published at must be a date in the future
  or present" when no date was given. Only a scheduled date is checked against the clock (#146,
  fixes #128).
- The publish date is read and saved in the site's display timezone. On a site not on UTC, a
  scheduled page used to go live at the wrong time (#148, fixes #147).

### Upgrade notes

- A scheduled date saved before this release was read as UTC. Open and save such a page again to
  move it to the time the field shows (#148).

## [0.5.1] — 2026-12-11

Version 0.5.1 is named by the maintainer; it collects #143.

### Changed

- The page editor follows the blog's post editor (#143, fixes #142). The title sits at the top of
  the centre column; the first sidebar section is "Slug and parent page", open on the create
  screen only.

### Added

- The page's URL is shown under the preview button for every page, with a copy button (#143). It
  reads "Public URL" for a page on the site and "URL when published" for a new page, a draft or a
  scheduled page, and follows the slug field and the parent page as they change. The open link is
  offered only for a page on the site.

## [0.5.0] — 2026-12-06

### Upgrade notes

- 0.5.0 is a minor release named by the maintainer. Nothing breaks, but on a site where the
  Dixlase Cookie banner is on, YouTube and X embeds in pages now wait for the visitor's consent.
  Install Dixlase Cookie 0.2.0 or later first: the X embed needs its script re-run on consent.

### Added

- YouTube embeds in a page body load only after the visitor allows the `embed_youtube`
  category in the Cookie banner; until then a placeholder with a "Show content" button is shown
  (#134). Without an active cookie-consent banner, embeds render as before.
- X posts pasted into a page body (the official `twitter-tweet` blockquote with `widgets.js`)
  are held back the same way until the visitor allows `embed_x` (#138). Showing them also needs
  the X hosts in the site's CSP custom directives.
- The `dixlase-pages:page` type now declares a `preview_route`
  (`dixlase-pages::admin.pages.translation-preview`) under its
  `multilingual_content` type entry, so the translation editor's
  "Preview" button renders for a page translation. The new POST
  endpoint primes a per-request overlay on the loaded page from the
  submitted `fields[*]`, sets the locale to the submitted one, and
  renders the page view directly — nothing is written to the
  translations table. The response carries `X-Robots-Tag: noindex,
  nofollow` and `Cache-Control: no-store, private`. The page model
  gains a `primePreviewOverlays(locale, fields)` method and a
  per-instance overlay cache that short-circuits
  `resolveMultilingualOverlay()` ahead of the bound
  `TranslationResolver` (#136).

## [0.4.4] — 2026-11-23

### Upgrade notes

- Requires Dixlase core 0.2.18 or later, for the front page body contract.

### Added

- A published page can be shown as a theme's front page body, chosen per page. The page's editor
  type, its GUI-to-HTML conversion and its custom CSS and JS all apply, exactly as on the page's own
  URL. Only published pages are offered, and a page unpublished later makes the front page fall
  back to core's content rather than serving a draft (#131).

### Changed

- A page is prepared by a renderer class rather than inside the route's closure, so the same work
  can answer a caller that is not an HTTP request. No change in behaviour (#130).

### Development

- The deploy runs on a tag rather than on a merge (#129).
- CI tests the newest MySQL and MariaDB LTS releases and the supported floor of each (#126).

## [0.4.3] — 2026-11-09

### Development

- The tests run on every PHP version from 8.3 up: 8.3, 8.4, 8.5, and 8.6 while it is a
  development build (#122, part of Dixlase/dixlase-core#977).
- The tests run on MariaDB as well as SQLite, so a value SQLite accepts but MariaDB refuses is
  caught before release (#123, part of Dixlase/dixlase-core#978).

No change to the plugin itself.

## [0.4.2] — 2026-11-06

### Changed

- The front-end assets are built once, when the plugin is released, and ship with it in
  `resources/assets`. A site no longer builds them itself (#119).

## [0.4.1] — 2026-11-05

### Fixed

- A page's share card (`og:title` and `twitter:title`) carries the page's own title instead of the
  site-wide default, so two pages no longer share one card (#116, fixes #115).

## [0.4.0] — 2026-11-01

### Added

- The page editor's right column is grouped into sections that open and close, with the core part
  the blog's editor uses (#114, fixes #113). Title and slug start open; SEO, page information,
  revisions and publish settings start closed and show a summary next to their title.
- On a page, the admin bar offers *Edit this page* to a signed-in member who may edit pages (#110,
  fixes #109). Visitors, members below the edit role and sites without the admin routes get no link.

### Changed

- **This release needs core 0.2.0.** The "publish on file save" mode takes effect only in a local
  environment (`APP_ENV=local`) (#103, fixes #102), and the plugin now asks core where it applies
  instead of checking for itself (#105, fixes #104). Anywhere else a page waits for **Publish**,
  whatever is selected, and the settings screen says which behaviour applies. `requires.dixlase` is
  `>=0.2.0`.
- The Translate button and the language field on the edit screen are reached through core's seams —
  `<x-admin.translate-button>` and `LocaleHelper::localeUrlRoutingEnabled()` — instead of another
  extension's names (#112, fixes #83). On a site whose translation extension does not implement
  those seams yet, the button and the field are not shown; update that extension first.
- Both READMEs open with the social preview image (#100, fixes #99).

### Development

- The tests can be run by hand against another core ref (#107, fixes #106).
- The file-content tests check what this plugin owes rather than core's take-in policy, which
  differs between core releases (#111, fixes #108).

## [0.3.0] — 2026-10-30

### Added

- A Markdown page carries its own CSS, as an HTML page does, so the classes it gives elements
  (`{.class}`) have something to style them (#92, fixes #91). The page links and serves
  `custom-style.css`; JavaScript stays HTML-only. Only members who may author scripts (ADMIN and
  above) set the CSS, and an editor who saves the page keeps the CSS an admin wrote. The editor
  shows the CSS tab for Markdown with core 0.1.20 or later; on an earlier core the tab stays
  HTML-only and nothing else changes.

### Fixed

- The live preview and the preview of an unsaved page keep working when an empty field arrives as
  `null` rather than `''` (#96, fixes #94). They returned an error before.

### Changed

- `requires.dixlase` states the oldest core this works on as a floor (`>=0.1.19`) rather than a
  caret, so a core 0.2 release does not refuse to install or update it (#101;
  Dixlase/dixlase-core#790).
- The plugin thumbnail is replaced with a version with an adjusted layout and colours (#98, fixes
  #97).

### Development

- Pull requests against `next`, the development branch, run the checks (#90, fixes #89).
- The release build compares the files with the signature manifest at the tag and stops before
  building the ZIP on a mismatch (#93; part of Dixlase/dixlase-core#520).
- The deploy workflow recognises a checkout of this repository by its identity rather than by the
  text of its URL, and a site it refuses no longer holds the update back from the others (#95; fixes
  Dixlase/dixlase-core#518 and #519).

## [0.2.5] — 2026-10-24

### Changed

- A page stored as a file is published through core's shared layer for file-stored content
  (#88, fixes #57). By default the site shows the copy last saved or published from the admin: a change made
  to the page's files outside the admin is recorded once in the audit log as a warning, and the
  edit screen shows what changed with a Publish button. Publishing is audited and recorded as a
  revision. The new "File-stored pages" setting can instead take each file change in at once,
  recorded in the audit log and as a revision. **Behaviour change:** on a site that edits page
  files outside the admin, those edits stop reaching the site after the update until they are
  published from the edit screen.
- The daily integrity scan also checks the pages' files, and the dashboard counts the changes
  waiting to be published.
- Requires Dixlase 0.1.19.
- Comments describe the translation integration through core (the `TranslationResolver` contract
  and the `localized-url.providers` tag) instead of naming the extension that provides it (#86,
  fixes #85). No behaviour changed.

### Development

- Bump `vite` from 8.3.1 to 8.3.3, a build-time dependency that is not shipped to sites (#87).

### Upgrade notes

This release adds a database migration (the hash columns on the pages table). Plugin migrations
are not run by `php artisan migrate`. Updating with `dls:plugin:update` runs it; a site that
receives the files another way runs `php artisan dls:plugin:migrate DixlasePages --force` once.

## [0.2.4] — 2026-10-18

### Fixed

- A member signed in to the admin can open a draft or a page scheduled for later on the front,
  with the preview banner and the page's custom CSS / JS (#73, fixes #66). Visitors still get
  404, and an unpublished page is sent with `Cache-Control: private, no-store`.
- Saving the plugin's settings leaves an entry in the audit log, with the changed keys and their
  old and new values (#72, fixes #69). A save that changes nothing writes no entry.
- `plugin.json` declares the contracts the plugin implements (`LinkableProviderInterface`,
  `LocalizedUrlProvider`, `Revisionable`) and its role configuration (#76, fixes #70; #79,
  fixes #78).

### Changed

- The settings screen and the page editor register their Alpine data instead of passing object
  literals in `x-data`, in preparation for Alpine's CSP build (#74, fixes #71; #77, fixes #75).
- The README, comments, tests, language files and this changelog no longer name plugins that are not distributed publicly. Each integration is
  described by the core mechanism it goes through (#68, fixes #67; #84, fixes #82). No behaviour changed.

### Development

- The settings audit test compares the recorded changes regardless of key order, so it also
  passes on MySQL 8 (#81, fixes #80).

## [0.2.3] — 2026-10-17

### Changed

- The page editor is built on core's shared content editor (#62): the editor type cards, the
  Markdown / HTML field with "Insert image", the CSS / JS tabs and the live preview come from core,
  and the plugin keeps the page's own state (slug, parent, status, storage). Every preview render
  goes through the page renderer. Requires Dixlase 0.1.13.

## [0.2.2] — 2026-10-16

### Security

- Creating, updating, moving to the trash, restoring from the trash and permanently
  deleting a page now each write an audit log entry with the actor and the page
  (fixes #59). Emptying the trash writes one entry per page. Who may do each of these
  is unchanged.

### Fixed

- Restoring a revision of a page stored as a file now rewrites its files. Before, only
  the database copy changed, so the public page and the edit screen kept showing the
  file as it was (fixes #58).

### Development

- A self-audit test replays the admin plugin audit's own checks: it fails when a
  permission declared in `plugin.json` does not match the code, or when a view breaks
  the CSP strict mode (#64, fixes #63).

## [0.2.1] — 2026-10-13

### Fixed

- Opening `/admin/pages/{page}` directly no longer fails with a server error; it
  redirects to the page's edit screen (#53, fixes #52).
- Re-signed. Changes merged after 0.2.0 had not been signed, so sites reported the
  plugin as `signature_invalid`.

### Development

- A smoke test opens every admin GET route of the plugin as the admin and the editor
  role and checks that none returns a server error (#54, fixes #51).

## [0.2.0] — 2026-10-12

## [0.1.3] — 2026-10-11

### Fixed

- hreflang alternate URLs are now built from the page's own route, so a page whose
  slug differs between locales gets the correct URL for each locale (#48).
- Re-signed. The signature no longer matched the tree, so sites reported the plugin
  as `signature_invalid` and deducted from its health score. Changes had reached
  `main` through pull-request merges, which do not run the local signing hook.

### Changed

- Built front-end assets are no longer tracked in git; the release build produces
  them (#38).
- CI and dependency maintenance: `source-map-js` 1.2.1 → 1.2.2 (#41), the dead
  `COMPOSER_AUTH` block removed (#43), the checkout token no longer passed as a
  secret (#44), the release check now reads `manifest.json` instead of a fixed
  `app.js` (#40), and the deploy also covers the documentation site (#46).

## [0.1.2] — 2026-10-01

### Security

- Raw HTML inside a Markdown page is now shown as text instead of being rendered (#36).
  Markdown is open to editors below ADMIN, and writing HTML is reserved for ADMIN and
  above, but `<img onerror>`, `<form>`, `<meta http-equiv>` and similar tags passed through.
  This applies to the published page, the preview and the live preview, which now renders
  Markdown on the server so it matches the published page. Requires Dixlase core 0.1.3;
  on an older core, Markdown renders as before.

### Changed

- A Markdown page that relied on raw HTML now shows that HTML as text. Move such content
  to an HTML page (ADMIN and above). The bundled sample pages are not affected.

## [0.1.1] — 2026-10-01

### Changed

- Build tooling: `vite` 5 → 8.3.1, with `esbuild` and `postcss` 8.5.28 updated
  alongside (#35). This clears the Dependabot advisories for those packages,
  all of which affect only the development server and the asset build — nothing in
  them is shipped to sites. The prebuilt assets in the release ZIP are produced by
  the same build as before; only their hashed file names change.

## [0.1.0] — 2026-10-01
Initial release. Requires Dixlase `^0.1.0` (Plugin API `^0.1`), PHP `>= 8.3`.

### Added

- Static page management with an admin UI — create, edit, and publish pages.
- Front-end routes to render published pages.
- Page revision history with a recorded author (a revision per save), using the
  core `RevisionService` / `RevisionDiffPresenter`.
- SEO meta integration (`seo-meta` capability): per-page meta description and OGP
  image when an SEO plugin implementing `SeoMetaProviderInterface` is installed.
- Exposes pages as link targets for the Menus plugin and other consumers
  (`linkable` capability).
- Implements the `RouteSlugProvider` contract for configurable page URL slugs.
