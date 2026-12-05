<?php

namespace Database\Seeders;

use App\Models\CostOfTrip;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Первичное наполнение ПРОДА при установке коробки.
 *
 * В отличие от DatabaseSeeder (фейковые данные для локальной
 * разработки) здесь нет ни одного пароля по умолчанию: суперадмин
 * создаётся только из ADMIN_EMAIL / ADMIN_PASSWORD окружения
 * установки, и сидер падает, если они не заданы. Тарифы создаются
 * базовые (город / за город), служба меняет цены под себя в админке.
 *
 * Запуск: php artisan db:seed --class=ProductionSeeder
 */
class ProductionSeeder extends Seeder
{
    public function run(): void
    {
        $email = env('ADMIN_EMAIL');
        $password = env('ADMIN_PASSWORD');

        if (empty($email) || empty($password)) {
            throw new \RuntimeException(
                'ProductionSeeder: задайте ADMIN_EMAIL и ADMIN_PASSWORD в .env перед установкой. '
                . 'Аккаунт с паролем по умолчанию не создаётся.'
            );
        }

        $admin = User::updateOrCreate(
            ['email' => $email],
            [
                'first_name' => 'Администратор',
                'last_name' => '',
                'password' => Hash::make($password),
                'role' => User::ROLE_SUPERADMIN,
            ]
        );
        $admin->forceFill(['email_verified_at' => now()])->save();

        CostOfTrip::firstOrCreate(
            ['name' => 'City'],
            ['display_name' => 'По городу', 'price' => 0]
        );
        CostOfTrip::firstOrCreate(
            ['name' => 'Outside_the_City'],
            ['display_name' => 'За городом', 'price' => 0]
        );

        $this->command?->info('ProductionSeeder: суперадмин ' . $email . ' готов, базовые тарифы созданы (цены выставляются в админке).');
    }
}
