<?php

namespace App\Notifications\Security;

use App\Notifications\AppNotification;

class PasswordChangedNotification extends AppNotification
{
    public function __construct()
    {
        parent::__construct(
            category: 'password_changed',
            title: 'Password Changed',
            body: 'Your account password was changed successfully. If you did not make this change, secure your account immediately.',
            data: [
                'route' => '/notifications',
                'event' => 'password_changed',
                'occurred_at' => now()->toISOString(),
            ],
        );
    }
}
