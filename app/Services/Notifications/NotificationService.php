<?php

namespace App\Services\Notifications;

use App\Jobs\SendPushNotification;
use App\Models\User;
use App\Notifications\AppNotification;
use Illuminate\Support\Str;

class NotificationService
{
    /** @param array<string, scalar|null> $data */
    public function send(User $user, string $category, string $title, string $body, array $data = []): string
    {
        $notification = new AppNotification($category, $title, $body, $data);
        $notification->id = (string) Str::uuid();
        $user->notifyNow($notification);

        SendPushNotification::dispatch($user->getKey(), $title, $body, [
            'notification_id' => $notification->id,
            'type' => $category,
            ...$data,
        ]);

        return $notification->id;
    }
}
