<?php

namespace Tests\Feature\Api;

use App\Models\CostOfTrip;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use App\Services\FareCalculator;
use App\Services\WeatherSurgeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Два режима цены (решение заказчика 04.12.2026):
 * manual - цену по итогам поездки называет водитель (как было);
 * auto/combined - цена считается сервером при создании заказа по
 * тарифу и фиксируется, водитель её изменить не может.
 * Плюс повышающий коэффициент плохой погоды.
 */
class OrderFareModeTest extends TestCase
{
    use RefreshDatabase;

    private function authHeaders(User $user): array
    {
        $token = auth('api')->login($user);

        return ['Authorization' => 'Bearer ' . $token];
    }

    private function tariff(): CostOfTrip
    {
        return CostOfTrip::create([
            'name' => 'City',
            'display_name' => 'По городу',
            'price' => 8,
            'base_fare' => 3,
            'per_km' => 0.5,
            'per_min' => 0.1,
            'min_price' => 5,
        ]);
    }

    private function createOrder(User $client): Order
    {
        $response = $this->postJson('/api/orders/newOrderUser', [
            'fromAddress' => 'ул. Ленина, 1',
            'fromLat' => 53.52,
            'fromLon' => 30.24,
            'toAddress' => 'ул. Советская, 10',
            'toLat' => 53.53,
            'toLon' => 30.25,
            'distance' => 5000,
            'duration' => 600,
            'tariff' => 'City',
        ], $this->authHeaders($client));

        $response->assertOk()->assertJson(['status' => true]);

        return Order::latest('id')->first();
    }

    public function test_auto_mode_calculates_and_fixes_price_at_creation(): void
    {
        Setting::set('functional_price_mode', 'auto');
        $this->tariff();
        $client = User::factory()->create();

        $order = $this->createOrder($client);

        // 3 + 0.5*5 км + 0.1*10 мин = 6.5; погода не настроена - коэф. 1
        $this->assertSame('6.50', (string) $order->price);
        $this->assertSame('6.50', (string) $order->price_base);
        $this->assertSame('1.00', (string) $order->price_coefficient);
    }

    public function test_manual_mode_keeps_price_empty_for_driver(): void
    {
        Setting::set('functional_price_mode', 'manual');
        $this->tariff();
        $client = User::factory()->create();

        $order = $this->createOrder($client);

        $this->assertNull($order->price);
    }

    public function test_driver_cannot_set_price_in_auto_mode_but_can_in_manual(): void
    {
        $this->tariff();
        $driver = User::factory()->create(['role' => 'driving']);
        $order = Order::factory()->create([
            'driver_id' => $driver->id,
            'status' => Order::STATUS_IN_PROGRESS,
            'price' => 6.50,
        ]);

        Setting::set('functional_price_mode', 'auto');
        $this->postJson('/api/orders/closePrice', [
            'orderId' => $order->id,
            'price' => 99,
        ], $this->authHeaders($driver))->assertUnprocessable();
        $this->assertSame('6.50', (string) $order->fresh()->price);

        Setting::set('functional_price_mode', 'manual');
        $this->postJson('/api/orders/closePrice', [
            'orderId' => $order->id,
            'price' => 12,
        ], $this->authHeaders($driver))->assertOk();
        $this->assertSame('12.00', (string) $order->fresh()->price);
    }

    public function test_fare_calculator_min_price_and_rounding(): void
    {
        $surge = new class extends WeatherSurgeService
        {
            public function current(): array
            {
                return ['coefficient' => 1.0, 'label' => null, 'source' => 'test'];
            }
        };
        $calculator = new FareCalculator($surge);
        $tariff = new CostOfTrip([
            'base_fare' => 3, 'per_km' => 0.5, 'per_min' => 0.1, 'min_price' => 5,
        ]);

        // Короткая поездка: 3 + 0.5 + 0.2 = 3.7 -> минималка 5
        $fare = $calculator->calculate($tariff, 1.0, 2.0);
        $this->assertSame(5.0, $fare['price']);

        // Округление вверх до 0.10: 3 + 2.55 + 1.03 = 6.58 -> 6.6
        $fare = $calculator->calculate($tariff, 5.1, 10.3);
        $this->assertSame(6.6, $fare['price']);
    }

    public function test_weather_surge_snow_and_manual_override(): void
    {
        Setting::set('service_area_lat', '53.52');
        Setting::set('service_area_lon', '30.24');

        Http::fake([
            'api.open-meteo.com/*' => Http::response([
                'current' => [
                    'temperature_2m' => -5,
                    'weather_code' => 73,
                    'rain' => 0,
                    'snowfall' => 0.2,
                    'wind_speed_10m' => 10,
                ],
            ]),
        ]);

        Cache::flush();
        $surge = app(WeatherSurgeService::class)->current();
        $this->assertSame(1.3, $surge['coefficient']);
        $this->assertSame('Снегопад', $surge['label']);

        // Ручной коэффициент диспетчера имеет приоритет над погодой
        Setting::set('surge_manual_coefficient', '1.2');
        Setting::set('surge_manual_until', now()->addHours(2)->toDateTimeString());
        $surge = app(WeatherSurgeService::class)->current();
        $this->assertSame(1.2, $surge['coefficient']);
        $this->assertSame('manual', $surge['source']);
    }

    public function test_custom_coefficients_from_settings_are_used(): void
    {
        Setting::set('service_area_lat', '53.52');
        Setting::set('service_area_lon', '30.24');
        // Служба ставит свои цифры: снег x2 вместо стандартных 1.3
        Setting::set('surge_coef_snow', '2');

        Http::fake([
            'api.open-meteo.com/*' => Http::response([
                'current' => [
                    'temperature_2m' => -5,
                    'weather_code' => 73,
                    'rain' => 0,
                    'snowfall' => 0.2,
                    'wind_speed_10m' => 10,
                ],
            ]),
        ]);

        Cache::flush();
        $surge = app(WeatherSurgeService::class)->current();
        $this->assertSame(2.0, $surge['coefficient']);
    }

    public function test_weather_failure_means_no_surge(): void
    {
        Setting::set('service_area_lat', '53.52');
        Setting::set('service_area_lon', '30.24');

        Http::fake([
            'api.open-meteo.com/*' => Http::response(null, 500),
        ]);

        Cache::flush();
        $surge = app(WeatherSurgeService::class)->current();
        $this->assertSame(1.0, $surge['coefficient']);
    }
}
