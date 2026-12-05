<?php

namespace App\Listeners;

use App\Events\OrderCreated;
use App\Services\TelegramService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;

class SendTelegramOrderNotification implements ShouldQueue
{
    protected $telegram;

    public function __construct(TelegramService $telegram)
    {
        $this->telegram = $telegram;
    }

    public function handle(OrderCreated $event)
    {
        try {
            // Заказ берём из события, а не «последний созданный»:
            // раньше при параллельных заказах и при любых событиях
            // обновления уведомление уходило про чужой заказ.
            // Событие без заказа - сигнал обновления панели, не создание.
            $order = $event->order;

            if (!$order) {
                return;
            }

            // Уведомляем только о свободном новом заказе без водителя.
            if ($order->driver_id !== null) {
                return;
            }

            // Отправляем сообщение
            $message = "🚕 <b>НОВЫЙ ЗАКАЗ!</b>\n\n";
            $message .= "👤 Клиент: {$order->client_first_name} {$order->client_last_name}\n";
            $message .= "📱 Телефон: {$order->client_phone}\n";
            $message .= "📍 Откуда: {$order->from_address}\n";
            $message .= "🏁 Куда: {$order->to_address}\n";
            $message .= "🆔 ID заказа: #{$order->id}\n";
            $message .= "📅 Дата: " . now()->format('d.m.Y H:i');

            $this->telegram->sendMessage($message);
            
        } catch (\Exception $e) {
            // Логируем ошибку, но не даем упасть созданию заказа
            Log::error('Ошибка в Telegram уведомлении: ' . $e->getMessage());
        }
    }
}