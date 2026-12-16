<?php

namespace Tests\Feature;

use Tests\TestCase;

class TrustedProxyTest extends TestCase
{
    public function test_links_use_https_when_the_proxy_received_an_https_request(): void
    {
        $this->get('http://taskflow.test/', [
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-Port' => '443',
        ])
            ->assertOk()
            ->assertSee('https://taskflow.test/login', false)
            ->assertDontSee('http://taskflow.test', false);
    }

    public function test_a_forwarded_host_header_cannot_change_generated_links(): void
    {
        $this->get('http://taskflow.test/', ['X-Forwarded-Host' => 'evil.test'])
            ->assertOk()
            ->assertDontSee('evil.test', false);
    }
}
