<?php

namespace App\Jobs;

use App\Models\DeviceToken;
use App\Services\Notifications\PushDeliveryResult;
use App\Services\Notifications\PushNotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendPushNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120, 300];

    /** @param array<string, scalar|null> $data */
    public function __construct(
        public readonly int $userId,
        public readonly string $title,
        public readonly string $body,
        public readonly array $data,
    ) {}

    public function handle(PushNotificationService $pushService): void
    {
        $deviceTokens = DeviceToken::query()->where('user_id', $this->userId)->get();

        // A login notification can be queued just before Flutter registers its
        // first FCM token. Retry briefly instead of silently dropping it.
        if ($deviceTokens->isEmpty()) {
            if ($this->attempts() < $this->tries) {
                $this->release(10);
            }

            return;
        }

        $deviceTokens->each(function (DeviceToken $deviceToken) use ($pushService): void {
            if ($pushService->send($deviceToken, $this->title, $this->body, $this->data) === PushDeliveryResult::InvalidToken) {
                $deviceToken->delete();
            }
        });
    }

    public function failed(Throwable $exception): void
    {
        Log::warning('Push notification delivery failed.', [
            'user_id' => $this->userId,
            'exception' => $exception::class,
        ]);
    }
}
