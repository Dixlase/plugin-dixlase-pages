<p align="center">
  <img src=".github/assets/social-preview.png" alt="Dixlase Pages" width="640">
</p>

# Dixlase Pages

For Japanese, see [README.ja.md](./README.ja.md).

Static-page management for Dixlase: a hierarchical page tree under a configurable URL prefix (`/page/parent/child` by default), GUI / Markdown / HTML / Blade editors, database or file storage, per-page custom CSS / JavaScript, a revisions history with restore, draft / published / scheduled statuses, SEO-meta integration with DixlaseSEO, and internal-link interoperability with DixlaseMenu.

## Features

- **Hierarchical pages** — Up to three levels (`/page/parent/child`). Children are promoted to top-level when a parent is deleted.
- **Editors** — GUI / Markdown / HTML, switchable per page.
- **Storage** — Choose database or file storage per page. A change made to a page's files outside the admin is recorded in the audit log and shown on the edit screen, and it reaches the site when it is applied there. A local environment (`APP_ENV=local`) can be set to show the files on the site as soon as they are saved, but the change still waits to be applied.
- **Per-page custom CSS / JS** — Each page ships its own stylesheet and script.
- **Revisions** — Snapshots on every save, restorable anytime.
- **Publish workflow** — Draft / Published / Scheduled.
- **Configurable URL prefix** — Change the default `/page/` prefix from admin settings.
- **Role-based permission** — Per-menu role permissions.
- **Integrations** — SEO meta via DixlaseSEO, internal-link references via DixlaseMenu.

## Installation

Open the admin panel under **Dashboard → Plugins**, find this plugin, then download and enable it. The plugin's tables are created automatically on enable.

## Usage

Once enabled, **Pages** appears in the admin sidebar with list / new / edit / settings screens.

Public URLs are composed from the prefix and the page's path. Example: an `about` page becomes `/page/about`, and its child `team` becomes `/page/about/team`.

## Commands

Pages can be written, read back and listed from the command line. The commands save through the same rules as the admin: the minimum role to publish, the script-authoring policy for HTML pages and custom CSS / JavaScript, the depth limit, the file-name check for file-stored pages, a revision on every save and the audit log.

`--as` names the member a command acts as: a member ID, e-mail address or account name. The member must be active and an editor or higher. A value that is one member's ID and another member's account name is refused; use the e-mail address then.

### Importing pages from files

```bash
php artisan dls:pages:page:import page.md --as=admin@example.com
php artisan dls:pages:page:import pages/ --as=admin --dry-run
```

Creates or updates pages from Markdown (`.md`) or HTML (`.html`) files with front matter, the block between two `---` lines at the top of the file:

```markdown
---
title: "About us"
parent: company
slug: about
lang: en
status: draft
---

The page body.

![Our office](./images/office.jpg)
```

- Keys: `title`, `slug`, `parent` (the parent's slug path, such as `company/about`, or its ID; left out for a top-level page), `lang`, `status` (`draft`, `published` or `scheduled`), `published_at` (in the site's display timezone), `editor` (`markdown` or `html`; without it a `.html` file is an HTML page), `custom_css` and `custom_js` (paths to files next to the page file; `custom_js` is for HTML pages only), and `revision` (written by the export).
- A slug is unique only among the pages under the same parent, so a page is named by its path, parent included: the page at that path is updated, and a path with no page creates one. A key the file leaves out keeps its current value. Moving or renaming a page is done in the admin.
- A new page is a draft unless the file gives a status. A member below the minimum role to publish saves drafts only, and cannot change a published or scheduled page.
- A saved page keeps its editor. HTML pages, custom CSS and custom JavaScript need a member who may author scripts (admin and above), in the advanced admin mode.
- Local images in the body (`![alt](path)`, or `<img src="path">` in an HTML body) are added to the media library and replaced by their site paths. A file with an error saves nothing and adds no image.
- A page saved in the admin since the file was exported is not overwritten: a file from the export carries `revision`, and a hand-written file is refused when the page's last save was not an import. `--overwrite` imports it anyway.
- Several files, or a directory (its `.md` and `.html` files), are imported one by one. A file that fails saves nothing and does not stop the others; the command then ends with a failure.

Options: `--storage=file|database` chooses where the page is stored (a new page otherwise takes the page settings' default; an existing page stays where it is), `--draft` saves every page as a draft and leaves a live page alone, `--dry-run` checks the files and shows what would change, `--json` prints the result as JSON, and `--force` runs without asking when `APP_ENV` is not `local`. A run that is not confirmed ends with a failure.

### Exporting a page to a file

```bash
php artisan dls:pages:page:export company/about
php artisan dls:pages:page:export company/about --output=about.md
```

Writes a page (named by its slug path or ID) as the file the import reads, with its parent path and `revision` in the front matter, so it can be continued in the file and imported again. Without `--output` the file goes to standard output; with it, the page's custom CSS and JavaScript are written next to the file, named after it. `--force` overwrites existing files. A file-stored page is written from its working copy. Only Markdown and HTML pages can be exported.

### Listing pages

```bash
php artisan dls:pages:page:list
php artisan dls:pages:page:list --parent=company --status=published --json
```

Lists the pages with their ID, title, path, status, language, storage, editor and last update, in tree order: a parent first, then its children in slug order. `--status`, `--lang` and `--parent` (a slug path or ID; the pages under it) narrow the list, `--trashed` lists the pages in the trash instead, and `--json` prints it as JSON.

## Capabilities

This plugin declares the following capabilities in `plugin.json`:

- **`seo-meta`** — Contract for DixlaseSEO to read and write per-page SEO metadata (meta description, OGP image).
- **`linkable`** — Contract for plugins like DixlaseMenu to reference pages by ID. The full URL (hierarchy + locale prefix) is composed on the Pages side.

## License

Dixlase Pages is distributed under a **dual license**:

- **Open Source License**: [GNU General Public License v3](./LICENSE)
- **Commercial License**: A separate commercial license is planned for use cases where GPL v3 compliance is not feasible. **It is not yet available** — only a draft of the eventual terms is present in [LICENSE-COMMERCIAL](./LICENSE-COMMERCIAL). For availability timing or other questions, contact **info@dixlase.org**.

A short overview of how these files fit together is in [NOTICE](./NOTICE) ([日本語](./NOTICE.ja)).

## Contributing

We do not yet accept external code Pull Requests.  
They will open once we have assessed core API stability and how the project operates after the initial release, and prepared a Contributor License Agreement (CLA) that has passed legal review.  
Once the CLA is finalized, contributions will fall under the [Dixlase Copyright Policy](https://github.com/Dixlase/dixlase-core/blob/main/COPYRIGHT-POLICY.md) and the Dixlase CLA (see CONTRIBUTING.md).  
Bug reports and proposals via Issues are welcome.  
For feature proposals, please take a look at [the Dixlase philosophy](https://dixlase.org/en/philosophy) — and consider whether the feature belongs in the core or could work as a plugin. It helps us align on direction.

---

© 2026 exc-D inc. and Dixlase contributors
