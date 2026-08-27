<?php

use App\Jobs\SendPushNotification;
use App\Models\DeviceToken;
use App\Models\User;
use App\Services\Notifications\PushDeliveryResult;
use App\Services\Notifications\PushNotificationService;

test('push job removes definitively invalid tokens', function () {
    $user = User::factory()->create();
    DeviceToken::query()->create(['user_id' => $user->id, 'token' => 'invalid', 'platform' => 'android']);
    $service = new class implements PushNotificationService
    {
        public function send(DeviceToken $deviceToken, string $title, string $body, array $data): PushDeliveryResult
        {
            return PushDeliveryResult::InvalidToken;
        }
    };

    (new SendPushNotification($user->id, 'Title', 'Body', ['type' => 'general']))->handle($service);

    expect(DeviceToken::query()->count())->toBe(0);
});

test('push job sends to each current user device without exposing tokens', function () {
    $user = User::factory()->create();
    DeviceToken::query()->create(['user_id' => $user->id, 'token' => 'one', 'platform' => 'android']);
    DeviceToken::query()->create(['user_id' => $user->id, 'token' => 'two', 'platform' => 'ios']);
    $service = new class implements PushNotificationService
    {
        public int $calls = 0;

        public function send(DeviceToken $deviceToken, string $title, string $body, array $data): PushDeliveryResult
        {
            $this->calls++;

            return PushDeliveryResult::Delivered;
        }
    };

    (new SendPushNotification($user->id, 'Title', 'Body', []))->handle($service);

    expect($service->calls)->toBe(2)
        ->and(DeviceToken::query()->count())->toBe(2);
});

test('push job retries when login finishes before the first device token registration', function () {
    $user = User::factory()->create();
    $service = new class implements PushNotificationService
    {
        public function send(DeviceToken $deviceToken, string $title, string $body, array $data): PushDeliveryResult
        {
            throw new RuntimeException('A push must not be attempted without a device token.');
        }
    };
    $job = (new SendPushNotification($user->id, 'New Login', 'Login detected.', [
        'type' => 'new_login',
    ]))->withFakeQueueInteractions();

    $job->handle($service);

    $job->assertReleased(10);
});
