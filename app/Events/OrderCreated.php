<?php

namespace App\Events;

use App\Models\Order;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Queue\SerializesModels;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;

class OrderCreated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * Заказ передаётся только при настоящем создании заказа.
     * Остальные вызовы события - просто сигнал обновления панели
     * (без заказа), слушатели с данными заказа их игнорируют.
     */
    public function __construct(
        public ?Order $order = null
    ) {}

    public function broadcastOn()
    {
        return new PrivateChannel('admin.orders'); // приватный канал панели (аудит 04.12.2026, C2)
    }

    public function broadcastAs()
    {
        return 'OrderCreated';
    }
}
