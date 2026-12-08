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
        $this->assertSame([], $brief['scope']['modules']);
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
        $this->assertSame([], $merged['scope']['modules']);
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

    public function test_blank_to_null_and_parse_list(): void
    {
        $this->assertNull(ProjectBrief::blankToNull('   '));
        $this->assertNull(ProjectBrief::blankToNull(null));
        $this->assertSame('x', ProjectBrief::blankToNull(' x '));

        $this->assertSame(['About', 'Our Team'], ProjectBrief::parseList(' About, ,Our Team ,'));
        $this->assertSame([], ProjectBrief::parseList(''));
        $this->assertSame([], ProjectBrief::parseList(null));
    }
}
