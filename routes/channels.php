<?php

use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Broadcast Channels
|--------------------------------------------------------------------------
|
| Here you may register all of the event broadcasting channels that your
| application supports. The given channel authorization callbacks are
| used to check if an authenticated user can listen to the channel.
|
*/

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('chat.{userId}', function ($user, $userId) {
    return (int) $user->id === (int) $userId;
});

// Личный канал пользователя: подписка только на свой id.
// Сюда переехали события user.{id} (заказы, сообщения, геолокация,
// уведомления) - раньше они вещались в публичные каналы
// (аудит 04.12.2026, C2).
Broadcast::channel('user.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

// Ролевой канал: только пользователи с этой ролью (role.driving и т.п.).
Broadcast::channel('role.{role}', function ($user, $role) {
    return $user->role === $role;
});

// Общий канал свободных заказов: только водители.
Broadcast::channel('orders.general', function ($user) {
    return $user->role === \App\Models\User::ROLE_DRIVER;
});

// Служебные сообщения поддержки для панели: только панельные роли.
// Раньше колбэк возвращал true любому авторизованному пользователю.
Broadcast::channel('admin', function ($user) {
    return in_array($user->role, \App\Models\User::PANEL_ROLES, true);
});

// Сигналы по заказам для панели (OrderCreated, OrderStatusChanged).
Broadcast::channel('admin.orders', function ($user) {
    return in_array($user->role, \App\Models\User::PANEL_ROLES, true);
});

Broadcast::channel('admin.alerts', function ($user) {
    // Диспетчер включён: сигналы AdminAlert (водитель не отвечает,
    // отказался и т.п.) адресованы в первую очередь именно ему.
    return in_array($user->role, \App\Models\User::PANEL_ROLES, true);
});
