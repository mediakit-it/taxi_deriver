<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\Controller;
use App\Models\DriverStatusPeriod;
use App\Models\Order;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Финансовая отчётность диспетчерской: завершённые заказы, выручка,
 * комиссия службы и заработок водителей за период. Комиссия каждого
 * заказа зафиксирована снимком при завершении (процент водителя на
 * тот момент), поэтому отчёт не «плывёт» при смене процентов.
 */
class ReportController extends Controller
{
    public function index(Request $request): View
    {
        [$from, $to] = $this->period($request);
        $rows = $this->rows($from, $to);

        $totals = [
            'orders' => $rows->sum('orders'),
            'revenue' => $rows->sum('revenue'),
            'commission' => $rows->sum('commission'),
            'earning' => $rows->sum('earning'),
            'online_minutes' => $rows->sum('online_minutes'),
        ];

        return view('admin.reports.index', compact('rows', 'totals', 'from', 'to'));
    }

    public function export(Request $request): StreamedResponse
    {
        [$from, $to] = $this->period($request);
        $rows = $this->rows($from, $to);

        $filename = 'report-' . $from->format('Y-m-d') . '-' . $to->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            // BOM, чтобы Excel корректно открыл кириллицу.
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Водитель', 'Телефон', 'Заказов', 'Выручка', 'Комиссия службы', 'Заработок водителя', 'На линии, мин'], ';');
            foreach ($rows as $row) {
                fputcsv($out, [
                    $row['name'],
                    $row['phone'],
                    $row['orders'],
                    number_format($row['revenue'], 2, '.', ''),
                    number_format($row['commission'], 2, '.', ''),
                    number_format($row['earning'], 2, '.', ''),
                    $row['online_minutes'],
                ], ';');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function period(Request $request): array
    {
        $from = $request->date('from')?->startOfDay() ?? now()->startOfMonth();
        $to = $request->date('to')?->endOfDay() ?? now()->endOfDay();

        if ($to->lt($from)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        return [$from, $to];
    }

    private function rows(Carbon $from, Carbon $to)
    {
        $stats = Order::query()
            ->where('status', Order::STATUS_COMPLETED)
            ->whereBetween('updated_at', [$from, $to])
            ->whereNotNull('driver_id')
            ->selectRaw('driver_id, COUNT(*) as orders_count, COALESCE(SUM(price), 0) as revenue, COALESCE(SUM(commission_amount), 0) as commission, COALESCE(SUM(driver_earning), 0) as earning')
            ->groupBy('driver_id')
            ->get()
            ->keyBy('driver_id');

        $onlineMinutes = DriverStatusPeriod::query()
            ->where('status', DriverStatusPeriod::STATUS_ONLINE)
            ->where('started_at', '<', $to)
            ->where(function ($query) use ($from) {
                $query->whereNull('ended_at')->orWhere('ended_at', '>', $from);
            })
            ->get()
            ->groupBy('user_id')
            ->map(function ($periods) use ($from, $to) {
                return (int) $periods->sum(function (DriverStatusPeriod $period) use ($from, $to) {
                    $start = $period->started_at->max($from);
                    $end = ($period->ended_at ?? now())->min($to);

                    return max(0, $start->diffInMinutes($end));
                });
            });

        $drivers = User::whereIn('id', $stats->keys()->merge($onlineMinutes->keys())->unique())->get()->keyBy('id');

        return $stats->keys()->merge($onlineMinutes->keys())->unique()
            ->map(function ($driverId) use ($stats, $onlineMinutes, $drivers) {
                $driver = $drivers->get($driverId);
                $stat = $stats->get($driverId);

                return [
                    'name' => $driver ? trim($driver->last_name . ' ' . $driver->first_name) : ('#' . $driverId),
                    'phone' => $driver?->phone,
                    'commission_percent' => $driver?->effectiveCommissionPercent(),
                    'orders' => $stat ? (int) $stat->orders_count : 0,
                    'revenue' => $stat ? (float) $stat->revenue : 0.0,
                    'commission' => $stat ? (float) $stat->commission : 0.0,
                    'earning' => $stat ? (float) $stat->earning : 0.0,
                    'online_minutes' => (int) ($onlineMinutes[$driverId] ?? 0),
                ];
            })
            ->sortByDesc('revenue')
            ->values();
    }
}
