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
