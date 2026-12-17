<?php

namespace Tests\Feature;

use Tests\TestCase;

class MarketingPagesTest extends TestCase
{
    public function test_public_marketing_pages_render_navigation_without_a_dark_theme_control(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Organize your tasks.')
            ->assertDontSee('Choose appearance')
            ->assertSee('images/brand/orbitasks-full.svg', false)
            ->assertSee(route('features'))
            ->assertSee(route('about'));

        $this->get(route('features'))
            ->assertOk()
            ->assertSee('A flexible workspace for the work ahead')
            ->assertSee(route('register'));

        $this->get(route('about'))
            ->assertOk()
            ->assertSee('Good work starts with a clear next step.')
            ->assertSee(route('register'));
    }
}
