<?php

namespace Tests\Feature\Project;

use A17\Twill\Facades\TwillAppSettings;
use App\Models\MenuLink;
use App\Models\Page;
use App\Project\ProjectBrief;
use Database\Seeders\HomePageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ProjectApplyTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/apply-'.uniqid();
        File::makeDirectory($this->dir);
        file_put_contents($this->dir.'/.env', implode("\n", [
            'REMOTE_USER=your-dreamhost-user',
            'REMOTE_HOST=your-domain.com',
            'REMOTE_PATH=/home/your-dreamhost-user/your-site',
            'GUMLET_ENABLED=false',
            'GUMLET_HOSTNAME=https://your-subdomain.gumlet.io',
            'GUMLET_ORIGIN_BASE_URL=https://your-production-host.com',
            '',
        ]));
        $this->app->useEnvironmentPath($this->dir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    /**
     * @param  (callable(array): array)|null  $tweak  edit the brief before saving (lists are replaced whole)
     */
    private function writeBrief(?callable $tweak = null): void
    {
        $brief = ProjectBrief::defaults('acme');
        $brief['identity']['client_name'] = 'Acme Co';
        $brief['identity']['site_name'] = 'Acme';
        $brief['identity']['tagline'] = 'We make things';
        $brief['hosting']['production_url'] = 'https://acme.com';
        $brief['hosting']['remote_user'] = 'acmeuser';
        $brief['hosting']['remote_host'] = 'acme.com';
        $brief['hosting']['remote_path'] = '/home/acmeuser/acme.com';
        $brief['scope']['pages'] = ['About Us', 'Contact', 'Home'];
        $brief['integrations']['gumlet_subdomain'] = 'acme';

        ProjectBrief::save($this->dir.'/project.json', $tweak ? $tweak($brief) : $brief);
    }

    private function apply(bool $force = false)
    {
        return $this->artisan('project:apply', array_filter([
            '--dir' => $this->dir,
            '--force' => $force,
        ]));
    }

    private function generalBlockContent(): array
    {
        return (array) TwillAppSettings::getGroupDataForSectionAndName('general', 'general')->fresh()->content;
    }

    public function test_warns_and_succeeds_without_project_json(): void
    {
        $this->apply()->expectsOutputToContain('No project.json')->assertExitCode(0);
    }

    public function test_fails_on_invalid_project_json(): void
    {
        file_put_contents($this->dir.'/project.json', '{"schema_version": 9}');

        $this->apply()->expectsOutputToContain('schema_version')->assertExitCode(1);
    }

    public function test_applies_settings_pages_menu_links_and_env(): void
    {
        $this->writeBrief();

        $this->apply()->assertExitCode(0);

        $content = $this->generalBlockContent();
        $this->assertSame('Acme', $content['site_name']);
        $this->assertSame('We make things', $content['tagline']);
        $this->assertArrayNotHasKey('meta_description', $content);
        $this->assertSame('Acme', settings('general', 'site_name'));

        $this->assertSame(2, Page::count(), 'Home must not be created by apply');
        $about = Page::query()->whereHas('slugs', fn ($q) => $q->where('slug', 'about-us'))->first();
        $this->assertNotNull($about);
        $this->assertTrue((bool) $about->published);
        $this->assertSame('About Us', $about->title);

        $this->assertSame(2, MenuLink::count());
        $link = MenuLink::query()->where('title', 'About Us')->first();
        $this->assertTrue((bool) $link->published);
        $this->assertSame([$about->id], $link->getRelated('page')->pluck('id')->all());

        $env = file_get_contents($this->dir.'/.env');
        $this->assertStringContainsString("REMOTE_USER=acmeuser\n", $env);
        $this->assertStringContainsString("REMOTE_HOST=acme.com\n", $env);
        $this->assertStringContainsString("REMOTE_PATH=/home/acmeuser/acme.com\n", $env);
        $this->assertStringContainsString("GUMLET_HOSTNAME=https://acme.gumlet.io\n", $env);
        $this->assertStringContainsString("GUMLET_ORIGIN_BASE_URL=https://acme.com\n", $env);
        $this->assertStringContainsString("GUMLET_ENABLED=false\n", $env);
    }

    public function test_tk_values_are_never_applied(): void
    {
        $this->writeBrief(function (array $brief) {
            $brief['identity']['tagline'] = 'tk';
            $brief['identity']['meta_description'] = 'Default meta description TK';
            $brief['hosting']['production_url'] = 'TK';
            $brief['hosting']['remote_user'] = 'TK';
            $brief['scope']['pages'] = ['TK', 'About Us'];
            $brief['integrations']['gumlet_subdomain'] = 'TK';

            return $brief;
        });

        $this->apply()
            ->expectsOutputToContain('(TK)')
            ->assertExitCode(0);

        $content = $this->generalBlockContent();
        $this->assertSame('Acme', $content['site_name']);
        $this->assertArrayNotHasKey('tagline', $content);
        $this->assertArrayNotHasKey('meta_description', $content);

        $this->assertSame(1, Page::count());
        $this->assertSame(1, MenuLink::count());

        $env = file_get_contents($this->dir.'/.env');
        $this->assertStringContainsString("REMOTE_USER=your-dreamhost-user\n", $env);
        $this->assertStringContainsString("REMOTE_HOST=acme.com\n", $env);
        $this->assertStringContainsString("GUMLET_HOSTNAME=https://your-subdomain.gumlet.io\n", $env);
        $this->assertStringContainsString("GUMLET_ORIGIN_BASE_URL=https://your-production-host.com\n", $env);
    }

    public function test_second_run_creates_no_duplicates(): void
    {
        $this->writeBrief();

        $this->apply()->assertExitCode(0);
        $this->apply()->expectsOutputToContain('Skipped')->assertExitCode(0);

        $this->assertSame(2, Page::count());
        $this->assertSame(2, MenuLink::count());
    }

    public function test_default_mode_keeps_cms_edits_and_force_overwrites(): void
    {
        $this->writeBrief();
        $this->apply()->assertExitCode(0);

        $block = TwillAppSettings::getGroupDataForSectionAndName('general', 'general');
        $block->content = array_merge((array) $block->content, ['site_name' => 'Edited In CMS']);
        $block->save();
        file_put_contents($this->dir.'/.env', str_replace('REMOTE_USER=acmeuser', 'REMOTE_USER=someoneelse', file_get_contents($this->dir.'/.env')));

        $this->apply()->assertExitCode(0);
        $this->assertSame('Edited In CMS', $this->generalBlockContent()['site_name']);
        $this->assertStringContainsString('REMOTE_USER=someoneelse', file_get_contents($this->dir.'/.env'));

        $this->apply(force: true)->assertExitCode(0);
        $this->assertSame('Acme', $this->generalBlockContent()['site_name']);
        $this->assertStringContainsString('REMOTE_USER=acmeuser', file_get_contents($this->dir.'/.env'));
    }

    public function test_existing_page_is_reused_and_gets_a_menu_link(): void
    {
        $this->writeBrief(function (array $brief) {
            $brief['scope']['pages'] = ['About Us'];

            return $brief;
        });
        $this->seed(HomePageSeeder::class);
        app(\App\Repositories\PageRepository::class)->create([
            'published' => false,
            'languages' => [['value' => 'en', 'published' => true]],
            'title' => ['en' => 'About Us'],
        ]);

        $this->apply()->assertExitCode(0);

        $this->assertSame(2, Page::count());
        $this->assertSame(1, MenuLink::count());
    }

    public function test_created_pages_render_on_the_front_end(): void
    {
        $this->withoutVite();
        $this->seed(HomePageSeeder::class);
        $this->writeBrief();

        $this->apply()->assertExitCode(0);

        $this->get('/about-us')->assertOk()->assertSee('About Us');
        $this->get('/')->assertOk()->assertSee('About Us');
    }
}
