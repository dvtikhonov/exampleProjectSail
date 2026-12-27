<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_health_endpoint_is_available(): void
    {
        $response = $this->get('/up');

        $response->assertOk();
    }

    public function test_spa_home_is_public(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('spa-app', false);
    }

    public function test_api_health_is_public(): void
    {
        $response = $this->getJson('/api/health');

        $response->assertOk();
        $response->assertJson([
            'status' => 'ok',
            'service' => 'service-k',
        ]);
    }
}
