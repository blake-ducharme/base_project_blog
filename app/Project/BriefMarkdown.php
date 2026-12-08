<?php

namespace App\Project;

/**
 * Renders PROJECT.md from a project.json brief. Output is regenerated on every intake.
 */
final class BriefMarkdown
{
    /** Human labels for every brief field, used by the "Still to come" list. */
    private const LABELS = [
        'identity.client_name' => 'Client',
        'identity.site_name' => 'Site name',
        'identity.tagline' => 'Tagline',
        'identity.meta_description' => 'Default meta description',
        'hosting.production_url' => 'Production URL',
        'hosting.remote_user' => 'Dreamhost SSH user',
        'hosting.remote_host' => 'Dreamhost SSH host',
        'hosting.remote_path' => 'Dreamhost site path',
        'scope.pages' => 'Pages to create',
        'scope.modules' => 'Modules to build',
        'scope.notes' => 'Notes',
        'contacts.contact_name' => 'Contact name',
        'contacts.contact_email' => 'Contact email',
        'integrations.gumlet_subdomain' => 'Gumlet subdomain',
        'integrations.analytics_id' => 'Analytics ID',
    ];

    public static function render(array $brief): string
    {
        $v = fn (string $key) => self::value(data_get($brief, $key));

        $lines = [
            '# '.$v('identity.client_name').' — project brief',
            '',
            '_Generated from `project.json` by `php artisan project:intake`. Change answers with `./bin/setup.sh --reintake` rather than editing this file. TK = to come._',
            '',
            '## Still to come (TK)',
            '',
            ...self::stillToCome($brief),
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
            '_Created '.self::value(data_get($brief, 'created_at'), '—').'_',
        ];

        return implode("\n", $lines)."\n";
    }

    /**
     * @return list<string>
     */
    private static function stillToCome(array $brief): array
    {
        $pending = ProjectBrief::pendingFields($brief);

        if ($pending === []) {
            return ['- Nothing. The brief is complete.'];
        }

        return array_map(fn (string $key) => '- '.(self::LABELS[$key] ?? $key), $pending);
    }

    private static function value(mixed $value, string $empty = ProjectBrief::TK): string
    {
        return ($value === null || $value === '') ? $empty : (string) $value;
    }

    /**
     * @return list<string>
     */
    private static function list(array $items, string $prefix): array
    {
        $items = $items === [] ? [ProjectBrief::TK] : array_values($items);

        return array_map(fn ($item) => $prefix.$item, $items);
    }
}
