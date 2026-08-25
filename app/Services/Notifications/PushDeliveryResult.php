<?php

namespace App\Services\Notifications;

enum PushDeliveryResult
{
    case Delivered;
    case InvalidToken;
}
