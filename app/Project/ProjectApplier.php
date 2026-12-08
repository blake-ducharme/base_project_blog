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

            if (ProjectBrief::isPending($value)) {
                $report['skipped'][] = "Setting general.{$key} (TK)";

                continue;
            }

            if ($current === $value) {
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
            if (ProjectBrief::isPending($title)) {
                $report['skipped'][] = "Page \"{$title}\" (TK)";

                continue;
            }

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
        $known = fn (string $path) => ProjectBrief::isPending($value = data_get($brief, $path)) ? null : $value;
        $gumlet = $known('integrations.gumlet_subdomain');
        $productionUrl = $known('hosting.production_url');

        $values = [
            'REMOTE_USER' => $known('hosting.remote_user'),
            'REMOTE_HOST' => $known('hosting.remote_host'),
            'REMOTE_PATH' => $known('hosting.remote_path'),
            'GUMLET_HOSTNAME' => $gumlet ? "https://{$gumlet}.gumlet.io" : null,
            'GUMLET_ORIGIN_BASE_URL' => $productionUrl ? rtrim($productionUrl, '/') : null,
        ];

        foreach ($values as $key => $value) {
            if ($value === null) {
                $report['skipped'][] = ".env {$key} (TK)";

                continue;
            }

            if ($env->get($key) === $value) {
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
