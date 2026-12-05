<?php

namespace App\Http\Controllers\api;

use App\Http\Controllers\Controller;
use App\Models\DeviceToken;
use Illuminate\Http\Request;

/**
 * Регистрация FCM-токенов устройств для push-уведомлений.
 * Приложения вызывают POST /api/v1/device-tokens после входа и при
 * обновлении токена Firebase; DELETE - при выходе из аккаунта.
 */
class DeviceTokenController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:512'],
            'platform' => ['nullable', 'string', 'in:android,ios'],
            'app' => ['nullable', 'string', 'in:client,driver'],
        ]);

        $deviceToken = DeviceToken::updateOrCreate(
            ['token' => $data['token']],
            [
                'user_id' => $request->user()->id,
                'platform' => $data['platform'] ?? null,
                'app' => $data['app'] ?? null,
                'last_used_at' => now(),
            ]
        );

        return response()->json([
            'status' => true,
            'id' => $deviceToken->id,
        ]);
    }

    public function destroy(Request $request)
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:512'],
        ]);

        DeviceToken::where('user_id', $request->user()->id)
            ->where('token', $data['token'])
            ->delete();

        return response()->json(['status' => true]);
    }
}
