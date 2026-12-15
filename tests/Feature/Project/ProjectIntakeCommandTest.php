<?php

namespace Tests\Feature\Project;

use App\Project\ProjectBrief;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ProjectIntakeCommandTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/intake-'.uniqid();
        File::makeDirectory($this->dir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    /**
     * @param  array<string, string>  $overrides  label => answer
     */
    private function runIntake(array $overrides = [])
    {
        $answers = array_merge([
            'Client name' => 'Acme Co',
            'Site name' => 'Acme',
            'Tagline' => 'We make things',
            'Default meta description' => '',
            'Production URL' => 'https://acme.com',
            'Dreamhost SSH user' => 'acmeuser',
            'Dreamhost SSH host' => 'acme.com',
            'Dreamhost site path' => '/home/acmeuser/acme.com',
            'Pages to create (comma-separated)' => 'About, Services, Contact',
            'Modules to build later (comma-separated)' => 'Posts, Team',
            'Notes' => 'Launch in March.',
            'Client contact name' => 'Jo Smith',
            'Client contact email' => 'jo@acme.com',
            'Gumlet subdomain' => 'acme',
            'Analytics ID' => 'G-123',
        ], $overrides);

        $command = $this->artisan('project:intake', ['--dir' => $this->dir]);

        foreach ($answers as $label => $answer) {
            $command->expectsQuestion($label, $answer);
        }

        return $command;
    }

    public function test_writes_project_json_and_markdown(): void
    {
        $this->runIntake()->assertExitCode(0);

        $brief = ProjectBrief::load($this->dir.'/project.json');

        $this->assertSame('Acme Co', $brief['identity']['client_name']);
        $this->assertSame('TK', $brief['identity']['meta_description']);
        $this->assertSame(['About', 'Services', 'Contact'], $brief['scope']['pages']);
        $this->assertSame(['Posts', 'Team'], $brief['scope']['modules']);
        $this->assertSame('jo@acme.com', $brief['contacts']['contact_email']);
        $this->assertSame('acme', $brief['integrations']['gumlet_subdomain']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $brief['created_at']);

        $md = file_get_contents($this->dir.'/PROJECT.md');
        $this->assertStringContainsString('# Acme Co — project brief', $md);
        $this->assertStringContainsString('- [ ] Posts', $md);
    }

    public function test_blank_site_name_falls_back_to_default(): void
    {
        $this->runIntake(['Site name' => ''])->assertExitCode(0);

        $brief = ProjectBrief::load($this->dir.'/project.json');

        $this->assertNotNull($brief['identity']['site_name']);
        $this->assertNotSame('', $brief['identity']['site_name']);
    }

    public function test_blank_and_tk_answers_are_stored_as_tk(): void
    {
        $this->runIntake([
            'Client name' => '',
            'Production URL' => 'tk',
            'Dreamhost SSH user' => '',
            'Dreamhost SSH host' => 'TK',
            'Dreamhost site path' => '',
            'Pages to create (comma-separated)' => '',
            'Modules to build later (comma-separated)' => '',
            'Notes' => '',
            'Client contact email' => 'tk',
            'Gumlet subdomain' => 'tk',
            'Analytics ID' => '',
        ])->assertExitCode(0);

        $brief = ProjectBrief::load($this->dir.'/project.json');

        $this->assertSame('TK', $brief['identity']['client_name']);
        $this->assertSame('TK', $brief['hosting']['production_url']);
        $this->assertSame('TK', $brief['hosting']['remote_user']);
        $this->assertSame('TK', $brief['hosting']['remote_host']);
        $this->assertSame('TK', $brief['hosting']['remote_path']);
        $this->assertSame(['TK'], $brief['scope']['pages']);
        $this->assertSame(['TK'], $brief['scope']['modules']);
        $this->assertSame('TK', $brief['scope']['notes']);
        $this->assertSame('TK', $brief['contacts']['contact_email']);
        $this->assertSame('TK', $brief['integrations']['gumlet_subdomain']);
        $this->assertSame('TK', $brief['integrations']['analytics_id']);
    }

    public function test_gumlet_subdomain_is_normalised(): void
    {
        $this->runIntake(['Gumlet subdomain' => 'https://acme.gumlet.io/'])->assertExitCode(0);

        $this->assertSame('acme', ProjectBrief::load($this->dir.'/project.json')['integrations']['gumlet_subdomain']);
    }

    public function test_reintake_keeps_created_at(): void
    {
        $saved = ProjectBrief::defaults('acme');
        $saved['created_at'] = '2026-01-01T00:00:00Z';
        ProjectBrief::save($this->dir.'/project.json', $saved);

        $this->runIntake()->assertExitCode(0);

        $this->assertSame('2026-01-01T00:00:00Z', ProjectBrief::load($this->dir.'/project.json')['created_at']);
    }

    public function test_fails_on_invalid_existing_file(): void
    {
        file_put_contents($this->dir.'/project.json', '{nope');

        $this->artisan('project:intake', ['--dir' => $this->dir])
            ->expectsOutputToContain('not valid JSON')
            ->assertExitCode(1);
    }
}
