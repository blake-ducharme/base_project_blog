<?php

namespace Tests\Feature;

use A17\Twill\Facades\TwillAppSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GeneralSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_settings_helper_reads_the_general_group(): void
    {
        TwillAppSettings::getGroupForName('general')->boot();
        $block = TwillAppSettings::getGroupDataForSectionAndName('general', 'general');
        $block->content = ['site_name' => 'Acme Site'];
        $block->save();

        $this->assertSame('Acme Site', settings('general', 'site_name'));
    }

    public function test_settings_helper_falls_back_to_default_when_blank(): void
    {
        TwillAppSettings::getGroupForName('general')->boot();

        $this->assertSame('Fallback', settings('general', 'tagline', 'Fallback'));
    }
}
