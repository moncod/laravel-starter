<?php

namespace App\Services\Notifications;

use App\Models\DeviceToken;
use Google\Auth\Credentials\ServiceAccountCredentials;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class FirebasePushNotificationService implements PushNotificationService
{
    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    public function send(DeviceToken $deviceToken, string $title, string $body, array $data): PushDeliveryResult
    {
        $projectId = (string) config('services.firebase.project_id');
        if ($projectId === '') {
            throw new RuntimeException('Firebase project ID is not configured.');
        }

        $response = Http::withToken($this->accessToken())
            ->acceptJson()
            ->post("https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send", [
                'message' => [
                    'token' => $deviceToken->token,
                    'notification' => ['title' => $title, 'body' => $body],
                    'data' => array_map(static fn (mixed $value): string => (string) $value, $data),
                    'android' => ['notification' => ['channel_id' => 'general']],
                    'apns' => ['payload' => ['aps' => ['sound' => 'default']]],
                ],
            ]);

        if ($response->successful()) {
            return PushDeliveryResult::Delivered;
        }

        if ($this->isInvalidToken($response)) {
            return PushDeliveryResult::InvalidToken;
        }

        $errorStatus = $response->json('error.status');
        $errorCode = $this->fcmErrorCode($response);
        Log::warning('FCM request failed.', [
            'http_status' => $response->status(),
            'error_status' => is_string($errorStatus) ? $errorStatus : null,
            'error_code' => $errorCode,
        ]);

        $safeStatus = is_string($errorStatus) ? ', '.$errorStatus : '';
        throw new RuntimeException("FCM delivery failed (HTTP {$response->status()}{$safeStatus}).");
    }

    private function accessToken(): string
    {
        return Cache::remember('firebase-messaging-access-token', now()->addMinutes(50), function (): string {
            $credentialsPath = (string) config('services.firebase.credentials');
            if ($credentialsPath === '') {
                throw new RuntimeException('Firebase credentials are not configured.');
            }

            $credentials = new ServiceAccountCredentials(self::SCOPE, $credentialsPath);
            $token = $credentials->fetchAuthToken()['access_token'] ?? null;
            if (! is_string($token) || $token === '') {
                throw new RuntimeException('Unable to obtain Firebase access token.');
            }

            return $token;
        });
    }

    private function isInvalidToken(Response $response): bool
    {
        if ($response->status() === 404) {
            return true;
        }

        $status = $response->json('error.status');
        $errorCode = $this->fcmErrorCode($response);

        return $status === 'NOT_FOUND' || in_array($errorCode, ['UNREGISTERED', 'INVALID_ARGUMENT'], true);
    }

    private function fcmErrorCode(Response $response): ?string
    {
        $details = $response->json('error.details');
        if (is_array($details)) {
            foreach ($details as $detail) {
                if (is_array($detail) && ($detail['@type'] ?? null) === 'type.googleapis.com/google.firebase.fcm.v1.FcmError') {
                    $errorCode = $detail['errorCode'] ?? null;

                    return is_string($errorCode) ? $errorCode : null;
                }
            }
        }

        return null;
    }
}
