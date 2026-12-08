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
