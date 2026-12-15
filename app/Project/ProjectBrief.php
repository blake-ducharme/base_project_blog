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

    /** Editor's "to come": the answer is not known yet. */
    public const TK = 'TK';

    private const GROUPS = ['identity', 'hosting', 'scope', 'contacts', 'integrations'];

    public static function defaults(string $folderName): array
    {
        return [
            'schema_version' => self::SCHEMA_VERSION,
            'created_at' => null,
            'identity' => [
                'client_name' => self::TK,
                'site_name' => Str::headline($folderName),
                'tagline' => self::TK,
                'meta_description' => self::TK,
            ],
            'hosting' => [
                'production_url' => self::TK,
                'remote_user' => self::TK,
                'remote_host' => self::TK,
                'remote_path' => self::TK,
            ],
            'scope' => [
                'pages' => ['About', 'Contact'],
                'modules' => [self::TK],
                'notes' => self::TK,
            ],
            'contacts' => [
                'contact_name' => self::TK,
                'contact_email' => self::TK,
            ],
            'integrations' => [
                'gumlet_subdomain' => self::TK,
                'analytics_id' => self::TK,
            ],
        ];
    }

    /**
     * True when an answer is not known yet: blank, "tk" in any case, or text
     * containing the standalone word "TK" (e.g. "Default meta description TK").
     */
    public static function isPending(mixed $value): bool
    {
        if ($value === null) {
            return true;
        }

        if (! is_string($value)) {
            return false;
        }

        $value = trim($value);

        return $value === '' || strcasecmp($value, self::TK) === 0 || preg_match('/\bTK\b/', $value) === 1;
    }

    /**
     * Normalise a prompt answer: blank or "tk" becomes "TK", anything else is trimmed.
     */
    public static function orTk(?string $value): string
    {
        $value = trim((string) $value);

        return ($value === '' || strcasecmp($value, self::TK) === 0) ? self::TK : $value;
    }

    /**
     * A list is pending when it is empty or every item is pending.
     */
    public static function isPendingList(array $items): bool
    {
        foreach ($items as $item) {
            if (! self::isPending($item)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Default for the Dreamhost host: the saved value if known, else the production URL's host, else TK.
     */
    public static function defaultRemoteHost(array $brief): string
    {
        $saved = data_get($brief, 'hosting.remote_host');

        if (! self::isPending($saved)) {
            return $saved;
        }

        $url = data_get($brief, 'hosting.production_url');
        $host = self::isPending($url) ? null : parse_url($url, PHP_URL_HOST);

        return $host ?: self::TK;
    }

    /**
     * Default for the Dreamhost path: the saved value if known, else /home/{user}/{host} when both are known, else TK.
     */
    public static function defaultRemotePath(array $brief): string
    {
        $saved = data_get($brief, 'hosting.remote_path');

        if (! self::isPending($saved)) {
            return $saved;
        }

        $user = data_get($brief, 'hosting.remote_user');
        $host = data_get($brief, 'hosting.remote_host');

        return (self::isPending($user) || self::isPending($host)) ? self::TK : "/home/{$user}/{$host}";
    }

    /**
     * Dotted keys of every answer still to come, in brief order.
     *
     * @return list<string>
     */
    public static function pendingFields(array $brief): array
    {
        $pending = [];

        foreach (self::GROUPS as $group) {
            foreach ((array) ($brief[$group] ?? []) as $key => $value) {
                $isPending = is_array($value) ? self::isPendingList($value) : self::isPending($value);

                if ($isPending) {
                    $pending[] = "{$group}.{$key}";
                }
            }
        }

        return $pending;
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

    /**
     * @return list<string>
     */
    public static function parseList(?string $value): array
    {
        $items = array_map('trim', explode(',', (string) $value));

        return array_values(array_filter($items, fn (string $item) => $item !== ''));
    }
}
