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
