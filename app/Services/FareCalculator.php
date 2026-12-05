<?php

namespace App\Services;

use App\Models\CostOfTrip;

/**
 * Фиксированный расчёт цены поездки (режимы price_mode = auto и
 * combined): посадка + за километр + за минуту, не ниже минимальной
 * цены тарифа, затем повышающий коэффициент (погода/диспетчер),
 * округление вверх до 0,10.
 *
 * В режиме manual не используется: цену по итогам поездки называет
 * водитель, как было всегда.
 */
class FareCalculator
{
    public function __construct(
        private WeatherSurgeService $surge,
    ) {
    }

    /**
     * Рассчитать цену по тарифу и параметрам маршрута.
     *
     * @return array{price_base: float, coefficient: float, condition: ?string, price: float}|null
     *         null - тариф не настроен для авторасчёта (нет ставок).
     */
    public function calculate(CostOfTrip $tariff, float $distanceKm, float $durationMin): ?array
    {
        if ($tariff->base_fare === null || $tariff->per_km === null || $tariff->per_min === null) {
            return null;
        }

        $base = (float) $tariff->base_fare
            + (float) $tariff->per_km * max(0, $distanceKm)
            + (float) $tariff->per_min * max(0, $durationMin);

        if ($tariff->min_price !== null) {
            $base = max($base, (float) $tariff->min_price);
        }

        $surge = $this->surge->current();
        $price = $this->roundUpTo10($base * $surge['coefficient']);

        return [
            'price_base' => round($base, 2),
            'coefficient' => $surge['coefficient'],
            'condition' => $surge['coefficient'] > 1 ? $surge['label'] : null,
            'price' => $price,
        ];
    }

    /**
     * Цена для заказа из приложения: тариф выбирается по имени
     * класса из заказа (City по умолчанию), расстояние приходит в
     * метрах, длительность маршрута - в секундах.
     */
    public function forOrder(?string $tariffName, int $distanceMeters, int $durationSeconds): ?array
    {
        $tariff = CostOfTrip::where('name', $tariffName ?: 'City')->first()
            ?? CostOfTrip::where('name', 'City')->first();

        if ($tariff === null) {
            return null;
        }

        return $this->calculate($tariff, $distanceMeters / 1000, $durationSeconds / 60);
    }

    private function roundUpTo10(float $value): float
    {
        return ceil($value * 10) / 10;
    }
}
