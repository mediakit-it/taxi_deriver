<?php

namespace Tests\Feature\Api;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Гарды легаси-эндпоинтов заказов (аудит 04.12.2026, H1): роли,
 * владельцы и допустимые переходы статусов.
 */
class LegacyOrderGuardsTest extends TestCase
{
    use RefreshDatabase;

    private function driver(): User
    {
        return User::factory()->create(['role' => User::ROLE_DRIVER]);
    }

    public function test_client_cannot_accept_order(): void
    {
        $client = User::factory()->create(['role' => User::ROLE_USER]);
        $order = Order::factory()->create(['status' => Order::STATUS_SEARCHING, 'driver_id' => null]);

        $this->actingAs($client, 'api')
            ->postJson('/api/orders/acceptOrderByDriver', ['orderId' => $order->id])
            ->assertForbidden();

        $this->assertNull($order->refresh()->driver_id);
    }

    public function test_driver_accepts_free_order_and_second_driver_cannot(): void
    {
        $driver = $this->driver();
        $other = $this->driver();
        $order = Order::factory()->create(['status' => Order::STATUS_SEARCHING, 'driver_id' => null]);

        $this->actingAs($driver, 'api')
            ->postJson('/api/orders/acceptOrderByDriver', ['orderId' => $order->id])
            ->assertOk()
            ->assertJson(['status' => true]);

        $this->assertSame($driver->id, (int) $order->refresh()->driver_id);
        $this->assertSame(Order::STATUS_ASSIGNED, $order->status);

        $this->actingAs($other, 'api')
            ->postJson('/api/orders/acceptOrderByDriver', ['orderId' => $order->id])
            ->assertOk()
            ->assertJson(['status' => false]);

        $this->assertSame($driver->id, (int) $order->refresh()->driver_id);
    }

    public function test_driver_cannot_resurrect_completed_order(): void
    {
        $driver = $this->driver();
        $order = Order::factory()->create(['status' => Order::STATUS_COMPLETED, 'driver_id' => null]);

        $this->actingAs($driver, 'api')
            ->postJson('/api/orders/acceptOrderByDriver', ['orderId' => $order->id])
            ->assertOk()
            ->assertJson(['status' => false]);

        $order->refresh();
        $this->assertSame(Order::STATUS_COMPLETED, $order->status);
        $this->assertNull($order->driver_id);
    }

    public function test_only_assigned_driver_can_close_driving(): void
    {
        $driver = $this->driver();
        $stranger = $this->driver();
        $order = Order::factory()->create(['status' => Order::STATUS_IN_PROGRESS, 'driver_id' => $driver->id]);

        $this->actingAs($stranger, 'api')
            ->postJson('/api/orders/close', ['orderId' => $order->id, 'zakaz' => 'completed', 'time' => 600])
            ->assertForbidden();

        // Произвольная строка статуса запрещена.
        $this->actingAs($driver, 'api')
            ->postJson('/api/orders/close', ['orderId' => $order->id, 'zakaz' => 'searching', 'time' => 600])
            ->assertStatus(422);

        $this->actingAs($driver, 'api')
            ->postJson('/api/orders/close', ['orderId' => $order->id, 'zakaz' => 'completed', 'time' => 600])
            ->assertOk()
            ->assertJson(['status' => true]);

        $this->assertSame(Order::STATUS_COMPLETED, $order->refresh()->status);
    }

    public function test_only_assigned_driver_can_set_price(): void
    {
        $driver = $this->driver();
        $stranger = $this->driver();
        $order = Order::factory()->create(['status' => Order::STATUS_COMPLETED, 'driver_id' => $driver->id, 'price' => null]);

        $this->actingAs($stranger, 'api')
            ->postJson('/api/orders/closePrice', ['orderId' => $order->id, 'price' => 999])
            ->assertForbidden();

        $this->assertNull($order->refresh()->price);
    }

    public function test_driver_cancel_requires_assignment(): void
    {
        $driver = $this->driver();
        $stranger = $this->driver();
        $order = Order::factory()->create(['status' => Order::STATUS_ASSIGNED, 'driver_id' => $driver->id]);

        $this->actingAs($stranger, 'api')
            ->postJson('/api/orders/closeOrderUserDriving', ['orderId' => $order->id])
            ->assertForbidden();

        $this->actingAs($driver, 'api')
            ->postJson('/api/orders/closeOrderUserDriving', ['orderId' => $order->id])
            ->assertOk()
            ->assertJson(['status' => true]);

        $this->assertSame(Order::STATUS_CANCELED, $order->refresh()->status);
    }

    public function test_client_cannot_cancel_completed_order(): void
    {
        $client = User::factory()->create(['role' => User::ROLE_USER]);
        $order = Order::factory()->create([
            'status' => Order::STATUS_COMPLETED,
            'client_id' => $client->id,
        ]);

        $this->actingAs($client, 'api')
            ->postJson('/api/orders/closeOrderUser', ['orderId' => $order->id])
            ->assertOk()
            ->assertJson(['status' => false]);

        $this->assertSame(Order::STATUS_COMPLETED, $order->refresh()->status);
    }
}
