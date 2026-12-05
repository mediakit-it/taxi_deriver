<?php

namespace App\Http\Controllers\api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\Request;

/**
 * Заработок водителя для экрана «Заработок» в водительском
 * приложении: итоги за сегодня и за месяц + последние завершённые
 * заказы с начисленным заработком (цена минус комиссия службы;
 * комиссия фиксируется снимком в заказе при завершении).
 */
class DriverEarningsController extends Controller
{
    public function index(Request $request)
    {
        $driver = $request->user();

        $base = Order::query()
            ->where('driver_id', $driver->id)
            ->where('status', Order::STATUS_COMPLETED);

        $today = (clone $base)->whereDate('updated_at', today());
        $month = (clone $base)->where('updated_at', '>=', now()->startOfMonth());

        $orders = (clone $base)
            ->latest('updated_at')
            ->limit(50)
            ->get(['id', 'from_address', 'to_address', 'price', 'commission_percent', 'commission_amount', 'driver_earning', 'updated_at'])
            ->map(fn (Order $order) => [
                'id' => $order->id,
                'from_address' => $order->from_address,
                'to_address' => $order->to_address,
                'price' => $order->price,
                'commission_percent' => $order->commission_percent,
                'commission_amount' => $order->commission_amount,
                'driver_earning' => $order->driver_earning,
                'completed_at' => $order->updated_at,
            ]);

        return response()->json([
            'status' => true,
            'commission_percent' => $driver->effectiveCommissionPercent(),
            'today' => [
                'orders' => (clone $today)->count(),
                'revenue' => (clone $today)->sum('price'),
                'earning' => (clone $today)->sum('driver_earning'),
            ],
            'month' => [
                'orders' => (clone $month)->count(),
                'revenue' => (clone $month)->sum('price'),
                'earning' => (clone $month)->sum('driver_earning'),
            ],
            'orders' => $orders,
        ]);
    }
}
