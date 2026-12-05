<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Повышающий коэффициент тарифа при плохой погоде.
 *
 * Источники по приоритету:
 * 1. Ручной коэффициент диспетчера (настройки surge_manual_coefficient
 *    + surge_manual_until) - пока не истёк, действует он.
 * 2. Автоматика по погоде в зоне обслуживания (координаты из
 *    настроек service_area_*): Open-Meteo, без ключа, кэш 20 минут.
 * 3. Если погода недоступна - 1.0 (заказы никогда не блокируются
 *    из-за погодного сервиса).
 *
 * Шкала (берётся максимум из сработавших условий, потолок -
 * настройка surge_max_coefficient, по умолчанию 3). Каждое значение
 * шкалы меняется в настройках админки (ключи surge_coef_*), в
 * скобках - значения по умолчанию: снегопад сильный 1.5
 * (surge_coef_snow_heavy), снег 1.3 (surge_coef_snow), ледяной
 * дождь 1.4 (surge_coef_freezing_rain), ливень/гроза 1.4
 * (surge_coef_rain_heavy), дождь умеренный 1.25 (surge_coef_rain),
 * дождь слабый 1.15 (surge_coef_rain_light), туман 1.15
 * (surge_coef_fog), мороз <= -25 или жара >= +35 - 1.2
 * (surge_coef_extreme), ветер >= 70 км/ч - 1.2 (surge_coef_wind).
 * Служба ставит свои цифры под свой город и рынок.
 */
class WeatherSurgeService
{
    /**
     * @return array{coefficient: float, label: ?string, source: string}
     */
    public function current(): array
    {
        $manual = $this->manualOverride();
        if ($manual !== null) {
            return ['coefficient' => $manual, 'label' => 'Коэффициент диспетчера', 'source' => 'manual'];
        }

        return Cache::remember('surge.weather', now()->addMinutes(20), function () {
            return $this->fromWeather();
        });
    }

    private function manualOverride(): ?float
    {
        $value = Setting::get('surge_manual_coefficient');
        $until = Setting::get('surge_manual_until');

        if ($value === null || $value === '' || empty($until)) {
            return null;
        }

        if (now()->greaterThan(\Carbon\Carbon::parse($until))) {
            return null;
        }

        $coefficient = (float) $value;

        return $coefficient > 1 ? min($coefficient, $this->maxCoefficient()) : null;
    }

    /**
     * Коэффициент условия из настроек с значением по умолчанию:
     * клиент службы меняет цифры под себя, не трогая код.
     */
    private function coef(string $key, float $default): float
    {
        $value = Setting::get($key);

        return is_numeric($value) ? max(1.0, (float) $value) : $default;
    }

    private function maxCoefficient(): float
    {
        return max(1.0, (float) Setting::get('surge_max_coefficient', 3));
    }

    /**
     * @return array{coefficient: float, label: ?string, source: string}
     */
    private function fromWeather(): array
    {
        $lat = Setting::get('service_area_lat');
        $lon = Setting::get('service_area_lon');

        if (!is_numeric($lat) || !is_numeric($lon)) {
            return ['coefficient' => 1.0, 'label' => null, 'source' => 'none'];
        }

        try {
            $response = Http::timeout(5)->get('https://api.open-meteo.com/v1/forecast', [
                'latitude' => (float) $lat,
                'longitude' => (float) $lon,
                'current' => 'temperature_2m,weather_code,rain,snowfall,wind_speed_10m',
                'timezone' => 'auto',
            ]);

            $current = $response->json('current');
            if (!is_array($current)) {
                return ['coefficient' => 1.0, 'label' => null, 'source' => 'none'];
            }
        } catch (\Throwable $e) {
            Log::warning('Weather surge: API unavailable', ['message' => $e->getMessage()]);

            return ['coefficient' => 1.0, 'label' => null, 'source' => 'none'];
        }

        $code = (int) ($current['weather_code'] ?? -1);
        $snowfall = (float) ($current['snowfall'] ?? 0);
        $rain = (float) ($current['rain'] ?? 0);
        $temp = (float) ($current['temperature_2m'] ?? 0);
        $wind = (float) ($current['wind_speed_10m'] ?? 0);

        $candidates = [];

        // Снег: коды WMO 71,73,75,77,85,86
        if (in_array($code, [75, 86], true) || $snowfall >= 0.5) {
            $candidates[] = [$this->coef('surge_coef_snow_heavy', 1.5), 'Сильный снегопад'];
        } elseif (in_array($code, [71, 73, 77, 85], true) || $snowfall > 0) {
            $candidates[] = [$this->coef('surge_coef_snow', 1.3), 'Снегопад'];
        }

        // Ледяной дождь: 66,67
        if (in_array($code, [66, 67], true)) {
            $candidates[] = [$this->coef('surge_coef_freezing_rain', 1.4), 'Ледяной дождь'];
        }

        // Дождь и гроза: 61,63,65,80,81,82,95,96,99
        if (in_array($code, [65, 82, 95, 96, 99], true) || $rain >= 2.5) {
            $candidates[] = [$this->coef('surge_coef_rain_heavy', 1.4), 'Ливень'];
        } elseif (in_array($code, [63, 81], true) || $rain >= 0.5) {
            $candidates[] = [$this->coef('surge_coef_rain', 1.25), 'Дождь'];
        } elseif (in_array($code, [61, 80], true) || $rain > 0) {
            $candidates[] = [$this->coef('surge_coef_rain_light', 1.15), 'Небольшой дождь'];
        }

        // Туман: 45,48
        if (in_array($code, [45, 48], true)) {
            $candidates[] = [$this->coef('surge_coef_fog', 1.15), 'Туман'];
        }

        if ($temp <= -25) {
            $candidates[] = [$this->coef('surge_coef_extreme', 1.2), 'Сильный мороз'];
        } elseif ($temp >= 35) {
            $candidates[] = [$this->coef('surge_coef_extreme', 1.2), 'Сильная жара'];
        }

        if ($wind >= 70) {
            $candidates[] = [$this->coef('surge_coef_wind', 1.2), 'Сильный ветер'];
        }

        if ($candidates === []) {
            return ['coefficient' => 1.0, 'label' => null, 'source' => 'weather'];
        }

        usort($candidates, fn ($a, $b) => $b[0] <=> $a[0]);
        [$coefficient, $label] = $candidates[0];

        return [
            'coefficient' => min($coefficient, $this->maxCoefficient()),
            'label' => $label,
            'source' => 'weather',
        ];
    }
}
