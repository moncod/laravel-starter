<?php

namespace App\Services\Notifications;

use App\Models\DeviceToken;

interface PushNotificationService
{
    /** @param array<string, scalar|null> $data */
    public function send(DeviceToken $deviceToken, string $title, string $body, array $data): PushDeliveryResult;
}
