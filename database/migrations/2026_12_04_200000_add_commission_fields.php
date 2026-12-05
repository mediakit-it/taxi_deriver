<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Комиссия службы такси: процент можно задать каждому водителю
     * индивидуально (users.commission_percent); если не задан -
     * действует общий процент из настроек (default_commission_percent).
     * При завершении заказа процент и суммы фиксируются снимком в
     * самом заказе, чтобы последующие изменения процента не меняли
     * уже заработанное.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->decimal('commission_percent', 5, 2)->nullable()->after('role');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('commission_percent', 5, 2)->nullable()->after('price');
            $table->decimal('commission_amount', 10, 2)->nullable()->after('commission_percent');
            $table->decimal('driver_earning', 10, 2)->nullable()->after('commission_amount');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['commission_percent', 'commission_amount', 'driver_earning']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('commission_percent');
        });
    }
};
