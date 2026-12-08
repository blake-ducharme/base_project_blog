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

        $this->info('Client project intake. Press Enter to keep the default; anything not known yet stays TK ("to come").');

        // Identity
        $b['identity']['client_name'] = $this->askOrTk('Client name', $d['identity']['client_name']);
        $siteName = $this->askOrTk('Site name', $d['identity']['site_name']);
        $b['identity']['site_name'] = ProjectBrief::isPending($siteName) && ! ProjectBrief::isPending($d['identity']['site_name'])
            ? $d['identity']['site_name']
            : $siteName;
        $b['identity']['tagline'] = $this->askOrTk('Tagline', $d['identity']['tagline']);
        $b['identity']['meta_description'] = $this->askOrTk('Default meta description', $d['identity']['meta_description']);

        // Hosting (later defaults are derived from earlier answers when known)
        $productionUrl = $this->askOrTk(
            'Production URL',
            $d['hosting']['production_url'],
            fn (string $value) => $this->validUrlOrTk($value),
        );
        $b['hosting']['production_url'] = ProjectBrief::isPending($productionUrl) ? $productionUrl : rtrim($productionUrl, '/');
        $b['hosting']['remote_user'] = $this->askOrTk('Dreamhost SSH user', $d['hosting']['remote_user']);
        $b['hosting']['remote_host'] = $this->askOrTk('Dreamhost SSH host', ProjectBrief::defaultRemoteHost($b));
        $b['hosting']['remote_path'] = $this->askOrTk('Dreamhost site path', ProjectBrief::defaultRemotePath($b));

        // Scope
        $b['scope']['pages'] = $this->askList(
            'Pages to create (comma-separated)',
            $d['scope']['pages'],
            'Home is created automatically.',
        );
        $b['scope']['modules'] = $this->askList(
            'Modules to build later (comma-separated)',
            $d['scope']['modules'],
            'e.g. Posts, Team',
        );
        $b['scope']['notes'] = ProjectBrief::orTk(textarea(
            label: 'Notes',
            default: (string) $d['scope']['notes'],
        ));

        // Contacts
        $b['contacts']['contact_name'] = $this->askOrTk('Client contact name', $d['contacts']['contact_name']);
        $b['contacts']['contact_email'] = $this->askOrTk(
            'Client contact email',
            $d['contacts']['contact_email'],
            fn (string $value) => ProjectBrief::isPending($value) || filter_var(trim($value), FILTER_VALIDATE_EMAIL)
                ? null
                : 'Enter a valid email address, or TK.',
        );

        // Integrations
        $b['integrations']['gumlet_subdomain'] = $this->normaliseGumlet(
            $this->askOrTk('Gumlet subdomain', $d['integrations']['gumlet_subdomain'], hint: 'The part before .gumlet.io')
        );
        $b['integrations']['analytics_id'] = $this->askOrTk('Analytics ID', $d['integrations']['analytics_id']);

        $b['created_at'] = $d['created_at'] ?? now()->utc()->format('Y-m-d\TH:i:s\Z');

        ProjectBrief::save($jsonPath, $b);
        file_put_contents($dir.'/'.ProjectBrief::MARKDOWN_FILE, BriefMarkdown::render($b));

        $this->info("Saved {$jsonPath} and {$dir}/".ProjectBrief::MARKDOWN_FILE);

        $pending = count(ProjectBrief::pendingFields($b));
        if ($pending > 0) {
            $this->line("{$pending} answer(s) still TK. Fill them in later with: ./bin/setup.sh --reintake");
        }

        return self::SUCCESS;
    }

    /**
     * Single-line prompt with a default; blank or "tk" is stored as TK.
     */
    private function askOrTk(string $label, mixed $default, ?callable $validate = null, string $hint = ''): string
    {
        return ProjectBrief::orTk(text(
            label: $label,
            default: (string) ($default ?? ProjectBrief::TK),
            validate: $validate,
            hint: $hint,
        ));
    }

    /**
     * Comma-separated list prompt; an empty answer is stored as ['TK'].
     *
     * @return list<string>
     */
    private function askList(string $label, array $default, string $hint): array
    {
        $items = ProjectBrief::parseList(text(
            label: $label,
            default: implode(', ', $default ?: [ProjectBrief::TK]),
            hint: $hint,
        ));

        return array_map(fn (string $item) => ProjectBrief::orTk($item), $items ?: [ProjectBrief::TK]);
    }

    private function validUrlOrTk(string $value): ?string
    {
        $value = trim($value);

        if (ProjectBrief::isPending($value) || (filter_var($value, FILTER_VALIDATE_URL) && preg_match('#^https?://#i', $value))) {
            return null;
        }

        return 'Enter a full URL starting with http:// or https://, or TK.';
    }

    private function normaliseGumlet(string $value): string
    {
        if (ProjectBrief::isPending($value)) {
            return $value;
        }

        $value = Str::of($value)->trim()->rtrim('/');

        if ($value->contains('://')) {
            $value = $value->after('://');
        }

        return ProjectBrief::orTk((string) $value->before('.gumlet.io'));
    }
}
