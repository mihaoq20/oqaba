<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * OI-11 — SecurityHeadersMiddleware verification.
 *
 * Asserts that the standard security headers are present on every HTTP
 * response (both web and API routes).
 */
class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_security_headers_present_on_web_routes(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertSame('DENY', $response->headers->get('X-Frame-Options'));
        $this->assertSame('strict-origin-when-cross-origin', $response->headers->get('Referrer-Policy'));
        $this->assertSame('0', $response->headers->get('X-XSS-Protection'));
        $this->assertNotNull($response->headers->get('Permissions-Policy'));
    }

    public function test_security_headers_present_on_api_routes(): void
    {
        // Hit an unauthenticated API route (register) to confirm headers propagate.
        $response = $this->getJson('/api/v1/auth/register');

        // The response will be 405 (POST only) but headers should still be present.
        $this->assertNotEquals(404, $response->status());
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertSame('DENY', $response->headers->get('X-Frame-Options'));
        $this->assertSame('strict-origin-when-cross-origin', $response->headers->get('Referrer-Policy'));
    }

    public function test_hsts_header_absent_in_local_environment(): void
    {
        // HSTS should NOT be set in non-production environments (avoids locking dev into HTTPS).
        $response = $this->get('/');

        $this->assertNull($response->headers->get('Strict-Transport-Security'));
    }
}