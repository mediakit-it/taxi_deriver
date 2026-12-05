<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Поля фиксированного расчёта цены (режим auto/combined):
     * у тарифа - посадка, цена км, цена минуты и минимальная цена;
     * у заказа - снимок расчёта: цена до коэффициента, сам
     * повышающий коэффициент и погодное условие, его вызвавшее.
     * Старое поле тарифа price не трогаем (ручной режим и приложения).
     */
    public function up(): void
    {
        Schema::table('cost_of_trip', function (Blueprint $table) {
            $table->decimal('base_fare', 10, 2)->nullable()->after('price');
            $table->decimal('per_km', 10, 2)->nullable()->after('base_fare');
            $table->decimal('per_min', 10, 2)->nullable()->after('per_km');
            $table->decimal('min_price', 10, 2)->nullable()->after('per_min');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('price_base', 10, 2)->nullable()->after('price');
            $table->decimal('price_coefficient', 4, 2)->nullable()->after('price_base');
            $table->string('price_condition')->nullable()->after('price_coefficient');
        });
    }

    public function down(): void
    {
        Schema::table('cost_of_trip', function (Blueprint $table) {
            $table->dropColumn(['base_fare', 'per_km', 'per_min', 'min_price']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['price_base', 'price_coefficient', 'price_condition']);
        });
    }
};
