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
