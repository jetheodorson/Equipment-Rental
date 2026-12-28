<?php

namespace Tests\Feature;

use App\Models\Equipment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

abstract class EquipmentCheckoutTestCase extends TestCase
{
    protected const OPTIONS = '/api/loans/checkout-options';
    protected const CHECKOUT = '/api/loans/checkout';

    protected User $staff;
    protected User $borrower;
    protected Equipment $item;
    protected array $payload;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        $this->resetIsolatedTestDatabase();
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        config(['auth_bridge.enabled' => false]);
        Http::preventStrayRequests();
        Http::fake();

        $this->staff = User::factory()->create(['role' => 'lab_staff']);
        $this->borrower = User::factory()->create(['name' => 'Sam', 'email' => 'b@example.com']);
        $this->item = Equipment::factory()->create(['name' => 'Camera', 'asset_tag' => 'CAM-02']);
        $this->payload = [
            'equipment_id' => $this->item->id,
            'borrower_id' => $this->borrower->id,
            'due_date' => DB::selectOne('SELECT CURDATE() + INTERVAL 14 DAY AS due')->due,
        ];
        $this->actingAs($this->staff, 'web');
    }

    protected function checkoutOptions(): TestResponse
    {
        return $this->call('GET', self::OPTIONS, [], [], [], ['HTTP_ACCEPT' => 'application/json'], '');
    }

    protected function assertNoCheckout(): void
    {
        $this->assertDatabaseCount('loans', 0);
        $this->assertSame('available', $this->item->fresh()->status);
        $this->assertSame(0, DB::transactionLevel());
        Http::assertNothingSent();
    }
}
