<?php

namespace Tests\Feature\Api;

use App\Events\ClientDriverLocation;
use App\Events\ClientNotificationCreated;
use App\Events\ClientOrderUpdated;
use App\Events\MessageAdminSent;
use App\Events\MessageSent;
use App\Events\OrderCreated;
use App\Events\OrderSent;
use App\Events\OrderSentClose;
use App\Events\OrderSentNewDriving;
use App\Events\OrderStatusChanged;
use App\Events\UserOrderSent;
use App\Events\UserOrderUpdate;
use App\Models\ClientNotification;
use App\Models\Message;
use App\Models\Order;
use App\Models\User;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Аудит 04.12.2026, C2: события с персональными данными (заказ с
 * телефоном клиента, геолокация, переписка) вещаются только в
 * приватные каналы - подписка требует авторизации (routes/channels.php).
 */
class BroadcastPrivacyTest extends TestCase
{
    use RefreshDatabase;

    private function assertPrivate($event, string $expectedName): void
    {
        $channels = $event->broadcastOn();
        $channel = is_array($channels) ? $channels[0] : $channels;

        $this->assertInstanceOf(PrivateChannel::class, $channel);
        $this->assertSame('private-' . $expectedName, $channel->name);
    }

    public function test_personal_events_use_private_channels(): void
    {
        $client = User::factory()->create();
        $order = Order::factory()->create(['client_id' => $client->id]);
        $message = Message::create([
            'user_id' => $client->id,
            'type' => 'user',
            'message' => 'Тест',
            'is_active' => 0,
        ]);
        $notification = ClientNotification::create([
            'user_id' => $client->id,
            'type' => 'order_status',
            'title' => 'Тест',
            'body' => 'Тест',
            'order_id' => $order->id,
        ]);

        $this->assertPrivate(new OrderSent($order, $client->id), 'user.' . $client->id);
        $this->assertPrivate(new OrderSent($order, null, 'driving'), 'role.driving');
        $this->assertPrivate(new OrderSent($order), 'orders.general');
        $this->assertPrivate(new OrderSentClose($order, $client->id), 'role.driving');
        $this->assertPrivate(new OrderSentNewDriving('msg'), 'role.driving');
        $this->assertPrivate(new UserOrderSent($client->id), 'user.' . $client->id);
        $this->assertPrivate(new UserOrderUpdate($client->id, 'msg'), 'user.' . $client->id);
        $this->assertPrivate(new MessageSent($message), 'user.' . $client->id);
        $this->assertPrivate(new MessageAdminSent($message), 'admin');
        $this->assertPrivate(new OrderCreated(), 'admin.orders');
        $this->assertPrivate(new OrderStatusChanged($order), 'admin.orders');
        $this->assertPrivate(new ClientOrderUpdated($order), 'user.' . $client->id);
        $this->assertPrivate(new ClientNotificationCreated($notification), 'user.' . $client->id);
        $this->assertPrivate(new ClientDriverLocation($client->id, $order->id, 53.5, 30.2), 'user.' . $client->id);
    }
}
