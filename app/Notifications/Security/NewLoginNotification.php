<?php

namespace App\Notifications\Security;

use App\Notifications\AppNotification;

class NewLoginNotification extends AppNotification
{
    public function __construct()
    {
        parent::__construct(
            category: 'new_login',
            title: 'New Login',
            body: 'A new login to your account was detected.',
            data: [
                'route' => '/notifications',
                'event' => 'new_login',
                'occurred_at' => now()->toISOString(),
            ],
        );
    }
}
