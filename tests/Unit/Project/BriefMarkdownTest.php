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
        $this->assertStringContainsString('- **Tagline:** TK', $md);
        $this->assertStringContainsString("## Still to come (TK)\n\n- Tagline\n- Default meta description\n", $md);
        $this->assertStringNotContainsString("- Client\n", $md);
        $this->assertStringNotContainsString("- Production URL\n", $md);
        $this->assertStringContainsString('_Created 2026-12-08T10:00:00Z_', $md);
        $this->assertStringEndsWith("\n", $md);
    }

    public function test_renders_empty_lists_as_tk(): void
    {
        $brief = ProjectBrief::defaults('acme');
        $brief['scope']['pages'] = [];
        $brief['scope']['modules'] = [];

        $md = BriefMarkdown::render($brief);

        $this->assertStringContainsString("### Pages\n\n- TK\n", $md);
        $this->assertStringContainsString("### Modules to build\n\n- [ ] TK\n", $md);
        $this->assertStringContainsString("- Pages to create\n", $md);
        $this->assertStringContainsString("- Modules to build\n", $md);
    }

    public function test_complete_brief_says_nothing_to_come(): void
    {
        $brief = ProjectBrief::defaults('acme');

        array_walk_recursive($brief, function (&$value) {
            if ($value === 'TK') {
                $value = 'Known';
            }
        });

        $this->assertStringContainsString("## Still to come (TK)\n\n- Nothing. The brief is complete.\n", BriefMarkdown::render($brief));
    }
}
