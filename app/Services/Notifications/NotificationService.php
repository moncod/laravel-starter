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
        return $this->sendNotification($user, new AppNotification($category, $title, $body, $data));
    }

    public function sendNotification(User $user, AppNotification $notification): string
    {
        $notification->id = (string) Str::uuid();
        $user->notifyNow($notification);

        SendPushNotification::dispatch($user->getKey(), $notification->title, $notification->body, [
            'notification_id' => $notification->id,
            'type' => $notification->category,
            ...$notification->data,
        ]);

        return $notification->id;
    }
}
