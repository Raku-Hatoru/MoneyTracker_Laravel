<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FcmNotificationService
{
    /**
     * Persist an in-app notification and dispatch an FCM HTTP v1 push message if configured.
     *
     * @param  array<string, mixed>  $data
     */
    public function sendToUser(
        User $user,
        string $type,
        string $title,
        string $body,
        array $data = [],
    ): AppNotification {
        $notification = AppNotification::create([
            'user_id' => $user->id,
            'type' => $type,
            'title' => $title,
            'body' => $body,
            'data' => $data,
        ]);

        $projectId = (string) config('services.fcm.project_id', '');
        $fcmToken = $user->fcm_token;

        if ($projectId === '' || ! $fcmToken) {
            Log::info('FCM dev fallback (not configured or no device token)', [
                'user_id' => $user->id,
                'type' => $type,
                'title' => $title,
                'body' => $body,
            ]);

            return $notification;
        }

        $accessToken = $this->resolveAccessToken();
        if (! $accessToken) {
            Log::info('FCM dev fallback (missing OAuth2 credentials)', [
                'user_id' => $user->id,
                'type' => $type,
                'title' => $title,
            ]);

            return $notification;
        }

        $stringData = collect($data)
            ->mapWithKeys(fn ($v, $k) => [(string) $k => (string) $v])
            ->merge(['type' => $type, 'notification_id' => (string) $notification->id])
            ->all();

        try {
            $response = Http::withToken($accessToken)
                ->timeout(8)
                ->post("https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send", [
                    'message' => [
                        'token' => $fcmToken,
                        'notification' => [
                            'title' => $title,
                            'body' => $body,
                        ],
                        'data' => $stringData,
                    ],
                ]);

            if ($response->failed()) {
                Log::warning('FCM HTTP v1 send failed', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('FCM HTTP v1 exception: '.$e->getMessage());
        }

        return $notification;
    }

    private function resolveAccessToken(): ?string
    {
        $direct = config('services.fcm.access_token');
        if (is_string($direct) && $direct !== '') {
            return $direct;
        }

        $credPath = config('services.fcm.credentials_path');
        if (! is_string($credPath) || $credPath === '' || ! is_file($credPath)) {
            return null;
        }

        $serviceAccount = json_decode((string) file_get_contents($credPath), true);
        if (! is_array($serviceAccount) || empty($serviceAccount['private_key']) || empty($serviceAccount['client_email'])) {
            return null;
        }

        $now = time();
        $header = $this->base64UrlEncode((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claims = $this->base64UrlEncode((string) json_encode([
            'iss' => $serviceAccount['client_email'],
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600,
        ]));

        $signature = '';
        $ok = openssl_sign("{$header}.{$claims}", $signature, (string) $serviceAccount['private_key'], OPENSSL_ALGO_SHA256);
        if (! $ok) {
            return null;
        }

        $jwt = "{$header}.{$claims}.".$this->base64UrlEncode($signature);

        try {
            $tokenRes = Http::asForm()->timeout(8)->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ]);

            return $tokenRes->json('access_token');
        } catch (\Throwable) {
            return null;
        }
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
