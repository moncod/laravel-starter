<?php

namespace App\Services\Notifications;

use App\Models\User;
use App\Notifications\AppNotification;
use App\Notifications\Security\NewLoginNotification;
use App\Notifications\Security\PasswordChangedNotification;
use Illuminate\Support\Facades\Log;
use Throwable;

class SecurityNotificationService
{
    public function __construct(private readonly NotificationService $notificationService) {}

    public function newLogin(User $user): void
    {
        $this->deliver($user, new NewLoginNotification);
    }

    public function passwordChanged(User $user): void
    {
        $this->deliver($user, new PasswordChangedNotification);
    }

    private function deliver(User $user, AppNotification $notification): void
    {
        try {
            $this->notificationService->sendNotification($user, $notification);
        } catch (Throwable $exception) {
            Log::warning('Security notification dispatch failed.', [
                'user_id' => $user->getKey(),
                'notification_type' => $notification->category,
                'exception' => $exception::class,
            ]);
        }
    }
}
