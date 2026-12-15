# Launcher client intake design

**Date:** 2026-12-08
**Status:** Draft — awaiting review

## Goal

When a new site is created with `new-twill-blog`, interactively collect client project specifics, keep them as a committed brief in the new repo, and use them to pre-configure the CMS and local `.env`.

## Out of scope

- Scaffolding Twill modules (requested modules are recorded as a to-do list only).
- Front-end wiring of General settings (`site/page.blade.php` and `layouts/app.blade.php` merge) — separate follow-up.
- Automated tests for the bash launcher / `bin/setup.sh`.

## Components

### 1. `project:intake` (Artisan, Laravel Prompts)

Asks the questions below, writes `project.json` and regenerates `PROJECT.md` in the project root. When `project.json` already exists, its values are used as prompt defaults.

| Group | Key | Prompt | Default / validation |
|---|---|---|---|
| identity | `client_name` | Client name | required |
| identity | `site_name` | Site name | folder name, title-cased |
| identity | `tagline` | Tagline | optional |
| identity | `meta_description` | Default meta description | optional |
| hosting | `production_url` | Production URL | optional; valid `http(s)` URL |
| hosting | `remote_user` | Dreamhost user | optional |
| hosting | `remote_host` | Dreamhost host | host of `production_url` |
| hosting | `remote_path` | Dreamhost site path | `/home/{remote_user}/{remote_host}` when both known |
| scope | `pages` | Pages to create (repeating list) | prefilled `About`, `Contact` |
| scope | `modules` | Modules needed later (repeating list) | empty |
| scope | `notes` | Notes | optional, multi-line |
| contacts | `contact_name` | Client contact name | optional |
| contacts | `contact_email` | Client contact email | optional; valid email |
| integrations | `gumlet_subdomain` | Gumlet subdomain | optional |
| integrations | `analytics_id` | Analytics ID | optional |

Blank answers are stored as `null` (lists as `[]`).

**`project.json` shape:**

```json
{
  "schema_version": 1,
  "created_at": "2026-12-08T10:00:00Z",
  "identity": { "client_name": "", "site_name": "", "tagline": null, "meta_description": null },
  "hosting": { "production_url": null, "remote_user": null, "remote_host": null, "remote_path": null },
  "scope": { "pages": ["About", "Contact"], "modules": [], "notes": null },
  "contacts": { "contact_name": null, "contact_email": null },
  "integrations": { "gumlet_subdomain": null, "analytics_id": null }
}
```

`created_at` is preserved on re-intake. `PROJECT.md` is a generated, human-readable brief (overwritten on every intake) with sections per group and `modules` rendered as a `- [ ]` checklist.

Both files are committed. Contact details therefore live in the site repo (private by default; `GH_VISIBILITY=public` would expose them).

### 2. `project:apply` (Artisan)

Reads `project.json` and applies it idempotently. Default mode fills only empty values; `--force` makes `project.json` overwrite.

1. **General settings.** Register the `general` group in `AppServiceProvider` (currently missing — `settings('general', …)` always returns defaults). Write `site_name`, `tagline`, `meta_description` into the `general.general` settings block, using the same approach as `HomePageSeeder::assignAsHomepage` (`getGroupForName` → `boot()` → `getGroupDataForSectionAndName` → update block content → save).
2. **Pages + menu links.** For each title in `scope.pages`: look up the page by `Str::slug(title)` among active slugs; if absent, create it published via `PageRepository` (title + language entries for the default locale, same field shape as `HomePageSeeder`). Then ensure a published `MenuLink` with that title exists, related to the page under the `page` browser name (as `components/menu.blade.php` reads it). Existing pages are not modified; titles removed from `project.json` are never deleted. `Home` is excluded (owned by `HomePageSeeder`).
3. **Local `.env`.** For non-empty values only: `REMOTE_USER`, `REMOTE_HOST`, `REMOTE_PATH`, `GUMLET_HOSTNAME=https://{gumlet_subdomain}.gumlet.io`, `GUMLET_ORIGIN_BASE_URL={production_url}`. `GUMLET_ENABLED` is not touched (stays `false`). In default mode, a key is only written if its current value is empty or still the `.env.example` placeholder. The `.env` path is injectable for tests.
4. **Summary.** Prints created / skipped / updated items.

`analytics_id`, contacts, modules and notes are recorded in the brief only.

### 3. `bin/setup.sh` changes

New order:

1. `herd composer install`
2. copy `.env.example` → `.env` if missing; stamp folder-derived values (unchanged)
3. **intake:** run `herd php artisan project:intake` when `project.json` is missing or `--reintake` is passed. Skipped with `--no-intake`, or with a warning when stdin is not a TTY.
4. create DB, `key:generate`, migrate, seed (unchanged)
5. **apply:** `herd php artisan project:apply` (passes `--force` through if given to setup). Non-zero exit → warn and continue.
6. npm build, `storage:link`, `herd link`, superadmin prompt, reference card (unchanged)

New flags: `--reintake`, `--no-intake`, `--force`. Usage/help text updated.

### 4. `new-twill-blog` launcher changes

After `bin/setup.sh` succeeds, if `project.json` or `PROJECT.md` has changes: `git add project.json PROJECT.md && git commit -m "Add project brief"`, then `git push` unless `--skip-github`. On commit/push failure, warn and print the manual commands; do not exit non-zero.

The launcher lives outside the starter repo and is not version-controlled; the README's "New site" section is updated to describe the intake step and new flags.

## Error handling

- `project:apply` with no `project.json`: warn, exit 0.
- Malformed JSON or unknown `schema_version`: clear error, exit non-zero.
- URL/email prompts re-ask until valid or blank; `client_name` is required.
- Each page + menu link is created in its own DB transaction; a failure is reported, remaining pages continue, command exits non-zero at the end.

## Testing

PHPUnit feature tests using `RefreshDatabase`:

- **Intake:** prompts faked via Laravel Prompts' test helpers (`expectsQuestion` / `Prompt::fake`); assert `project.json` shape, `PROJECT.md` contains key fields and module checklist; existing values become defaults on re-intake.
- **Apply:** creates published pages and linked menu links; General settings populated; second run creates no duplicates; fill-empty mode preserves CMS edits, `--force` overwrites; `.env` stamping against a temp file; missing/malformed `project.json` behaviour.
- **Settings helper:** `settings('general', 'site_name')` returns the applied value (covers the registration fix).
- **Manual:** one end-to-end `./new-twill-blog intake-smoke --skip-github` run, then remove the folder, Herd link, database and DBngin service.

## Revision 2026-12-08: TK defaults

Feedback from the first end-to-end run: many answers aren't known at launch.

- Every prompt has a default. Derivable defaults stay (site name from folder, pages `About, Contact`, Dreamhost host from the production URL, path from user + host); everything else defaults to `TK` ("to come"). This supersedes the `null` defaults and the required client name above.
- Blank answers and `tk` (any case) are stored as `TK`; empty lists are stored as `["TK"]`. URL and email validation accept TK.
- A value is *pending* when it is blank, `tk`, or contains the standalone word `TK` (e.g. `Default meta description TK`).
- `project:apply` never writes a pending value to settings, pages or `.env`, and reports each as `Skipped: … (TK)`.
- `PROJECT.md` opens with a "Still to come (TK)" list of every pending field.
