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
        DeviceToken::query()->where('user_id', $this->userId)->each(
            function (DeviceToken $deviceToken) use ($pushService): void {
                if ($pushService->send($deviceToken, $this->title, $this->body, $this->data) === PushDeliveryResult::InvalidToken) {
                    $deviceToken->delete();
                }
            },
        );
    }

    public function failed(Throwable $exception): void
    {
        Log::warning('Push notification delivery failed.', [
            'user_id' => $this->userId,
            'exception' => $exception::class,
        ]);
    }
}
