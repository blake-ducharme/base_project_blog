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
