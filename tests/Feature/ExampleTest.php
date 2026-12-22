<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_the_api_health_endpoint_returns_successful_response(): void
    {
        $response = $this->getJson('/api/health');

        $response->assertOk();
    }
}
