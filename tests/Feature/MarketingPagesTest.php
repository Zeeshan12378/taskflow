<?php

namespace Tests\Feature;

use Tests\TestCase;

class MarketingPagesTest extends TestCase
{
    public function test_public_marketing_pages_render_navigation_without_a_dark_theme_control(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Every task,')
            ->assertDontSee('Choose appearance')
            ->assertSee('images/brand/orbitasks-full.svg', false)
            ->assertSee(route('features'))
            ->assertSee(route('about'))
            ->assertSee(route('ai'))
            ->assertSee('AI that does');

        $this->get(route('features'))
            ->assertOk()
            ->assertSee('A flexible workspace for the work ahead')
            ->assertSee(route('register'));

        $this->get(route('ai'))
            ->assertOk()
            ->assertSee('In development')
            ->assertSee('Break it down')
            ->assertSee(route('register'));

        $this->get(route('about'))
            ->assertOk()
            ->assertSee('Good work starts with a clear next step.')
            ->assertSee(route('register'));
    }
}
