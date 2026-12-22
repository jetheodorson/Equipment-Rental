<?php

namespace Tests\Feature;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Tests\TestCase;

class AuthenticationSecurityTest extends TestCase
{
    /**
     * Enable request forgery protection during automated testing.
     *
     * Override only Laravel's automatic testing exemption while
     * preserving the original middleware verification behavior.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertTrue(app()->environment('testing'));

        $this->app->bind(
            PreventRequestForgery::class,
            function ($app) {
                return new class(
                    $app,
                    $app->make('encrypter')
                ) extends PreventRequestForgery {
                    protected function runningUnitTests(): bool
                    {
                        return false;
                    }
                };
            }
        );
    }

    /**
     * Verify Sanctum provides the CSRF initialization endpoint.
     */
    public function test_sanctum_csrf_cookie_endpoint_is_available(): void
    {
        $response = $this->getJson('/sanctum/csrf-cookie');

        $response->assertNoContent();
        $response->assertCookie('XSRF-TOKEN');
        $response->assertCookie(config('session.cookie'));
    }

    /**
     * Verify login rejects requests without a CSRF token
     * when no trusted same-origin header is supplied.
     */
    public function test_login_rejects_missing_csrf_token(): void
    {
        $response = $this->postJson('/api/login', []);

        $response->assertStatus(419);

        $response->assertExactJson([
            'error' => 'CSRF token mismatch.',
        ]);

        $response->assertExactJson([
            'error' => 'CSRF token mismatch.',
        ]);

        $this->assertGuest('web');
    }

    /**
     * Verify login rejects an incorrect CSRF token.
     */
    public function test_login_rejects_invalid_csrf_token(): void
    {
        $response = $this->withHeader(
            'X-CSRF-TOKEN',
            'invalid-csrf-token'
        )->postJson('/api/login', []);

        $response->assertStatus(419);

        $response->assertExactJson([
            'error' => 'CSRF token mismatch.',
        ]);

        $this->assertGuest('web');
    }

    /**
     * Verify malformed encrypted CSRF headers are rejected.
     */
    public function test_login_rejects_malformed_xsrf_header(): void
    {
        $response = $this->withHeader(
            'X-XSRF-TOKEN',
            'invalid-encrypted-token'
        )->postJson('/api/login', []);

        $response->assertStatus(419);

        $response->assertExactJson([
            'error' => 'CSRF token mismatch.',
        ]);

        $this->assertGuest('web');
    }

    /**
     * Verify logout rejects requests without CSRF protection.
     */
    public function test_logout_rejects_missing_csrf_token(): void
    {
        $response = $this->postJson('/api/logout');

        $response->assertStatus(419);

        $response->assertExactJson([
            'error' => 'CSRF token mismatch.',
        ]);
    }

    /**
     * Verify logout rejects incorrect CSRF tokens.
     */
    public function test_logout_rejects_invalid_csrf_token(): void
    {
        $response = $this->withHeader(
            'X-CSRF-TOKEN',
            'incorrect-token'
        )->postJson('/api/logout');

        $response->assertStatus(419);

        $response->assertExactJson([
            'error' => 'CSRF token mismatch.',
        ]);
    }

    /**
     * Verify a matching session token allows the request
     * to reach login credential validation.
     */
    public function test_valid_csrf_token_allows_login_validation(): void
    {
        $token = bin2hex(random_bytes(20));

        $response = $this->withSession([
            '_token' => $token,
        ])->withHeader(
            'X-CSRF-TOKEN',
            $token
        )->postJson('/api/login', []);

        $response->assertStatus(400);

        $response->assertExactJson([
            'error' => 'A valid email address and password are required',
        ]);

        $this->assertGuest('web');
    }

    /**
     * Verify a matching CSRF token permits logout.
     */
    public function test_valid_csrf_token_allows_logout(): void
    {
        $token = bin2hex(random_bytes(20));

        $response = $this->withSession([
            '_token' => $token,
        ])->withHeader(
            'X-CSRF-TOKEN',
            $token
        )->postJson('/api/logout');

        $response->assertOk();

        $response->assertExactJson([
            'message' => 'Logged out successfully',
        ]);

        $this->assertGuest('web');
    }

    /**
     * Verify read-only session retrieval does not require a CSRF token.
     */
    public function test_session_retrieval_does_not_require_csrf_token(): void
    {
        $response = $this->getJson('/api/session');

        $response->assertOk();

        $response->assertExactJson([
            'loggedIn' => false,
            'user' => null,
        ]);
    }

    /**
     * Retrieve the actual encrypted cookies issued by Sanctum.
     *
     * @return array{session: string, xsrf: string}
     */
    private function initializeSanctumCookies(): array
    {
        $response = $this->getJson('/sanctum/csrf-cookie');

        $response->assertNoContent();

        $sessionCookie = $response->getCookie(
            config('session.cookie'),
            false
        );

        $xsrfCookie = $response->getCookie('XSRF-TOKEN', false);

        $this->assertNotNull($sessionCookie);
        $this->assertNotNull($xsrfCookie);

        $sessionValue = $sessionCookie->getValue();
        $xsrfValue = $xsrfCookie->getValue();

        $this->assertNotEmpty($sessionValue);
        $this->assertNotEmpty($xsrfValue);

        // Require subsequent requests to restore their session from cookies.
        $session = app('session.store');

        $session->flush();
        $session->setId(null);

        return [
            'session' => $sessionValue,
            'xsrf' => $xsrfValue,
        ];
    }

    /**
     * Verify Sanctum-issued cookies and the encrypted XSRF header
     * allow requests to reach login credential validation.
     */
    public function test_sanctum_cookie_allows_login_validation(): void
    {
        $cookies = $this->initializeSanctumCookies();

        $response = $this->withCredentials()
            ->withUnencryptedCookie(
                config('session.cookie'),
                $cookies['session']
            )
            ->withUnencryptedCookie('XSRF-TOKEN', $cookies['xsrf'])
            ->withHeader('X-XSRF-TOKEN', $cookies['xsrf'])
            ->postJson('/api/login', []);

        $response->assertStatus(400);

        $response->assertExactJson([
            'error' => 'A valid email address and password are required',
        ]);

        $this->assertGuest('web');
    }

    /**
     * Verify Sanctum-issued cookies permit a protected logout request.
     */
    public function test_sanctum_cookie_allows_logout(): void
    {
        $cookies = $this->initializeSanctumCookies();

        $response = $this->withCredentials()
            ->withUnencryptedCookie(
                config('session.cookie'),
                $cookies['session']
            )
            ->withUnencryptedCookie('XSRF-TOKEN', $cookies['xsrf'])
            ->withHeader('X-XSRF-TOKEN', $cookies['xsrf'])
            ->postJson('/api/logout');

        $response->assertOk();

        $response->assertExactJson([
            'message' => 'Logged out successfully',
        ]);

        $this->assertGuest('web');
    }

    /**
     * Verify cookies alone cannot satisfy CSRF validation when
     * no trusted same-origin header is present.
     */
    public function test_sanctum_cookie_without_xsrf_header_is_rejected(): void
    {
        $cookies = $this->initializeSanctumCookies();

        $response = $this->withCredentials()
            ->withUnencryptedCookie(
                config('session.cookie'),
                $cookies['session']
            )
            ->withUnencryptedCookie('XSRF-TOKEN', $cookies['xsrf'])
            ->postJson('/api/login', []);

        $response->assertStatus(419);

        $response->assertExactJson([
            'error' => 'CSRF token mismatch.',
        ]);

        $this->assertGuest('web');
    }

    /**
     * Verify an encrypted XSRF token cannot authorize a request
     * belonging to a different session.
     */
    public function test_xsrf_token_from_another_session_is_rejected(): void
    {
        $firstSession = $this->initializeSanctumCookies();
        $secondSession = $this->initializeSanctumCookies();

        $response = $this->withCredentials()
            ->withUnencryptedCookie(
                config('session.cookie'),
                $secondSession['session']
            )
            ->withUnencryptedCookie(
                'XSRF-TOKEN',
                $firstSession['xsrf']
            )
            ->withHeader('X-XSRF-TOKEN', $firstSession['xsrf'])
            ->postJson('/api/login', []);

        $response->assertStatus(419);

        $response->assertExactJson([
            'error' => 'CSRF token mismatch.',
        ]);

        $this->assertGuest('web');
    }

    /**
     * Verify the trusted localhost React origin receives
     * credentialed cross-origin response headers.
     */
    public function test_cors_allows_trusted_localhost_origin(): void
    {
        $origin = 'http://localhost:5173';

        $response = $this->withHeader('Origin', $origin)
            ->getJson('/api/session');

        $response->assertOk();

        $response->assertHeader(
            'Access-Control-Allow-Origin',
            $origin
        );

        $response->assertHeader(
            'Access-Control-Allow-Credentials',
            'true'
        );
    }

    /**
     * Verify the trusted loopback React origin is supported.
     */
    public function test_cors_allows_trusted_loopback_origin(): void
    {
        $origin = 'http://127.0.0.1:5173';

        $response = $this->withHeader('Origin', $origin)
            ->getJson('/api/session');

        $response->assertOk();

        $response->assertHeader(
            'Access-Control-Allow-Origin',
            $origin
        );

        $response->assertHeader(
            'Access-Control-Allow-Credentials',
            'true'
        );
    }

    /**
     * Verify untrusted origins receive no cross-origin permission.
     */
    public function test_cors_rejects_untrusted_origin(): void
    {
        $response = $this->withHeader(
            'Origin',
            'https://untrusted.example'
        )->getJson('/api/session');

        $response->assertHeaderMissing(
            'Access-Control-Allow-Origin'
        );
    }

    /**
     * Verify an unapproved frontend port is not trusted.
     */
    public function test_cors_rejects_untrusted_localhost_port(): void
    {
        $response = $this->withHeader(
            'Origin',
            'http://localhost:9999'
        )->getJson('/api/session');

        $response->assertHeaderMissing(
            'Access-Control-Allow-Origin'
        );
    }

    /**
     * Verify trusted origins can initialize Sanctum CSRF cookies.
     */
    public function test_cors_allows_trusted_sanctum_initialization(): void
    {
        $origin = 'http://localhost:5173';

        $response = $this->withHeader('Origin', $origin)
            ->getJson('/sanctum/csrf-cookie');

        $response->assertNoContent();

        $response->assertHeader(
            'Access-Control-Allow-Origin',
            $origin
        );

        $response->assertHeader(
            'Access-Control-Allow-Credentials',
            'true'
        );

        $response->assertCookie('XSRF-TOKEN');
        $response->assertCookie(config('session.cookie'));
    }

    /**
     * Verify untrusted origins cannot obtain cross-origin
     * permission for Sanctum CSRF initialization.
     */
    public function test_cors_rejects_untrusted_sanctum_origin(): void
    {
        $response = $this->withHeader(
            'Origin',
            'https://untrusted.example'
        )->getJson('/sanctum/csrf-cookie');

        $response->assertHeaderMissing(
            'Access-Control-Allow-Origin'
        );
    }

    /**
     * Verify trusted login preflight requests advertise the
     * required HTTP methods and authentication headers.
     */
    public function test_cors_allows_trusted_login_preflight(): void
    {
        $origin = 'http://localhost:5173';

        $response = $this->withHeaders([
            'Origin' => $origin,
            'Access-Control-Request-Method' => 'POST',
            'Access-Control-Request-Headers' =>
                'Content-Type, X-XSRF-TOKEN',
        ])->options('/api/login');

        $response->assertNoContent();

        $response->assertHeader(
            'Access-Control-Allow-Origin',
            $origin
        );

        $response->assertHeader(
            'Access-Control-Allow-Credentials',
            'true'
        );

        $methods = $response->headers->get(
            'Access-Control-Allow-Methods',
            ''
        );

        $headers = strtolower($response->headers->get(
            'Access-Control-Allow-Headers',
            ''
        ));

        $this->assertStringContainsString('POST', $methods);

        $this->assertStringContainsString(
            'content-type',
            $headers
        );

        $this->assertStringContainsString(
            'x-xsrf-token',
            $headers
        );
    }

    /**
     * Verify untrusted preflight requests receive no
     * cross-origin access permission.
     */
    public function test_cors_rejects_untrusted_login_preflight(): void
    {
        $response = $this->withHeaders([
            'Origin' => 'https://untrusted.example',
            'Access-Control-Request-Method' => 'POST',
            'Access-Control-Request-Headers' =>
                'Content-Type, X-XSRF-TOKEN',
        ])->options('/api/login');

        $response->assertHeaderMissing(
            'Access-Control-Allow-Origin'
        );
    }

    /**
     * Verify credentialed CORS responses never permit wildcard origins.
     */
    public function test_cors_does_not_allow_wildcard_origins(): void
    {
        $this->assertNotContains(
            '*',
            config('cors.allowed_origins')
        );

        $this->assertSame(
            [],
            config('cors.allowed_origins_patterns')
        );

        $this->assertTrue(
            config('cors.supports_credentials')
        );
    }

    /**
     * Verify the Laravel session cookie uses its dedicated name.
     */
    public function test_session_cookie_uses_dedicated_application_name(): void
    {
        $response = $this->getJson('/sanctum/csrf-cookie');

        $response->assertNoContent();

        $response->assertCookie('equipment_rental_session');

        $response->assertCookieMissing('equipment.sid');

        $this->assertSame(
            'equipment_rental_session',
            config('session.cookie')
        );
    }

    /**
     * Verify JavaScript cannot directly access the session cookie.
     */
    public function test_session_cookie_is_http_only(): void
    {
        $response = $this->getJson('/sanctum/csrf-cookie');

        $cookie = $response->getCookie(
            config('session.cookie'),
            false
        );

        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());
    }

    /**
     * Verify the React frontend can read the CSRF cookie
     * for subsequent X-XSRF-TOKEN request headers.
     */
    public function test_xsrf_cookie_is_javascript_readable(): void
    {
        $response = $this->getJson('/sanctum/csrf-cookie');

        $cookie = $response->getCookie('XSRF-TOKEN', false);

        $this->assertNotNull($cookie);
        $this->assertFalse($cookie->isHttpOnly());
        $this->assertNotEmpty($cookie->getValue());
    }

    /**
     * Verify session and CSRF cookies enforce SameSite Lax.
     */
    public function test_authentication_cookies_use_same_site_lax(): void
    {
        $response = $this->getJson('/sanctum/csrf-cookie');

        foreach ([config('session.cookie'), 'XSRF-TOKEN'] as $name) {
            $cookie = $response->getCookie($name, false);

            $this->assertNotNull($cookie);
            $this->assertSame('lax', $cookie->getSameSite());
        }
    }

    /**
     * Verify authentication cookies remain compatible with
     * local HTTP development.
     */
    public function test_local_http_cookies_are_not_secure(): void
    {
        config(['session.secure' => false]);

        $response = $this->getJson(
            'http://localhost/sanctum/csrf-cookie'
        );

        $response->assertNoContent();

        foreach ([config('session.cookie'), 'XSRF-TOKEN'] as $name) {
            $cookie = $response->getCookie($name, false);

            $this->assertNotNull($cookie);
            $this->assertFalse($cookie->isSecure());
        }
    }

    /**
     * Verify HTTPS production configuration issues secure cookies.
     */
    public function test_https_configuration_issues_secure_cookies(): void
    {
        config(['session.secure' => true]);

        $response = $this->getJson(
            'https://localhost/sanctum/csrf-cookie'
        );

        $response->assertNoContent();

        foreach ([config('session.cookie'), 'XSRF-TOKEN'] as $name) {
            $cookie = $response->getCookie($name, false);

            $this->assertNotNull($cookie);
            $this->assertTrue($cookie->isSecure());
        }
    }

    /**
     * Verify authentication cookies use the root application path
     * and remain restricted to the originating host.
     */
    public function test_authentication_cookie_path_and_domain(): void
    {
        $response = $this->getJson('/sanctum/csrf-cookie');

        foreach ([config('session.cookie'), 'XSRF-TOKEN'] as $name) {
            $cookie = $response->getCookie($name, false);

            $this->assertNotNull($cookie);
            $this->assertSame('/', $cookie->getPath());
            $this->assertNull($cookie->getDomain());
        }
    }

    /**
     * Verify authentication cookies honor the configured lifetime.
     */
    public function test_authentication_cookie_expiration(): void
    {
        $this->freezeSecond();

        try {
            $lifetime = (int) config('session.lifetime');

            $this->assertSame(120, $lifetime);

            $expectedExpiration = now()
                ->addMinutes($lifetime)
                ->getTimestamp();

            $response = $this->getJson('/sanctum/csrf-cookie');

            foreach ([config('session.cookie'), 'XSRF-TOKEN'] as $name) {
                $cookie = $response->getCookie($name, false);

                $this->assertNotNull($cookie);

                $this->assertSame(
                    $expectedExpiration,
                    $cookie->getExpiresTime()
                );
            }
        } finally {
            $this->travelBack();
        }
    }

    /**
     * Verify the browser receives an encrypted session identifier.
     */
    public function test_session_cookie_value_is_encrypted(): void
    {
        $response = $this->getJson('/sanctum/csrf-cookie');

        $encryptedCookie = $response->getCookie(
            config('session.cookie'),
            false
        );

        $decryptedCookie = $response->getCookie(
            config('session.cookie')
        );

        $this->assertNotNull($encryptedCookie);
        $this->assertNotNull($decryptedCookie);

        $this->assertNotEmpty($encryptedCookie->getValue());

        $this->assertNotSame(
            $decryptedCookie->getValue(),
            $encryptedCookie->getValue()
        );

        $this->assertSame(
            app('session.store')->getId(),
            $decryptedCookie->getValue()
        );
    }
}
