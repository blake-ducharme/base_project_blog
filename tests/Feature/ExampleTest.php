<?php

namespace Tests\Feature;

use Database\Seeders\HomePageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_seeded_homepage_renders(): void
    {
        $this->withoutVite();
        $this->seed(HomePageSeeder::class);

        $this->get('/')->assertOk()->assertSee('Home');
    }
}
