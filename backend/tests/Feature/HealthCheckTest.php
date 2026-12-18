<?php

namespace Tests\Feature;

use Tests\TestCase;

class HealthCheckTest extends TestCase
{
    /**
     * Verify that Laravel can successfully serve its root route.
     * This preserves the original Laravel application smoke test.
     */
    public function test_application_root_returns_successful_response(): void
    {
        $response = $this->get('/');

        $response->assertOk();
    }

    /**
     * Verify Laravel's built-in application health endpoint.
     * This confirms that the framework can successfully bootstrap
     * and process an HTTP request.
     */
    public function test_laravel_health_endpoint_is_operational(): void
    {
        $response = $this->get('/up');

        $response->assertOk();
    }

    /**
     * Verify the API health endpoint used by the React frontend.
     * Confirm that the endpoint returns a successful HTTP response
     * with the expected JSON content type.
     */
    public function test_api_health_endpoint_returns_json(): void
    {
        $response = $this->getJson('/api/health');

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/json');
    }

    /**
     * Protect the response structure expected by the React API client.
     * Changes to these fields should be coordinated with the frontend.
     */
    public function test_api_health_response_contains_expected_data(): void
    {
        $response = $this->getJson('/api/health');

        $response->assertOk()
            ->assertExactJson([
                'app' => 'Equipment Rental',
                'backend' => 'Laravel',
                'status' => 'up',
            ]);
    }
}