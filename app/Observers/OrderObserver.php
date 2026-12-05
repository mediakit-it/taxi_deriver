<?php

namespace App\Observers;

use App\Events\AdminAlert;
use App\Events\AdminOrdersChanged;
use App\Events\ClientOrderUpdated;
use App\Models\Order;
use App\Services\ClientNotificationService;
use App\Services\Push\FcmService;

class OrderObserver
{
    public function created(Order $order): void
    {
        // Диспетчеры видят новый заказ в админке сразу (сигнал админки).
        event(AdminAlert::newOrder($order));

        // Push водителям: realtime (Pusher) доходит только при открытом
        // приложении, push - и при закрытом. Назначенному водителю -
        // персонально, свободному заказу - всем, кто на линии.
        try {
            $fcm = app(FcmService::class);
            if ($fcm->configured()) {
                $data = ['type' => 'new_order', 'order_id' => (string) $order->id];
                $body = trim(($order->from_address ?? '') . ' → ' . ($order->to_address ?? ''));
                if (!empty($order->driver_id)) {
                    $driver = $order->driver;
                    if ($driver) {
                        $fcm->sendToUser($driver, 'Вам назначен заказ', $body, $data);
                    }
                } elseif ($order->source !== Order::SOURCE_CURB) {
                    $onlineDriverIds = \App\Models\DriverStatusPeriod::query()
                        ->open()
                        ->where('status', \App\Models\DriverStatusPeriod::STATUS_ONLINE)
                        ->pluck('user_id');
                    $fcm->sendToUsers($onlineDriverIds, 'Новый заказ', $body, $data);
                }
            }
        } catch (\Throwable $e) {
            \Log::warning('Order push failed', ['order_id' => $order->id, 'message' => $e->getMessage()]);
        }

        // Страница списка заказов перечитывает свой фрагмент.
        event(new AdminOrdersChanged($order));
    }

    public function updated(Order $order): void
    {
        // Список заказов в админке живёт без перезагрузки: сигнал на
        // каждое изменение того, что список показывает.
        if ($order->wasChanged(['status', 'driver_id', 'price'])) {
            event(new AdminOrdersChanged($order));
        }

        // Комиссия и заработок водителя фиксируются снимком при
        // завершении заказа (или при поздней установке цены, если цена
        // пришла уже после завершения): процент берётся на этот момент,
        // дальнейшие изменения процента итоги не пересчитывают.
        if (($order->wasChanged('status') || $order->wasChanged('price'))
            && $order->status === Order::STATUS_COMPLETED
            && $order->driver_earning === null
            && !empty($order->driver_id)
            && $order->price !== null
        ) {
            $driver = $order->driver;
            if ($driver) {
                $percent = $driver->effectiveCommissionPercent();
                $commission = round((float) $order->price * $percent / 100, 2);
                $order->forceFill([
                    'commission_percent' => $percent,
                    'commission_amount' => $commission,
                    'driver_earning' => round((float) $order->price - $commission, 2),
                ])->saveQuietly();
            }
        }

        if ($order->wasChanged('status')) {
            // Live signal for every status, so the app refreshes its
            // order list even for intermediate statuses that get no
            // notification feed entry.
            if (!empty($order->client_id)) {
                event(new ClientOrderUpdated($order));
            }

            app(ClientNotificationService::class)->notifyOrderStatusChanged($order);
        }
    }
}
