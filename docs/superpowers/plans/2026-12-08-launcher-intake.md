# Launcher Client Intake Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** When `new-twill-blog` creates a site, ask for client project details, save them as `project.json` + `PROJECT.md` in the new repo, and use them to pre-fill Twill General settings, starter pages/menu links and local `.env` deploy values.

**Architecture:** Two Artisan commands in the starter: `project:intake` (Laravel Prompts → `project.json` + generated `PROJECT.md`) and `project:apply` (reads `project.json`, writes settings/pages/menu links/`.env` idempotently). Plain PHP helpers under `app/Project/` hold the logic so it is testable without the console. `bin/setup.sh` calls both; the out-of-repo launcher commits the brief afterwards.

**Tech Stack:** Laravel 12, Twill 3.5, Laravel Prompts, PHPUnit 11 (SQLite in-memory), bash (macOS 3.2).

**Spec:** `docs/superpowers/specs/2026-12-08-launcher-intake-design.md`

## Global Constraints

- All PHP/Artisan/Composer commands run through Herd: `herd php artisan …`, `herd composer …`. Never bare `php`.
- Run tests with `herd php artisan test` (SQLite `:memory:` per `phpunit.xml`). Twill page/menu/settings APIs were verified to work on it.
- Tests must never write `project.json`, `PROJECT.md` or `.env` in the real project root: commands take `--dir=`, and `.env` tests use `$this->app->useEnvironmentPath($tmpDir)`.
- The starter repo itself must never contain a committed `project.json` / `PROJECT.md`.
- Bash must run on macOS bash 3.2 with `set -euo pipefail`: no associative arrays, never expand a possibly-empty array as `"${arr[@]}"`.
- `schema_version` is `1`. Unknown versions are an error.
- Default apply mode fills only empty values; `--force` overwrites. `GUMLET_ENABLED` is never touched. `Home` is never created by apply (owned by `HomePageSeeder`).
- Every commit message ends with a blank line and `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
- Work on branch `launcher-intake`.

## Prompt labels (exact — tests depend on them)

| Key | Label |
|---|---|
| identity.client_name | `Client name` |
| identity.site_name | `Site name` |
| identity.tagline | `Tagline` |
| identity.meta_description | `Default meta description` |
| hosting.production_url | `Production URL` |
| hosting.remote_user | `Dreamhost SSH user` |
| hosting.remote_host | `Dreamhost SSH host` |
| hosting.remote_path | `Dreamhost site path` |
| scope.pages | `Pages to create (comma-separated)` |
| scope.modules | `Modules to build later (comma-separated)` |
| scope.notes | `Notes` |
| contacts.contact_name | `Client contact name` |
| contacts.contact_email | `Client contact email` |
| integrations.gumlet_subdomain | `Gumlet subdomain` |
| integrations.analytics_id | `Analytics ID` |

Repeating lists from the spec are implemented as comma-separated text prompts (testable with `expectsQuestion`, editable with defaults on re-intake).

## File Structure

| File | Responsibility |
|---|---|
| `app/Providers/AppServiceProvider.php` (modify) | Register `general` settings group |
| `database/seeders/HomePageSeeder.php` (modify) | Boot all settings groups so their blocks exist |
| `app/Project/InvalidProjectBrief.php` | Exception for malformed / unsupported `project.json` |
| `app/Project/ProjectBrief.php` | Defaults, load/validate, save, merge saved answers, input normalisation |
| `app/Project/BriefMarkdown.php` | Render `PROJECT.md` from a brief array |
| `app/Project/EnvFile.php` | Read/write single keys in a `.env` file, placeholder awareness |
| `app/Project/ProjectApplier.php` | Apply a brief to settings, pages + menu links, `.env`; returns a report |
| `app/Console/Commands/ProjectIntake.php` | `project:intake` |
| `app/Console/Commands/ProjectApply.php` | `project:apply` |
| `bin/setup.sh` (modify) | Intake/apply steps + `--reintake`, `--no-intake`, `--force` |
| `../new-twill-blog` (modify, not in git) | Commit + push brief after setup |
| `README.md` (modify) | Document intake, flags, brief files |
| `tests/Feature/ExampleTest.php` (modify) | Real homepage smoke test |
| `tests/Feature/GeneralSettingsTest.php` | `settings()` helper reads General group |
| `tests/Unit/Project/ProjectBriefTest.php` | ProjectBrief |
| `tests/Unit/Project/BriefMarkdownTest.php` | BriefMarkdown |
| `tests/Unit/Project/EnvFileTest.php` | EnvFile |
| `tests/Feature/Project/ProjectIntakeCommandTest.php` | `project:intake` |
| `tests/Feature/Project/ProjectApplyTest.php` | ProjectApplier + `project:apply` |

---

### Task 1: Register General settings and boot settings groups

Fixes two pre-existing bugs the intake depends on: the `general` group is never registered (so `settings('general', …)` always returns defaults), and on a fresh DB the `seo` group's block does not exist until someone opens it in the admin, so every front-end page throws `ItemNotFoundException` from `setMetadata()`.

**Files:**
- Modify: `app/Providers/AppServiceProvider.php` (the `registerSettingsGroups(` call in `boot()`)
- Modify: `database/seeders/HomePageSeeder.php` (`run()`)
- Modify: `tests/Feature/ExampleTest.php`
- Create: `tests/Feature/GeneralSettingsTest.php`

**Interfaces:**
- Produces: settings group `general` with section `general` (view `resources/views/twill/settings/general/general.blade.php`, already exists). `settings('general', $key)` reads it.

- [ ] **Step 1: Write the failing tests**

Replace `tests/Feature/ExampleTest.php`:

```php
<?php

namespace Tests\Feature;

use Database\Seeders\HomePageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_seeded_homepage_renders(): void
    {
        $this->withoutVite();
        $this->seed(HomePageSeeder::class);

        $this->get('/')->assertOk()->assertSee('Home');
    }
}
```

Create `tests/Feature/GeneralSettingsTest.php`:

```php
<?php

namespace Tests\Feature;

use A17\Twill\Facades\TwillAppSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GeneralSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_settings_helper_reads_the_general_group(): void
    {
        TwillAppSettings::getGroupForName('general')->boot();
        $block = TwillAppSettings::getGroupDataForSectionAndName('general', 'general');
        $block->content = ['site_name' => 'Acme Site'];
        $block->save();

        $this->assertSame('Acme Site', settings('general', 'site_name'));
    }

    public function test_settings_helper_falls_back_to_default_when_blank(): void
    {
        TwillAppSettings::getGroupForName('general')->boot();

        $this->assertSame('Fallback', settings('general', 'tagline', 'Fallback'));
    }
}
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `herd php artisan test --filter='ExampleTest|GeneralSettingsTest'`
Expected: FAIL — `ExampleTest` with `ItemNotFoundException`; `GeneralSettingsTest` with `SettingsGroupDoesNotExistException`.

- [ ] **Step 3: Register the group**

In `app/Providers/AppServiceProvider.php`, change the `registerSettingsGroups` call to:

```php
        TwillAppSettings::registerSettingsGroups(
            SettingsGroup::make()->name('general')->label('General'),
            SettingsGroup::make()->name('homepage')->label('Homepage'),
            SettingsGroup::make()->name('seo')->label(trans('twill-metadata::form.titles.fieldset')),
        );
```

- [ ] **Step 4: Boot all groups in the seeder**

In `database/seeders/HomePageSeeder.php`, make these the first lines of `run()`:

```php
        // Ensure every settings group has its blocks; front-end metadata reads the seo block.
        foreach (TwillAppSettings::getAllGroups() as $group) {
            $group->boot();
        }

```

(`TwillAppSettings` is already imported in that file.)

- [ ] **Step 5: Run tests to verify they pass**

Run: `herd php artisan test`
Expected: all PASS (4 tests including `Tests\Unit\ExampleTest`).

- [ ] **Step 6: Commit**

```bash
git add app/Providers/AppServiceProvider.php database/seeders/HomePageSeeder.php tests/Feature/ExampleTest.php tests/Feature/GeneralSettingsTest.php
git commit -m "Register General settings group and boot settings on seed

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 2: ProjectBrief (defaults, load, save, merge, normalise)

**Files:**
- Create: `app/Project/InvalidProjectBrief.php`
- Create: `app/Project/ProjectBrief.php`
- Test: `tests/Unit/Project/ProjectBriefTest.php`

**Interfaces:**
- Produces:
  - `App\Project\InvalidProjectBrief extends \RuntimeException`
  - `ProjectBrief::SCHEMA_VERSION = 1`, `ProjectBrief::JSON_FILE = 'project.json'`, `ProjectBrief::MARKDOWN_FILE = 'PROJECT.md'`
  - `ProjectBrief::defaults(string $folderName): array` — full brief array (shape in spec), `created_at` null
  - `ProjectBrief::withSaved(array $defaults, ?array $saved): array` — per-key overlay of saved values (lists replaced whole)
  - `ProjectBrief::load(string $path): ?array` — null if file missing; throws `InvalidProjectBrief`
  - `ProjectBrief::save(string $path, array $brief): void`
  - `ProjectBrief::blankToNull(?string $value): ?string`
  - `ProjectBrief::parseList(?string $value): array` (list<string>)

- [ ] **Step 1: Write the failing tests**

Create `tests/Unit/Project/ProjectBriefTest.php`:

```php
<?php

namespace Tests\Unit\Project;

use App\Project\InvalidProjectBrief;
use App\Project\ProjectBrief;
use PHPUnit\Framework\TestCase;

class ProjectBriefTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/brief-'.uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir.'/*') ?: []);
        rmdir($this->dir);
    }

    public function test_defaults_derive_site_name_from_folder(): void
    {
        $brief = ProjectBrief::defaults('my-client-blog');

        $this->assertSame(1, $brief['schema_version']);
        $this->assertSame('My Client Blog', $brief['identity']['site_name']);
        $this->assertSame(['About', 'Contact'], $brief['scope']['pages']);
        $this->assertSame([], $brief['scope']['modules']);
        $this->assertNull($brief['created_at']);
        $this->assertSame(
            ['schema_version', 'created_at', 'identity', 'hosting', 'scope', 'contacts', 'integrations'],
            array_keys($brief)
        );
    }

    public function test_with_saved_replaces_lists_whole_and_keeps_missing_defaults(): void
    {
        $merged = ProjectBrief::withSaved(ProjectBrief::defaults('acme'), [
            'created_at' => '2026-01-01T00:00:00Z',
            'identity' => ['client_name' => 'Acme'],
            'scope' => ['pages' => ['Services']],
        ]);

        $this->assertSame('2026-01-01T00:00:00Z', $merged['created_at']);
        $this->assertSame('Acme', $merged['identity']['client_name']);
        $this->assertSame('Acme', $merged['identity']['site_name']);
        $this->assertSame(['Services'], $merged['scope']['pages']);
        $this->assertSame([], $merged['scope']['modules']);
    }

    public function test_load_returns_null_when_missing(): void
    {
        $this->assertNull(ProjectBrief::load($this->dir.'/project.json'));
    }

    public function test_save_then_load_round_trips(): void
    {
        $brief = ProjectBrief::defaults('acme');
        $brief['identity']['client_name'] = 'Acme Co';

        ProjectBrief::save($this->dir.'/project.json', $brief);

        $this->assertSame($brief, ProjectBrief::load($this->dir.'/project.json'));
        $this->assertStringEndsWith("\n", file_get_contents($this->dir.'/project.json'));
    }

    public function test_load_rejects_invalid_json(): void
    {
        file_put_contents($this->dir.'/project.json', '{nope');

        $this->expectException(InvalidProjectBrief::class);
        $this->expectExceptionMessage('not valid JSON');

        ProjectBrief::load($this->dir.'/project.json');
    }

    public function test_load_rejects_unknown_schema_version(): void
    {
        file_put_contents($this->dir.'/project.json', '{"schema_version": 2}');

        $this->expectException(InvalidProjectBrief::class);
        $this->expectExceptionMessage('schema_version');

        ProjectBrief::load($this->dir.'/project.json');
    }

    public function test_blank_to_null_and_parse_list(): void
    {
        $this->assertNull(ProjectBrief::blankToNull('   '));
        $this->assertNull(ProjectBrief::blankToNull(null));
        $this->assertSame('x', ProjectBrief::blankToNull(' x '));

        $this->assertSame(['About', 'Our Team'], ProjectBrief::parseList(' About, ,Our Team ,'));
        $this->assertSame([], ProjectBrief::parseList(''));
        $this->assertSame([], ProjectBrief::parseList(null));
    }
}
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `herd php artisan test --filter=ProjectBriefTest`
Expected: FAIL — `Class "App\Project\ProjectBrief" not found`.

- [ ] **Step 3: Implement**

Create `app/Project/InvalidProjectBrief.php`:

```php
<?php

namespace App\Project;

use RuntimeException;

class InvalidProjectBrief extends RuntimeException
{
}
```

Create `app/Project/ProjectBrief.php`:

```php
<?php

namespace App\Project;

use Illuminate\Support\Str;
use JsonException;

/**
 * The client project brief stored in project.json. Plain arrays; this class only
 * knows its shape, how to load/save it, and how to normalise prompt input.
 */
final class ProjectBrief
{
    public const SCHEMA_VERSION = 1;

    public const JSON_FILE = 'project.json';

    public const MARKDOWN_FILE = 'PROJECT.md';

    private const GROUPS = ['identity', 'hosting', 'scope', 'contacts', 'integrations'];

    public static function defaults(string $folderName): array
    {
        return [
            'schema_version' => self::SCHEMA_VERSION,
            'created_at' => null,
            'identity' => [
                'client_name' => null,
                'site_name' => Str::headline($folderName),
                'tagline' => null,
                'meta_description' => null,
            ],
            'hosting' => [
                'production_url' => null,
                'remote_user' => null,
                'remote_host' => null,
                'remote_path' => null,
            ],
            'scope' => [
                'pages' => ['About', 'Contact'],
                'modules' => [],
                'notes' => null,
            ],
            'contacts' => [
                'contact_name' => null,
                'contact_email' => null,
            ],
            'integrations' => [
                'gumlet_subdomain' => null,
                'analytics_id' => null,
            ],
        ];
    }

    /**
     * Overlay saved answers on defaults key by key. Lists are replaced whole.
     */
    public static function withSaved(array $defaults, ?array $saved): array
    {
        if ($saved === null) {
            return $defaults;
        }

        if (array_key_exists('created_at', $saved)) {
            $defaults['created_at'] = $saved['created_at'];
        }

        foreach (self::GROUPS as $group) {
            foreach (array_keys($defaults[$group]) as $key) {
                if (is_array($saved[$group] ?? null) && array_key_exists($key, $saved[$group])) {
                    $defaults[$group][$key] = $saved[$group][$key];
                }
            }
        }

        return $defaults;
    }

    /**
     * @throws InvalidProjectBrief
     */
    public static function load(string $path): ?array
    {
        if (! is_file($path)) {
            return null;
        }

        try {
            $data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidProjectBrief("{$path} is not valid JSON: {$e->getMessage()}");
        }

        if (! is_array($data)) {
            throw new InvalidProjectBrief("{$path} must contain a JSON object.");
        }

        if (($data['schema_version'] ?? null) !== self::SCHEMA_VERSION) {
            $found = json_encode($data['schema_version'] ?? null);

            throw new InvalidProjectBrief(
                "{$path} has unsupported schema_version {$found}; expected ".self::SCHEMA_VERSION.'.'
            );
        }

        return $data;
    }

    public static function save(string $path, array $brief): void
    {
        $json = json_encode(
            $brief,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        );

        file_put_contents($path, $json."\n");
    }

    public static function blankToNull(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }

    /**
     * @return list<string>
     */
    public static function parseList(?string $value): array
    {
        $items = array_map('trim', explode(',', (string) $value));

        return array_values(array_filter($items, fn (string $item) => $item !== ''));
    }
}
```

- [ ] **Step 4: Run tests to verify they pass**

Run: `herd php artisan test --filter=ProjectBriefTest`
Expected: PASS (7 tests).

- [ ] **Step 5: Commit**

```bash
git add app/Project/InvalidProjectBrief.php app/Project/ProjectBrief.php tests/Unit/Project/ProjectBriefTest.php
git commit -m "Add ProjectBrief for project.json

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 3: BriefMarkdown renderer

**Files:**
- Create: `app/Project/BriefMarkdown.php`
- Test: `tests/Unit/Project/BriefMarkdownTest.php`

**Interfaces:**
- Consumes: `ProjectBrief::defaults(string): array`
- Produces: `BriefMarkdown::render(array $brief): string`

- [ ] **Step 1: Write the failing test**

Create `tests/Unit/Project/BriefMarkdownTest.php`:

```php
<?php

namespace Tests\Unit\Project;

use App\Project\BriefMarkdown;
use App\Project\ProjectBrief;
use PHPUnit\Framework\TestCase;

class BriefMarkdownTest extends TestCase
{
    public function test_renders_filled_brief(): void
    {
        $brief = ProjectBrief::defaults('acme');
        $brief['created_at'] = '2026-12-08T10:00:00Z';
        $brief['identity']['client_name'] = 'Acme Co';
        $brief['hosting']['production_url'] = 'https://acme.com';
        $brief['scope']['modules'] = ['Posts', 'Team'];
        $brief['scope']['notes'] = "Launch in March.\nNeeds Spanish later.";
        $brief['contacts']['contact_email'] = 'jo@acme.com';

        $md = BriefMarkdown::render($brief);

        $this->assertStringStartsWith("# Acme Co — project brief\n", $md);
        $this->assertStringContainsString('- **Site name:** Acme', $md);
        $this->assertStringContainsString('- **Production URL:** https://acme.com', $md);
        $this->assertStringContainsString("- About\n- Contact\n", $md);
        $this->assertStringContainsString("- [ ] Posts\n- [ ] Team\n", $md);
        $this->assertStringContainsString("Launch in March.\nNeeds Spanish later.", $md);
        $this->assertStringContainsString('- **Email:** jo@acme.com', $md);
        $this->assertStringContainsString('- **Tagline:** —', $md);
        $this->assertStringContainsString('_Created 2026-12-08T10:00:00Z_', $md);
        $this->assertStringEndsWith("\n", $md);
    }

    public function test_renders_empty_lists(): void
    {
        $brief = ProjectBrief::defaults('acme');
        $brief['scope']['pages'] = [];

        $md = BriefMarkdown::render($brief);

        $this->assertStringContainsString("### Pages\n\n- None\n", $md);
        $this->assertStringContainsString("### Modules to build\n\n- None\n", $md);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `herd php artisan test --filter=BriefMarkdownTest`
Expected: FAIL — `Class "App\Project\BriefMarkdown" not found`.

- [ ] **Step 3: Implement**

Create `app/Project/BriefMarkdown.php`:

```php
<?php

namespace App\Project;

/**
 * Renders PROJECT.md from a project.json brief. Output is regenerated on every intake.
 */
final class BriefMarkdown
{
    private const EMPTY = '—';

    public static function render(array $brief): string
    {
        $v = fn (string $key) => self::value(data_get($brief, $key));

        $lines = [
            '# '.$v('identity.client_name').' — project brief',
            '',
            '_Generated from `project.json` by `php artisan project:intake`. Change answers with `./bin/setup.sh --reintake` rather than editing this file._',
            '',
            '## Identity',
            '',
            '- **Client:** '.$v('identity.client_name'),
            '- **Site name:** '.$v('identity.site_name'),
            '- **Tagline:** '.$v('identity.tagline'),
            '- **Default meta description:** '.$v('identity.meta_description'),
            '',
            '## Hosting',
            '',
            '- **Production URL:** '.$v('hosting.production_url'),
            '- **Dreamhost SSH user:** '.$v('hosting.remote_user'),
            '- **Dreamhost SSH host:** '.$v('hosting.remote_host'),
            '- **Dreamhost site path:** '.$v('hosting.remote_path'),
            '',
            '## Scope',
            '',
            '### Pages',
            '',
            ...self::list(data_get($brief, 'scope.pages', []), '- '),
            '',
            '### Modules to build',
            '',
            ...self::list(data_get($brief, 'scope.modules', []), '- [ ] '),
            '',
            '### Notes',
            '',
            $v('scope.notes'),
            '',
            '## Contacts',
            '',
            '- **Name:** '.$v('contacts.contact_name'),
            '- **Email:** '.$v('contacts.contact_email'),
            '',
            '## Integrations',
            '',
            '- **Gumlet subdomain:** '.$v('integrations.gumlet_subdomain'),
            '- **Analytics ID:** '.$v('integrations.analytics_id'),
            '',
            '_Created '.$v('created_at').'_',
        ];

        return implode("\n", $lines)."\n";
    }

    private static function value(mixed $value): string
    {
        return ($value === null || $value === '') ? self::EMPTY : (string) $value;
    }

    /**
     * @return list<string>
     */
    private static function list(array $items, string $prefix): array
    {
        if ($items === []) {
            return ['- None'];
        }

        return array_map(fn ($item) => $prefix.$item, array_values($items));
    }
}
```

- [ ] **Step 4: Run test to verify it passes**

Run: `herd php artisan test --filter=BriefMarkdownTest`
Expected: PASS (2 tests).

- [ ] **Step 5: Commit**

```bash
git add app/Project/BriefMarkdown.php tests/Unit/Project/BriefMarkdownTest.php
git commit -m "Add PROJECT.md renderer

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 4: `project:intake` command

**Files:**
- Create: `app/Console/Commands/ProjectIntake.php`
- Test: `tests/Feature/Project/ProjectIntakeCommandTest.php`

**Interfaces:**
- Consumes: `ProjectBrief::{defaults, withSaved, load, save, blankToNull, parseList, JSON_FILE, MARKDOWN_FILE}`, `BriefMarkdown::render`, `InvalidProjectBrief`
- Produces: `php artisan project:intake [--dir=PATH]` writing `{dir}/project.json` and `{dir}/PROJECT.md`. Exit 0 on success, 1 if an existing `project.json` is invalid.

Note: in tests, Laravel Prompts falls back to Symfony questions, so `expectsQuestion($label, $answer)` works. A blank test answer comes back as `''` rather than the default, so tests pass defaults explicitly where they matter.

- [ ] **Step 1: Write the failing tests**

Create `tests/Feature/Project/ProjectIntakeCommandTest.php`:

```php
<?php

namespace Tests\Feature\Project;

use App\Project\ProjectBrief;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ProjectIntakeCommandTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/intake-'.uniqid();
        File::makeDirectory($this->dir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    /**
     * @param  array<string, string>  $overrides  label => answer
     */
    private function runIntake(array $overrides = [])
    {
        $answers = array_merge([
            'Client name' => 'Acme Co',
            'Site name' => 'Acme',
            'Tagline' => 'We make things',
            'Default meta description' => '',
            'Production URL' => 'https://acme.com',
            'Dreamhost SSH user' => 'acmeuser',
            'Dreamhost SSH host' => 'acme.com',
            'Dreamhost site path' => '/home/acmeuser/acme.com',
            'Pages to create (comma-separated)' => 'About, Services, Contact',
            'Modules to build later (comma-separated)' => 'Posts, Team',
            'Notes' => 'Launch in March.',
            'Client contact name' => 'Jo Smith',
            'Client contact email' => 'jo@acme.com',
            'Gumlet subdomain' => 'acme',
            'Analytics ID' => 'G-123',
        ], $overrides);

        $command = $this->artisan('project:intake', ['--dir' => $this->dir]);

        foreach ($answers as $label => $answer) {
            $command->expectsQuestion($label, $answer);
        }

        return $command;
    }

    public function test_writes_project_json_and_markdown(): void
    {
        $this->runIntake()->assertExitCode(0);

        $brief = ProjectBrief::load($this->dir.'/project.json');

        $this->assertSame('Acme Co', $brief['identity']['client_name']);
        $this->assertNull($brief['identity']['meta_description']);
        $this->assertSame(['About', 'Services', 'Contact'], $brief['scope']['pages']);
        $this->assertSame(['Posts', 'Team'], $brief['scope']['modules']);
        $this->assertSame('jo@acme.com', $brief['contacts']['contact_email']);
        $this->assertSame('acme', $brief['integrations']['gumlet_subdomain']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $brief['created_at']);

        $md = file_get_contents($this->dir.'/PROJECT.md');
        $this->assertStringContainsString('# Acme Co — project brief', $md);
        $this->assertStringContainsString('- [ ] Posts', $md);
    }

    public function test_blank_site_name_falls_back_to_default(): void
    {
        $this->runIntake(['Site name' => ''])->assertExitCode(0);

        $brief = ProjectBrief::load($this->dir.'/project.json');

        $this->assertNotNull($brief['identity']['site_name']);
        $this->assertNotSame('', $brief['identity']['site_name']);
    }

    public function test_gumlet_subdomain_is_normalised(): void
    {
        $this->runIntake(['Gumlet subdomain' => 'https://acme.gumlet.io/'])->assertExitCode(0);

        $this->assertSame('acme', ProjectBrief::load($this->dir.'/project.json')['integrations']['gumlet_subdomain']);
    }

    public function test_reintake_keeps_created_at(): void
    {
        $saved = ProjectBrief::defaults('acme');
        $saved['created_at'] = '2026-01-01T00:00:00Z';
        ProjectBrief::save($this->dir.'/project.json', $saved);

        $this->runIntake()->assertExitCode(0);

        $this->assertSame('2026-01-01T00:00:00Z', ProjectBrief::load($this->dir.'/project.json')['created_at']);
    }

    public function test_fails_on_invalid_existing_file(): void
    {
        file_put_contents($this->dir.'/project.json', '{nope');

        $this->artisan('project:intake', ['--dir' => $this->dir])
            ->expectsOutputToContain('not valid JSON')
            ->assertExitCode(1);
    }
}
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `herd php artisan test --filter=ProjectIntakeCommandTest`
Expected: FAIL — `The command "project:intake" does not exist.`

- [ ] **Step 3: Implement**

Create `app/Console/Commands/ProjectIntake.php`:

```php
<?php

namespace App\Console\Commands;

use App\Project\BriefMarkdown;
use App\Project\InvalidProjectBrief;
use App\Project\ProjectBrief;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

use function Laravel\Prompts\text;
use function Laravel\Prompts\textarea;

class ProjectIntake extends Command
{
    protected $signature = 'project:intake
        {--dir= : Directory for project.json and PROJECT.md (defaults to the project root)}';

    protected $description = 'Ask for client project details and write project.json + PROJECT.md';

    public function handle(): int
    {
        $dir = rtrim($this->option('dir') ?: base_path(), '/');
        $jsonPath = $dir.'/'.ProjectBrief::JSON_FILE;

        try {
            $saved = ProjectBrief::load($jsonPath);
        } catch (InvalidProjectBrief $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $d = ProjectBrief::withSaved(ProjectBrief::defaults(basename(base_path())), $saved);
        $b = $d;

        $this->info('Client project intake — press Enter to accept a default or skip an optional question.');

        // Identity
        $b['identity']['client_name'] = trim(text(
            label: 'Client name',
            default: (string) $d['identity']['client_name'],
            required: true,
        ));
        $b['identity']['site_name'] = ProjectBrief::blankToNull(text(
            label: 'Site name',
            default: (string) $d['identity']['site_name'],
        )) ?? $d['identity']['site_name'];
        $b['identity']['tagline'] = ProjectBrief::blankToNull(text(
            label: 'Tagline',
            default: (string) $d['identity']['tagline'],
        ));
        $b['identity']['meta_description'] = ProjectBrief::blankToNull(text(
            label: 'Default meta description',
            default: (string) $d['identity']['meta_description'],
        ));

        // Hosting
        $productionUrl = ProjectBrief::blankToNull(text(
            label: 'Production URL',
            placeholder: 'https://example.com',
            default: (string) $d['hosting']['production_url'],
            validate: fn (string $value) => $this->validUrlOrBlank($value),
        ));
        $b['hosting']['production_url'] = $productionUrl === null ? null : rtrim($productionUrl, '/');

        $b['hosting']['remote_user'] = ProjectBrief::blankToNull(text(
            label: 'Dreamhost SSH user',
            default: (string) $d['hosting']['remote_user'],
        ));
        $hostDefault = $d['hosting']['remote_host']
            ?? ($b['hosting']['production_url'] ? parse_url($b['hosting']['production_url'], PHP_URL_HOST) : null);
        $b['hosting']['remote_host'] = ProjectBrief::blankToNull(text(
            label: 'Dreamhost SSH host',
            default: (string) $hostDefault,
        ));
        $pathDefault = $d['hosting']['remote_path']
            ?? (($b['hosting']['remote_user'] && $b['hosting']['remote_host'])
                ? "/home/{$b['hosting']['remote_user']}/{$b['hosting']['remote_host']}"
                : null);
        $b['hosting']['remote_path'] = ProjectBrief::blankToNull(text(
            label: 'Dreamhost site path',
            default: (string) $pathDefault,
        ));

        // Scope
        $b['scope']['pages'] = ProjectBrief::parseList(text(
            label: 'Pages to create (comma-separated)',
            default: implode(', ', $d['scope']['pages']),
            hint: 'Home is created automatically.',
        ));
        $b['scope']['modules'] = ProjectBrief::parseList(text(
            label: 'Modules to build later (comma-separated)',
            placeholder: 'Posts, Team',
            default: implode(', ', $d['scope']['modules']),
        ));
        $b['scope']['notes'] = ProjectBrief::blankToNull(textarea(
            label: 'Notes',
            default: (string) $d['scope']['notes'],
        ));

        // Contacts
        $b['contacts']['contact_name'] = ProjectBrief::blankToNull(text(
            label: 'Client contact name',
            default: (string) $d['contacts']['contact_name'],
        ));
        $b['contacts']['contact_email'] = ProjectBrief::blankToNull(text(
            label: 'Client contact email',
            default: (string) $d['contacts']['contact_email'],
            validate: fn (string $value) => trim($value) === '' || filter_var(trim($value), FILTER_VALIDATE_EMAIL)
                ? null
                : 'Enter a valid email address, or leave blank.',
        ));

        // Integrations
        $b['integrations']['gumlet_subdomain'] = $this->normaliseGumlet(text(
            label: 'Gumlet subdomain',
            placeholder: 'acme (the part before .gumlet.io)',
            default: (string) $d['integrations']['gumlet_subdomain'],
        ));
        $b['integrations']['analytics_id'] = ProjectBrief::blankToNull(text(
            label: 'Analytics ID',
            default: (string) $d['integrations']['analytics_id'],
        ));

        $b['created_at'] = $d['created_at'] ?? now()->utc()->format('Y-m-d\TH:i:s\Z');

        ProjectBrief::save($jsonPath, $b);
        file_put_contents($dir.'/'.ProjectBrief::MARKDOWN_FILE, BriefMarkdown::render($b));

        $this->info("Saved {$jsonPath} and {$dir}/".ProjectBrief::MARKDOWN_FILE);

        return self::SUCCESS;
    }

    private function validUrlOrBlank(string $value): ?string
    {
        $value = trim($value);

        if ($value === '' || (filter_var($value, FILTER_VALIDATE_URL) && preg_match('#^https?://#i', $value))) {
            return null;
        }

        return 'Enter a full URL starting with http:// or https://, or leave blank.';
    }

    private function normaliseGumlet(string $value): ?string
    {
        $value = Str::of($value)->trim()->rtrim('/');

        if ($value->contains('://')) {
            $value = $value->after('://');
        }

        return ProjectBrief::blankToNull((string) $value->before('.gumlet.io'));
    }
}
```

- [ ] **Step 4: Run tests to verify they pass**

Run: `herd php artisan test --filter=ProjectIntakeCommandTest`
Expected: PASS (5 tests).

- [ ] **Step 5: Commit**

```bash
git add app/Console/Commands/ProjectIntake.php tests/Feature/Project/ProjectIntakeCommandTest.php
git commit -m "Add project:intake command

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 5: EnvFile

**Files:**
- Create: `app/Project/EnvFile.php`
- Test: `tests/Unit/Project/EnvFileTest.php`

**Interfaces:**
- Produces:
  - `new EnvFile(string $path)`
  - `EnvFile::PLACEHOLDERS` (key => `.env.example` placeholder value)
  - `get(string $key): ?string` — last matching line wins, surrounding quotes stripped; null if absent
  - `isUnset(string $key): bool` — absent, empty, or equal to its placeholder
  - `set(string $key, string $value): void` — replace existing line or append

- [ ] **Step 1: Write the failing test**

Create `tests/Unit/Project/EnvFileTest.php`:

```php
<?php

namespace Tests\Unit\Project;

use App\Project\EnvFile;
use PHPUnit\Framework\TestCase;

class EnvFileTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir().'/env-'.uniqid();
        file_put_contents($this->path, implode("\n", [
            'APP_NAME="My Site"',
            'REMOTE_USER=your-dreamhost-user',
            'REMOTE_HOST=',
            'GUMLET_ENABLED=false',
            '',
        ]));
    }

    protected function tearDown(): void
    {
        @unlink($this->path);
    }

    public function test_get_strips_quotes_and_returns_null_when_absent(): void
    {
        $env = new EnvFile($this->path);

        $this->assertSame('My Site', $env->get('APP_NAME'));
        $this->assertSame('', $env->get('REMOTE_HOST'));
        $this->assertNull($env->get('REMOTE_PATH'));
    }

    public function test_is_unset_treats_placeholders_and_blanks_as_unset(): void
    {
        $env = new EnvFile($this->path);

        $this->assertTrue($env->isUnset('REMOTE_USER'));
        $this->assertTrue($env->isUnset('REMOTE_HOST'));
        $this->assertTrue($env->isUnset('REMOTE_PATH'));
        $this->assertFalse($env->isUnset('GUMLET_ENABLED'));
    }

    public function test_set_replaces_existing_line_and_appends_new_one(): void
    {
        $env = new EnvFile($this->path);

        $env->set('REMOTE_USER', 'acmeuser');
        $env->set('REMOTE_PATH', '/home/acmeuser/acme.com');
        $env->set('APP_NAME', 'Acme Site');

        $contents = file_get_contents($this->path);

        $this->assertStringContainsString("REMOTE_USER=acmeuser\n", $contents);
        $this->assertStringNotContainsString('your-dreamhost-user', $contents);
        $this->assertStringContainsString("REMOTE_PATH=/home/acmeuser/acme.com\n", $contents);
        $this->assertStringContainsString("APP_NAME=\"Acme Site\"\n", $contents);
        $this->assertStringContainsString("GUMLET_ENABLED=false\n", $contents);
        $this->assertSame(1, substr_count($contents, 'REMOTE_USER='));
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `herd php artisan test --filter=EnvFileTest`
Expected: FAIL — `Class "App\Project\EnvFile" not found`.

- [ ] **Step 3: Implement**

Create `app/Project/EnvFile.php`:

```php
<?php

namespace App\Project;

/**
 * Minimal single-key reader/writer for a local .env file.
 */
final class EnvFile
{
    /** Values shipped in .env.example that count as "not set yet". */
    public const PLACEHOLDERS = [
        'REMOTE_USER' => 'your-dreamhost-user',
        'REMOTE_HOST' => 'your-domain.com',
        'REMOTE_PATH' => '/home/your-dreamhost-user/your-site',
        'GUMLET_HOSTNAME' => 'https://your-subdomain.gumlet.io',
        'GUMLET_ORIGIN_BASE_URL' => 'https://your-production-host.com',
    ];

    public function __construct(private readonly string $path)
    {
    }

    public function get(string $key): ?string
    {
        if (! is_file($this->path)) {
            return null;
        }

        $value = null;

        foreach (file($this->path, FILE_IGNORE_NEW_LINES) as $line) {
            if (preg_match('/^'.preg_quote($key, '/').'=(.*)$/', $line, $m)) {
                $value = $this->unquote(trim($m[1]));
            }
        }

        return $value;
    }

    public function isUnset(string $key): bool
    {
        $value = $this->get($key);

        return $value === null || $value === '' || $value === (self::PLACEHOLDERS[$key] ?? null);
    }

    public function set(string $key, string $value): void
    {
        $contents = is_file($this->path) ? (string) file_get_contents($this->path) : '';
        $line = $key.'='.$this->quote($value);
        $pattern = '/^'.preg_quote($key, '/').'=.*$/m';

        if (preg_match($pattern, $contents)) {
            $contents = preg_replace_callback($pattern, fn () => $line, $contents);
        } else {
            $contents = rtrim($contents, "\n")."\n".$line."\n";
        }

        file_put_contents($this->path, $contents);
    }

    private function quote(string $value): string
    {
        if (! preg_match('/[\s#"]/', $value)) {
            return $value;
        }

        return '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $value).'"';
    }

    private function unquote(string $value): string
    {
        if (strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'") && $value[-1] === $value[0]) {
            return substr($value, 1, -1);
        }

        return $value;
    }
}
```

- [ ] **Step 4: Run test to verify it passes**

Run: `herd php artisan test --filter=EnvFileTest`
Expected: PASS (3 tests).

- [ ] **Step 5: Commit**

```bash
git add app/Project/EnvFile.php tests/Unit/Project/EnvFileTest.php
git commit -m "Add EnvFile helper

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 6: ProjectApplier and `project:apply`

**Files:**
- Create: `app/Project/ProjectApplier.php`
- Create: `app/Console/Commands/ProjectApply.php`
- Test: `tests/Feature/Project/ProjectApplyTest.php`

**Interfaces:**
- Consumes: `ProjectBrief::{defaults, load, save, JSON_FILE}`, `InvalidProjectBrief`, `EnvFile`, Task 1's `general` group, `App\Repositories\PageRepository`, `App\Repositories\MenuLinkRepository` (has `$relatedBrowsers = ['page']`)
- Produces:
  - `ProjectApplier::apply(array $brief, EnvFile $env, bool $force = false): array` returning `['created' => list<string>, 'updated' => list<string>, 'skipped' => list<string>, 'errors' => list<string>]`
  - `php artisan project:apply [--force] [--dir=PATH]` — exit 0 when no `project.json` (warning) or no errors; exit 1 on invalid file or any item error.

- [ ] **Step 1: Write the failing tests**

Create `tests/Feature/Project/ProjectApplyTest.php`:

```php
<?php

namespace Tests\Feature\Project;

use A17\Twill\Facades\TwillAppSettings;
use App\Models\MenuLink;
use App\Models\Page;
use App\Project\ProjectBrief;
use Database\Seeders\HomePageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ProjectApplyTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/apply-'.uniqid();
        File::makeDirectory($this->dir);
        file_put_contents($this->dir.'/.env', implode("\n", [
            'REMOTE_USER=your-dreamhost-user',
            'REMOTE_HOST=your-domain.com',
            'REMOTE_PATH=/home/your-dreamhost-user/your-site',
            'GUMLET_ENABLED=false',
            'GUMLET_HOSTNAME=https://your-subdomain.gumlet.io',
            'GUMLET_ORIGIN_BASE_URL=https://your-production-host.com',
            '',
        ]));
        $this->app->useEnvironmentPath($this->dir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    /**
     * @param  (callable(array): array)|null  $tweak  edit the brief before saving (lists are replaced whole)
     */
    private function writeBrief(?callable $tweak = null): void
    {
        $brief = ProjectBrief::defaults('acme');
        $brief['identity']['client_name'] = 'Acme Co';
        $brief['identity']['site_name'] = 'Acme';
        $brief['identity']['tagline'] = 'We make things';
        $brief['hosting']['production_url'] = 'https://acme.com';
        $brief['hosting']['remote_user'] = 'acmeuser';
        $brief['hosting']['remote_host'] = 'acme.com';
        $brief['hosting']['remote_path'] = '/home/acmeuser/acme.com';
        $brief['scope']['pages'] = ['About Us', 'Contact', 'Home'];
        $brief['integrations']['gumlet_subdomain'] = 'acme';

        ProjectBrief::save($this->dir.'/project.json', $tweak ? $tweak($brief) : $brief);
    }

    private function apply(bool $force = false)
    {
        return $this->artisan('project:apply', array_filter([
            '--dir' => $this->dir,
            '--force' => $force,
        ]));
    }

    private function generalBlockContent(): array
    {
        return (array) TwillAppSettings::getGroupDataForSectionAndName('general', 'general')->fresh()->content;
    }

    public function test_warns_and_succeeds_without_project_json(): void
    {
        $this->apply()->expectsOutputToContain('No project.json')->assertExitCode(0);
    }

    public function test_fails_on_invalid_project_json(): void
    {
        file_put_contents($this->dir.'/project.json', '{"schema_version": 9}');

        $this->apply()->expectsOutputToContain('schema_version')->assertExitCode(1);
    }

    public function test_applies_settings_pages_menu_links_and_env(): void
    {
        $this->writeBrief();

        $this->apply()->assertExitCode(0);

        $content = $this->generalBlockContent();
        $this->assertSame('Acme', $content['site_name']);
        $this->assertSame('We make things', $content['tagline']);
        $this->assertArrayNotHasKey('meta_description', $content);
        $this->assertSame('Acme', settings('general', 'site_name'));

        $this->assertSame(2, Page::count(), 'Home must not be created by apply');
        $about = Page::query()->whereHas('slugs', fn ($q) => $q->where('slug', 'about-us'))->first();
        $this->assertNotNull($about);
        $this->assertTrue((bool) $about->published);
        $this->assertSame('About Us', $about->title);

        $this->assertSame(2, MenuLink::count());
        $link = MenuLink::query()->where('title', 'About Us')->first();
        $this->assertTrue((bool) $link->published);
        $this->assertSame([$about->id], $link->getRelated('page')->pluck('id')->all());

        $env = file_get_contents($this->dir.'/.env');
        $this->assertStringContainsString("REMOTE_USER=acmeuser\n", $env);
        $this->assertStringContainsString("REMOTE_HOST=acme.com\n", $env);
        $this->assertStringContainsString("REMOTE_PATH=/home/acmeuser/acme.com\n", $env);
        $this->assertStringContainsString("GUMLET_HOSTNAME=https://acme.gumlet.io\n", $env);
        $this->assertStringContainsString("GUMLET_ORIGIN_BASE_URL=https://acme.com\n", $env);
        $this->assertStringContainsString("GUMLET_ENABLED=false\n", $env);
    }

    public function test_second_run_creates_no_duplicates(): void
    {
        $this->writeBrief();

        $this->apply()->assertExitCode(0);
        $this->apply()->expectsOutputToContain('Skipped')->assertExitCode(0);

        $this->assertSame(2, Page::count());
        $this->assertSame(2, MenuLink::count());
    }

    public function test_default_mode_keeps_cms_edits_and_force_overwrites(): void
    {
        $this->writeBrief();
        $this->apply()->assertExitCode(0);

        $block = TwillAppSettings::getGroupDataForSectionAndName('general', 'general');
        $block->content = array_merge((array) $block->content, ['site_name' => 'Edited In CMS']);
        $block->save();
        file_put_contents($this->dir.'/.env', str_replace('REMOTE_USER=acmeuser', 'REMOTE_USER=someoneelse', file_get_contents($this->dir.'/.env')));

        $this->apply()->assertExitCode(0);
        $this->assertSame('Edited In CMS', $this->generalBlockContent()['site_name']);
        $this->assertStringContainsString('REMOTE_USER=someoneelse', file_get_contents($this->dir.'/.env'));

        $this->apply(force: true)->assertExitCode(0);
        $this->assertSame('Acme', $this->generalBlockContent()['site_name']);
        $this->assertStringContainsString('REMOTE_USER=acmeuser', file_get_contents($this->dir.'/.env'));
    }

    public function test_existing_page_is_reused_and_gets_a_menu_link(): void
    {
        $this->writeBrief(function (array $brief) {
            $brief['scope']['pages'] = ['About Us'];

            return $brief;
        });
        $this->seed(HomePageSeeder::class);
        app(\App\Repositories\PageRepository::class)->create([
            'published' => false,
            'languages' => [['value' => 'en', 'published' => true]],
            'title' => ['en' => 'About Us'],
        ]);

        $this->apply()->assertExitCode(0);

        $this->assertSame(2, Page::count());
        $this->assertSame(1, MenuLink::count());
    }

    public function test_created_pages_render_on_the_front_end(): void
    {
        $this->withoutVite();
        $this->seed(HomePageSeeder::class);
        $this->writeBrief();

        $this->apply()->assertExitCode(0);

        $this->get('/about-us')->assertOk()->assertSee('About Us');
        $this->get('/')->assertOk()->assertSee('About Us');
    }
}
```

Note on `test_existing_page_is_reused_and_gets_a_menu_link`: the pre-existing page is created through the repository so it has an `about-us` slug; apply must find it by slug, leave it alone (still unpublished) and only add the menu link.

- [ ] **Step 2: Run tests to verify they fail**

Run: `herd php artisan test --filter=ProjectApplyTest`
Expected: FAIL — `The command "project:apply" does not exist.`

- [ ] **Step 3: Implement the applier**

Create `app/Project/ProjectApplier.php`:

```php
<?php

namespace App\Project;

use A17\Twill\Facades\TwillAppSettings;
use App\Models\MenuLink;
use App\Models\Page;
use App\Repositories\MenuLinkRepository;
use App\Repositories\PageRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Applies a project.json brief to the CMS and local .env. Safe to run repeatedly:
 * by default it only fills empty values; $force makes the brief win.
 */
final class ProjectApplier
{
    private const GENERAL_KEYS = ['site_name', 'tagline', 'meta_description'];

    public function __construct(
        private readonly PageRepository $pages,
        private readonly MenuLinkRepository $menuLinks,
    ) {
    }

    /**
     * @return array{created: list<string>, updated: list<string>, skipped: list<string>, errors: list<string>}
     */
    public function apply(array $brief, EnvFile $env, bool $force = false): array
    {
        $report = ['created' => [], 'updated' => [], 'skipped' => [], 'errors' => []];

        $this->applyGeneralSettings($brief, $force, $report);
        $this->applyPages($brief, $report);
        $this->applyEnv($brief, $env, $force, $report);

        return $report;
    }

    private function applyGeneralSettings(array $brief, bool $force, array &$report): void
    {
        foreach (TwillAppSettings::getAllGroups() as $group) {
            $group->boot();
        }

        $block = TwillAppSettings::getGroupDataForSectionAndName('general', 'general');
        $content = (array) $block->content;
        $changed = false;

        foreach (self::GENERAL_KEYS as $key) {
            $value = data_get($brief, "identity.{$key}");
            $current = $content[$key] ?? null;

            if ($value === null || $value === '' || $current === $value) {
                continue;
            }

            if (! $force && $current !== null && $current !== '') {
                $report['skipped'][] = "Setting general.{$key} (already set in CMS)";

                continue;
            }

            $content[$key] = $value;
            $changed = true;
            $report['updated'][] = "Setting general.{$key}";
        }

        if ($changed) {
            $block->content = $content;
            $block->save();
        }
    }

    private function applyPages(array $brief, array &$report): void
    {
        $locale = (function_exists('getLocales') ? (getLocales()[0] ?? null) : null) ?? config('app.locale', 'en');

        foreach (data_get($brief, 'scope.pages', []) as $title) {
            $slug = Str::slug($title);

            if ($slug === '' || $slug === 'home') {
                $report['skipped'][] = "Page \"{$title}\" (Home is managed by HomePageSeeder)";

                continue;
            }

            try {
                $items = DB::transaction(fn () => $this->ensurePageWithMenuLink($title, $slug, $locale));

                foreach ($items as $bucket => $messages) {
                    array_push($report[$bucket], ...$messages);
                }
            } catch (Throwable $e) {
                $report['errors'][] = "Page \"{$title}\": {$e->getMessage()}";
            }
        }
    }

    /**
     * @return array{created: list<string>, skipped: list<string>}
     */
    private function ensurePageWithMenuLink(string $title, string $slug, string $locale): array
    {
        $items = ['created' => [], 'skipped' => []];

        $page = Page::query()
            ->whereHas('slugs', fn ($query) => $query->where('slug', $slug)->where('active', true))
            ->first();

        if ($page) {
            $items['skipped'][] = "Page \"{$title}\" (already exists)";
        } else {
            $page = $this->pages->create([
                'published' => true,
                'languages' => [['value' => $locale, 'published' => true]],
                'title' => [$locale => $title],
            ]);
            $items['created'][] = "Page \"{$title}\"";
        }

        $hasLink = MenuLink::query()->get()
            ->contains(fn (MenuLink $link) => $link->getRelated('page')->contains('id', $page->id));

        if ($hasLink) {
            $items['skipped'][] = "Menu link \"{$title}\" (already exists)";
        } else {
            $this->menuLinks->create([
                'published' => true,
                'title' => $title,
                'browsers' => ['page' => [['id' => $page->id, 'endpointType' => Page::class]]],
            ]);
            $items['created'][] = "Menu link \"{$title}\"";
        }

        return $items;
    }

    private function applyEnv(array $brief, EnvFile $env, bool $force, array &$report): void
    {
        $gumlet = data_get($brief, 'integrations.gumlet_subdomain');
        $productionUrl = data_get($brief, 'hosting.production_url');

        $values = [
            'REMOTE_USER' => data_get($brief, 'hosting.remote_user'),
            'REMOTE_HOST' => data_get($brief, 'hosting.remote_host'),
            'REMOTE_PATH' => data_get($brief, 'hosting.remote_path'),
            'GUMLET_HOSTNAME' => $gumlet ? "https://{$gumlet}.gumlet.io" : null,
            'GUMLET_ORIGIN_BASE_URL' => $productionUrl ? rtrim($productionUrl, '/') : null,
        ];

        foreach ($values as $key => $value) {
            if ($value === null || $value === '' || $env->get($key) === $value) {
                continue;
            }

            if (! $force && ! $env->isUnset($key)) {
                $report['skipped'][] = ".env {$key} (already set)";

                continue;
            }

            $env->set($key, $value);
            $report['updated'][] = ".env {$key}";
        }
    }
}
```

- [ ] **Step 4: Implement the command**

Create `app/Console/Commands/ProjectApply.php`:

```php
<?php

namespace App\Console\Commands;

use App\Project\EnvFile;
use App\Project\InvalidProjectBrief;
use App\Project\ProjectApplier;
use App\Project\ProjectBrief;
use Illuminate\Console\Command;

class ProjectApply extends Command
{
    protected $signature = 'project:apply
        {--force : Overwrite existing settings and .env values with project.json}
        {--dir= : Directory holding project.json (defaults to the project root)}';

    protected $description = 'Apply project.json to General settings, starter pages, menu links and local .env';

    public function handle(ProjectApplier $applier): int
    {
        $dir = rtrim($this->option('dir') ?: base_path(), '/');
        $path = $dir.'/'.ProjectBrief::JSON_FILE;

        try {
            $brief = ProjectBrief::load($path);
        } catch (InvalidProjectBrief $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($brief === null) {
            $this->warn("No project.json at {$path} — nothing to apply. Run: php artisan project:intake");

            return self::SUCCESS;
        }

        $report = $applier->apply(
            $brief,
            new EnvFile($this->laravel->environmentFilePath()),
            (bool) $this->option('force'),
        );

        foreach (['created' => 'Created', 'updated' => 'Updated', 'skipped' => 'Skipped'] as $bucket => $label) {
            foreach ($report[$bucket] as $item) {
                $this->line("  {$label}: {$item}");
            }
        }

        foreach ($report['errors'] as $item) {
            $this->error("  Failed: {$item}");
        }

        if (array_merge(...array_values($report)) === []) {
            $this->line('  Nothing to change.');
        }

        return $report['errors'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
```

- [ ] **Step 5: Run tests to verify they pass**

Run: `herd php artisan test --filter=ProjectApplyTest`
Expected: PASS (7 tests).

If `test_created_pages_render_on_the_front_end` fails on `assertSee('About Us')` for `/`, check that `components/menu.blade.php` is rendered by `site/page.blade.php` (`<x-menu/>`) — it is in the current code; do not change views in this task.

- [ ] **Step 6: Run the full suite**

Run: `herd php artisan test`
Expected: all PASS.

- [ ] **Step 7: Commit**

```bash
git add app/Project/ProjectApplier.php app/Console/Commands/ProjectApply.php tests/Feature/Project/ProjectApplyTest.php
git commit -m "Add project:apply command

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 7: Wire intake and apply into `bin/setup.sh`

**Files:**
- Modify: `bin/setup.sh`

**Interfaces:**
- Consumes: `project:intake`, `project:apply [--force]`
- Produces: flags `--reintake`, `--no-intake`, `--force` on `./bin/setup.sh`

- [ ] **Step 1: Update the header comment and flag parsing**

Replace the usage comment block at the top with:

```bash
# Usage:
#   ./bin/setup.sh
#   ./bin/setup.sh --no-admin
#   ./bin/setup.sh --no-seed
#   ./bin/setup.sh --reintake       # re-ask client intake (saved answers are defaults)
#   ./bin/setup.sh --no-intake      # skip client intake questions
#   ./bin/setup.sh --force          # project:apply overwrites CMS/.env values
#   ./bin/setup.sh --instructions   # reprint reference card only
```

Replace the flag defaults and `case` block with:

```bash
DO_SEED=1
DO_ADMIN=1
DO_INTAKE=1
REINTAKE=0
FORCE_APPLY=0
INSTRUCTIONS_ONLY=0

USAGE="Usage: $0 [--no-seed] [--no-admin] [--reintake] [--no-intake] [--force] [--instructions]"

for arg in "$@"; do
  case "$arg" in
    --no-seed)
      DO_SEED=0
      ;;
    --no-admin)
      DO_ADMIN=0
      ;;
    --reintake)
      REINTAKE=1
      ;;
    --no-intake)
      DO_INTAKE=0
      ;;
    --force)
      FORCE_APPLY=1
      ;;
    --instructions|--ref|--reference)
      INSTRUCTIONS_ONLY=1
      ;;
    -h|--help)
      echo "$USAGE"
      exit 0
      ;;
    *)
      ui_err "Unknown option: $arg"
      echo "$USAGE" >&2
      exit 1
      ;;
  esac
done
```

- [ ] **Step 2: Add the intake step**

Directly after the line `rm -f .env.bak`, insert:

```bash

if [[ "$DO_INTAKE" -eq 1 ]]; then
  if [[ -f project.json && "$REINTAKE" -eq 0 ]]; then
    ui_info "project.json found — reusing saved answers (re-ask with --reintake)."
  elif [[ -t 0 ]]; then
    ui_step "Client intake"
    ui_cmd "herd php artisan project:intake"
    herd_artisan project:intake
  else
    ui_warn "Non-interactive shell: skipping client intake. Later: ./bin/setup.sh --reintake"
  fi
fi
```

- [ ] **Step 3: Add the apply step**

Directly after the `if [[ "$DO_SEED" -eq 1 ]]; then … fi` block, insert:

```bash

if [[ -f project.json ]]; then
  ui_step "Apply project.json (General settings, pages, menu, .env)"
  apply_ok=1
  if [[ "$FORCE_APPLY" -eq 1 ]]; then
    ui_cmd "herd php artisan project:apply --force"
    herd_artisan project:apply --force || apply_ok=0
  else
    ui_cmd "herd php artisan project:apply"
    herd_artisan project:apply || apply_ok=0
  fi
  if [[ "$apply_ok" -eq 0 ]]; then
    ui_warn "project:apply reported problems (see above). Re-run: herd php artisan project:apply"
  fi
fi
```

- [ ] **Step 4: Syntax-check**

Run: `bash -n bin/setup.sh && ./bin/setup.sh --help`
Expected: no syntax errors; prints the new `Usage:` line including `--reintake` and `--no-intake`.

Run: `command -v shellcheck >/dev/null && shellcheck -x bin/setup.sh || echo "shellcheck not installed"`
Expected: no new warnings in the inserted blocks (or "shellcheck not installed").

- [ ] **Step 5: Commit**

```bash
git add bin/setup.sh
git commit -m "Run client intake and project:apply from setup.sh

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 8: Launcher commit/push + README

**Files:**
- Modify: `../new-twill-blog` (path from repo root: `/Users/peterducharme/Developer/BD_PROJECTS/BaseProjectTools/new-twill-blog`; not under git — copy it to the scratchpad before editing as a backup)
- Modify: `README.md`

**Interfaces:**
- Consumes: `project.json` / `PROJECT.md` written by setup in the new site folder
- Produces: function `commit_project_brief <project_path>` in the launcher

- [ ] **Step 1: Back up the launcher**

Run: `cp ../new-twill-blog "$SCRATCHPAD/new-twill-blog.bak"` (use the session scratchpad directory).

- [ ] **Step 2: Add `commit_project_brief`**

In `new-twill-blog`, insert this function directly above the line `if [[ -z "$SITE_NAME" ]]; then`:

```bash
commit_project_brief() {
  local project_path="$1"
  local files=()
  local f

  cd "$project_path"

  for f in project.json PROJECT.md; do
    [[ -f "$f" ]] && files+=("$f")
  done

  if [[ ${#files[@]} -eq 0 ]]; then
    ui_info "No project brief to commit (intake skipped)."
    return 0
  fi

  if [[ -z "$(git status --porcelain -- "${files[@]}")" ]]; then
    ui_info "Project brief already committed."
    return 0
  fi

  ui_step "Committing project brief"
  if ! { git add -- "${files[@]}" && git commit -q -m "Add project brief" -- "${files[@]}"; }; then
    ui_warn "Could not commit the project brief. Run:"
    ui_cmd "cd ${project_path} && git add project.json PROJECT.md && git commit -m \"Add project brief\""
    return 0
  fi

  if [[ "$SKIP_GITHUB" -eq 1 ]]; then
    ui_info "Committed locally (--skip-github: origin still points at the starter, not pushing)."
    return 0
  fi

  if ! git push -q; then
    ui_warn "Push failed. Run:"
    ui_cmd "cd ${project_path} && git push"
  fi
}

```

- [ ] **Step 3: Call it after setup**

Directly after the line `"${TARGET}/bin/setup.sh"`, insert:

```bash

commit_project_brief "$TARGET"
```

Also, in the `ui_warn "DBngin: …"` banner area just before cloning, add one info line:

```bash
ui_info "Setup will ask client intake questions (saved to project.json + PROJECT.md)."
```

- [ ] **Step 4: Syntax-check the launcher**

Run: `bash -n ../new-twill-blog && ../new-twill-blog --help`
Expected: no syntax errors; usage prints.

- [ ] **Step 5: Update README**

In `README.md`, in the "New site (recommended)" numbered list, replace item 3 with:

```markdown
3. Runs `bin/setup.sh` (Herd PHP, DBngin, `herd link`), which asks the **client intake** questions, saves `project.json` + `PROJECT.md`, and applies them (General settings, starter pages + menu links, `REMOTE_*` / Gumlet values in `.env`)
4. Commits `project.json` + `PROJECT.md` as "Add project brief" and pushes (not pushed with `--skip-github`)
```

In "Existing clone / manual setup", extend the flag comments to:

```bash
# ./bin/setup.sh --no-admin
# ./bin/setup.sh --no-seed
# ./bin/setup.sh --reintake       # re-ask client intake (saved answers are defaults)
# ./bin/setup.sh --no-intake      # skip intake questions
# ./bin/setup.sh --force          # let project.json overwrite CMS/.env values
# ./bin/setup.sh --instructions   # reprint URLs + Herd commands
```

Add a new section after "Database seeding":

````markdown
## Client brief (`project.json` / `PROJECT.md`)

`project.json` holds the client intake answers (identity, hosting, scope, contacts, integrations) and is the source of truth. `PROJECT.md` is generated from it — don't edit it by hand.

```bash
herd php artisan project:intake          # ask again (saved answers are defaults)
herd php artisan project:apply           # fill empty settings/.env values, add missing pages + menu links
herd php artisan project:apply --force   # project.json overwrites CMS/.env values
```

`project:apply` never deletes pages and never creates Home. Requested modules are listed as a checklist in `PROJECT.md`; build them with `herd php artisan twill:make:module`. Both files are committed — keep the site repo private (they contain client contact details).
````

- [ ] **Step 6: Commit (README only — the launcher is not in git)**

```bash
git add README.md
git commit -m "Document client intake

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 9: Manual end-to-end check

**Ask the user before running this task**: `bin/setup.sh` stops **all** DBngin MySQL services, then creates and starts one named `intake-smoke`. Any other local site's database will be stopped.

The launcher clones the starter from GitHub, so first push the branch or point `REPO_URL` at the local checkout:

- [ ] **Step 1: Run the launcher against the local branch**

```bash
cd /Users/peterducharme/Developer/BD_PROJECTS/BaseProjectTools
REPO_URL="$PWD/base_project_blog" ./new-twill-blog intake-smoke --skip-github
```

(`git clone` of a local path checks out its current branch, `launcher-intake`.)

Answer intake with: client `Smoke Co`, pages `About, Services`, modules `Posts`, Gumlet `smoke`, production URL `https://smoke.example.com`. Decline superadmin.

Expected: intake prompts appear after `composer install`; apply prints `Created: Page "About"`, `Created: Menu link "About"`, `Updated: Setting general.site_name`, `Updated: .env REMOTE_HOST`; final launcher output includes "Committing project brief" and "Committed locally".

- [ ] **Step 2: Verify**

```bash
cd intake-smoke
git log --oneline -1                 # Add project brief
grep -E '^(REMOTE_HOST|GUMLET_HOSTNAME|GUMLET_ENABLED)=' .env
curl -s http://intake-smoke.test/about | grep -c 'About'
./bin/setup.sh --no-admin            # second run: "reusing saved answers", apply prints Skipped lines only
```

Expected: `.env` has `REMOTE_HOST=smoke.example.com`, `GUMLET_HOSTNAME=https://smoke.gumlet.io`, `GUMLET_ENABLED=false`; `/about` returns the page; second setup run creates nothing new.

- [ ] **Step 3: Clean up**

```bash
cd /Users/peterducharme/Developer/BD_PROJECTS/BaseProjectTools
herd unlink intake-smoke
mysql -h 127.0.0.1 -P 3306 -u root -e 'DROP DATABASE IF EXISTS `intake-smoke`;'
rm -rf intake-smoke
```

Then remove the `intake-smoke` MySQL service in the DBngin app (stop it, delete it) and restart whichever service the user normally runs.
