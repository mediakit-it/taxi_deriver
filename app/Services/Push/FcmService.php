<?php

namespace App\Services\Push;

use App\Models\DeviceToken;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Отправка push-уведомлений через Firebase Cloud Messaging (HTTP v1).
 *
 * Без внешних пакетов: доступ к FCM получается по сервис-аккаунту
 * (JWT RS256 на openssl -> OAuth2 access token -> messages:send).
 * Если Firebase не настроен (нет project_id или файла ключа),
 * сервис молча ничего не делает: push - надстройка над realtime,
 * её отсутствие не должно ломать заказы.
 */
class FcmService
{
    public function configured(): bool
    {
        $credentials = config('firebase.credentials');

        return !empty(config('firebase.project_id'))
            && !empty($credentials)
            && is_file($this->credentialsPath());
    }

    /**
     * Push одному пользователю на все его устройства.
     */
    public function sendToUser(User $user, string $title, ?string $body, array $data = []): void
    {
        $tokens = $user->deviceTokens()->pluck('token')->all();

        $this->sendToTokens($tokens, $title, $body, $data);
    }

    /**
     * Push нескольким пользователям (например, всем водителям на линии).
     *
     * @param  iterable<int>  $userIds
     */
    public function sendToUsers(iterable $userIds, string $title, ?string $body, array $data = []): void
    {
        $tokens = DeviceToken::whereIn('user_id', $userIds)->pluck('token')->all();

        $this->sendToTokens($tokens, $title, $body, $data);
    }

    /**
     * @param  array<int, string>  $tokens
     */
    public function sendToTokens(array $tokens, string $title, ?string $body, array $data = []): void
    {
        if (!$this->configured() || $tokens === []) {
            return;
        }

        $accessToken = $this->accessToken();

        if ($accessToken === null) {
            return;
        }

        $projectId = config('firebase.project_id');
        $stringData = collect($data)->map(fn ($value) => (string) $value)->all();

        foreach ($tokens as $token) {
            try {
                $response = Http::withToken($accessToken)
                    ->acceptJson()
                    ->post("https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send", [
                        'message' => [
                            'token' => $token,
                            'notification' => [
                                'title' => $title,
                                'body' => $body ?? '',
                            ],
                            'data' => $stringData,
                            'android' => ['priority' => 'high'],
                        ],
                    ]);

                if ($response->failed()) {
                    // Мёртвые токены (приложение удалено/переустановлено)
                    // вычищаем, чтобы не копить мусор и ошибки.
                    $errorStatus = $response->json('error.status');
                    if (in_array($errorStatus, ['UNREGISTERED', 'NOT_FOUND'], true)) {
                        DeviceToken::where('token', $token)->delete();
                    } else {
                        Log::warning('FCM send failed', ['error' => $response->json('error.message')]);
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('FCM send exception', ['message' => $e->getMessage()]);
            }
        }
    }

    private function credentialsPath(): string
    {
        $path = (string) config('firebase.credentials');

        return str_starts_with($path, '/') ? $path : base_path($path);
    }

    /**
     * OAuth2 access token по сервис-аккаунту, кэшируется на 50 минут.
     */
    private function accessToken(): ?string
    {
        return Cache::remember('firebase.access_token', now()->addMinutes(50), function () {
            $path = $this->credentialsPath();
            $account = json_decode((string) file_get_contents($path), true);

            if (!is_array($account) || empty($account['client_email']) || empty($account['private_key'])) {
                Log::warning('FCM: service account file is invalid');

                return null;
            }

            $now = time();
            $header = $this->base64Url(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
            $claims = $this->base64Url(json_encode([
                'iss' => $account['client_email'],
                'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                'aud' => 'https://oauth2.googleapis.com/token',
                'iat' => $now,
                'exp' => $now + 3600,
            ]));

            $signature = '';
            $signed = openssl_sign(
                $header . '.' . $claims,
                $signature,
                $account['private_key'],
                OPENSSL_ALGO_SHA256
            );

            if (!$signed) {
                Log::warning('FCM: cannot sign service account JWT');

                return null;
            }

            $jwt = $header . '.' . $claims . '.' . $this->base64Url($signature);

            $response = Http::asForm()->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ]);

            return $response->json('access_token');
        });
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
