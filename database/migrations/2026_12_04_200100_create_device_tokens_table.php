<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * FCM-токены устройств пользователей для push-уведомлений
     * (водительские офферы заказов, статусы для клиента). Одно
     * устройство = один токен; токен переезжает к пользователю,
     * который вошёл на устройстве последним.
     */
    public function up(): void
    {
        Schema::create('device_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('token')->unique();
            $table->string('platform', 16)->nullable(); // android | ios
            $table->string('app', 16)->nullable();      // client | driver
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_tokens');
    }
};
