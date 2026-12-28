<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Http;

final class EquipmentCheckoutSecurityTest extends EquipmentCheckoutTestCase
{
    public function test_guests_inactive_accounts_and_borrowers_cannot_read_or_write(): void
    {
        $inactive = User::factory()->create(['role' => 'department_lead', 'is_active' => false]);
        foreach ([[null, 401], [$inactive, 401], [$this->borrower, 403]] as [$user, $status]) {
            $user ? $this->actingAs($user, 'web') : $this->actingAsGuest('web');
            $this->checkoutOptions()->assertStatus($status)->assertJsonMissingPath('borrowers');
            if ($user) {
                $this->actingAs($user, 'web');
            }
            $this->postJson(self::CHECKOUT, $this->payload)->assertStatus($status);
        }
        $this->assertNoCheckout();
    }

    public function test_session_csrf_tokens_are_required_even_for_staff(): void
    {
        $this->app->bind(PreventRequestForgery::class, static function ($app) {
            return new class($app, $app->make('encrypter')) extends PreventRequestForgery {
                protected function runningUnitTests(): bool
                {
                    return false;
                }
            };
        });

        foreach ([[], ['X-CSRF-TOKEN' => 'bad'], ['X-XSRF-TOKEN' => 'bad']] as $headers) {
            $this->postJson(self::CHECKOUT, $this->payload, $headers)->assertStatus(419)
                ->assertExactJson(['error' => 'CSRF token mismatch.']);
        }
        $this->assertNoCheckout();
        $token = bin2hex(random_bytes(20));
        $this->withSession(['_token' => $token])
            ->postJson(self::CHECKOUT, $this->payload, ['X-CSRF-TOKEN' => $token])->assertOk();
        Http::assertNothingSent();
    }

    public function test_only_bodyless_reads_and_json_writes_are_accepted(): void
    {
        $this->get(self::OPTIONS.'?all=1')->assertStatus(400);
        $this->call('GET', self::OPTIONS, [], [], [], [], '[]')->assertStatus(400)
            ->assertExactJson(['error' => 'Unexpected request body.']);
        $this->postJson(self::CHECKOUT.'?force=1', $this->payload)->assertStatus(400);
        $this->postJson(self::OPTIONS, [], ['X-HTTP-Method-Override' => 'GET'])->assertStatus(405);
        $this->call('POST', self::CHECKOUT, [], [], [], ['CONTENT_TYPE' => 'application/json'], '{"bad":')
            ->assertStatus(400)->assertExactJson(['error' => 'Invalid JSON request.']);
        $this->call('POST', self::CHECKOUT, [], [], [], ['CONTENT_TYPE' => 'text/plain'], '{}')
            ->assertStatus(415)->assertExactJson(['error' => 'Unsupported content type.']);
        $this->assertNoCheckout();
    }
}
