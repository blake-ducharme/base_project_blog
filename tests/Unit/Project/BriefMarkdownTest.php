<?php

namespace Tests\Unit\Project;

use App\Project\BriefMarkdown;
use App\Project\ProjectBrief;
use PHPUnit\Framework\TestCase;

class BriefMarkdownTest extends TestCase
{
    public function test_renders_filled_brief(): void
    {
        $brief = ProjectBrief::defaults('acme');
        $brief['created_at'] = '2026-12-08T10:00:00Z';
        $brief['identity']['client_name'] = 'Acme Co';
        $brief['hosting']['production_url'] = 'https://acme.com';
        $brief['scope']['modules'] = ['Posts', 'Team'];
        $brief['scope']['notes'] = "Launch in March.\nNeeds Spanish later.";
        $brief['contacts']['contact_email'] = 'jo@acme.com';

        $md = BriefMarkdown::render($brief);

        $this->assertStringStartsWith("# Acme Co — project brief\n", $md);
        $this->assertStringContainsString('- **Site name:** Acme', $md);
        $this->assertStringContainsString('- **Production URL:** https://acme.com', $md);
        $this->assertStringContainsString("- About\n- Contact\n", $md);
        $this->assertStringContainsString("- [ ] Posts\n- [ ] Team\n", $md);
        $this->assertStringContainsString("Launch in March.\nNeeds Spanish later.", $md);
        $this->assertStringContainsString('- **Email:** jo@acme.com', $md);
        $this->assertStringContainsString('- **Tagline:** —', $md);
        $this->assertStringContainsString('_Created 2026-12-08T10:00:00Z_', $md);
        $this->assertStringEndsWith("\n", $md);
    }

    public function test_renders_empty_lists(): void
    {
        $brief = ProjectBrief::defaults('acme');
        $brief['scope']['pages'] = [];

        $md = BriefMarkdown::render($brief);

        $this->assertStringContainsString("### Pages\n\n- None\n", $md);
        $this->assertStringContainsString("### Modules to build\n\n- None\n", $md);
    }
}
