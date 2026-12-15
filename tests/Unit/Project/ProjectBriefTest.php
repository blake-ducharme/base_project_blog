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
        $this->assertSame(['TK'], $brief['scope']['modules']);
        $this->assertSame('TK', $brief['identity']['client_name']);
        $this->assertSame('TK', $brief['hosting']['production_url']);
        $this->assertSame('TK', $brief['contacts']['contact_email']);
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
        $this->assertSame(['TK'], $merged['scope']['modules']);
    }

    public function test_is_pending_recognises_tk_and_blanks(): void
    {
        foreach ([null, '', '  ', 'TK', 'tk', ' Tk ', 'Default meta description TK', 'TK: confirm with client'] as $value) {
            $this->assertTrue(ProjectBrief::isPending($value), json_encode($value).' should be pending');
        }

        foreach (['Acme', 'https://acme.com', 'Tokyo office', 'TKO Media', 'atk'] as $value) {
            $this->assertFalse(ProjectBrief::isPending($value), json_encode($value).' should not be pending');
        }
    }

    public function test_or_tk_fills_blanks(): void
    {
        $this->assertSame('TK', ProjectBrief::orTk(''));
        $this->assertSame('TK', ProjectBrief::orTk(null));
        $this->assertSame('TK', ProjectBrief::orTk(' tk '));
        $this->assertSame('Acme', ProjectBrief::orTk(' Acme '));
        $this->assertSame('Bio TK', ProjectBrief::orTk('Bio TK'));
    }

    public function test_derived_hosting_defaults(): void
    {
        $brief = ProjectBrief::defaults('acme');

        $this->assertSame('TK', ProjectBrief::defaultRemoteHost($brief));
        $this->assertSame('TK', ProjectBrief::defaultRemotePath($brief));

        $brief['hosting']['production_url'] = 'https://www.acme.com';
        $this->assertSame('www.acme.com', ProjectBrief::defaultRemoteHost($brief));

        $brief['hosting']['remote_user'] = 'acmeuser';
        $brief['hosting']['remote_host'] = 'acme.com';
        $this->assertSame('acme.com', ProjectBrief::defaultRemoteHost($brief), 'a known saved host wins');
        $this->assertSame('/home/acmeuser/acme.com', ProjectBrief::defaultRemotePath($brief));

        $brief['hosting']['remote_path'] = '/home/acmeuser/custom';
        $this->assertSame('/home/acmeuser/custom', ProjectBrief::defaultRemotePath($brief));
    }

    public function test_pending_fields_lists_tk_answers(): void
    {
        $brief = ProjectBrief::defaults('acme');
        $brief['identity']['client_name'] = 'Acme Co';
        $brief['identity']['tagline'] = 'Tagline TK';
        $brief['scope']['modules'] = ['Posts'];

        $pending = ProjectBrief::pendingFields($brief);

        $this->assertNotContains('identity.client_name', $pending);
        $this->assertNotContains('identity.site_name', $pending);
        $this->assertContains('identity.tagline', $pending);
        $this->assertContains('hosting.production_url', $pending);
        $this->assertNotContains('scope.modules', $pending);
        $this->assertNotContains('scope.pages', $pending);

        $brief['scope']['pages'] = ['TK'];
        $this->assertContains('scope.pages', ProjectBrief::pendingFields($brief));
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

    public function test_parse_list(): void
    {
        $this->assertSame(['About', 'Our Team'], ProjectBrief::parseList(' About, ,Our Team ,'));
        $this->assertSame([], ProjectBrief::parseList(''));
        $this->assertSame([], ProjectBrief::parseList(null));
    }
}
