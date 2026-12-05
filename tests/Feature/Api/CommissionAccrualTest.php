<?php

namespace Tests\Feature\Api;

use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Комиссия службы: процент задаётся водителю индивидуально или
 * берётся общий из настроек; суммы фиксируются снимком в заказе
 * при завершении и не пересчитываются при смене процента.
 */
class CommissionAccrualTest extends TestCase
{
    use RefreshDatabase;

    public function test_individual_commission_is_snapshotted_on_completion(): void
    {
        $driver = User::factory()->create([
            'role' => 'driving',
            'commission_percent' => 10,
        ]);
        $order = Order::factory()->create([
            'driver_id' => $driver->id,
            'status' => Order::STATUS_IN_PROGRESS,
            'price' => 25.00,
        ]);

        $order->update(['status' => Order::STATUS_COMPLETED]);

        $fresh = $order->fresh();
        $this->assertSame('10.00', (string) $fresh->commission_percent);
        $this->assertSame('2.50', (string) $fresh->commission_amount);
        $this->assertSame('22.50', (string) $fresh->driver_earning);

        // Смена процента задним числом итоги не трогает.
        $driver->update(['commission_percent' => 50]);
        $order->update(['price' => 25.00]);
        $this->assertSame('22.50', (string) $order->fresh()->driver_earning);
    }

    public function test_default_commission_from_settings_applies_when_no_individual(): void
    {
        Setting::set('default_commission_percent', '15');

        $driver = User::factory()->create(['role' => 'driving', 'commission_percent' => null]);
        $order = Order::factory()->create([
            'driver_id' => $driver->id,
            'status' => Order::STATUS_IN_PROGRESS,
            'price' => 20.00,
        ]);

        $order->update(['status' => Order::STATUS_COMPLETED]);

        $fresh = $order->fresh();
        $this->assertSame('3.00', (string) $fresh->commission_amount);
        $this->assertSame('17.00', (string) $fresh->driver_earning);
    }

    public function test_price_set_after_completion_still_accrues(): void
    {
        $driver = User::factory()->create(['role' => 'driving', 'commission_percent' => 20]);
        $order = Order::factory()->create([
            'driver_id' => $driver->id,
            'status' => Order::STATUS_COMPLETED,
            'price' => null,
        ]);

        $this->assertNull($order->fresh()->driver_earning);

        $order->update(['price' => 30.00]);

        $fresh = $order->fresh();
        $this->assertSame('6.00', (string) $fresh->commission_amount);
        $this->assertSame('24.00', (string) $fresh->driver_earning);
    }

    public function test_driver_earnings_endpoint_returns_totals(): void
    {
        $driver = User::factory()->create(['role' => 'driving', 'commission_percent' => 10]);
        Order::factory()->create([
            'driver_id' => $driver->id,
            'status' => Order::STATUS_IN_PROGRESS,
            'price' => 25.00,
        ])->update(['status' => Order::STATUS_COMPLETED]);

        $token = auth('api')->login($driver);

        $response = $this->getJson('/api/v1/driver/earnings', [
            'Authorization' => 'Bearer ' . $token,
        ]);

        $response->assertOk()
            ->assertJsonPath('today.orders', 1)
            ->assertJsonPath('today.earning', 22.5)
            ->assertJsonPath('commission_percent', 10.0);
    }

    public function test_device_token_registration_and_removal(): void
    {
        $user = User::factory()->create();
        $token = auth('api')->login($user);
        $headers = ['Authorization' => 'Bearer ' . $token];

        $this->postJson('/api/v1/device-tokens', [
            'token' => 'fcm-token-123',
            'platform' => 'android',
            'app' => 'driver',
        ], $headers)->assertOk()->assertJson(['status' => true]);

        $this->assertDatabaseHas('device_tokens', [
            'user_id' => $user->id,
            'token' => 'fcm-token-123',
            'app' => 'driver',
        ]);

        $this->deleteJson('/api/v1/device-tokens', [
            'token' => 'fcm-token-123',
        ], $headers)->assertOk();

        $this->assertDatabaseMissing('device_tokens', ['token' => 'fcm-token-123']);
    }
}
