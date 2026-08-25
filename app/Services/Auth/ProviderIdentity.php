<?php

namespace App\Services\Auth;

final readonly class ProviderIdentity
{
    public function __construct(
        public string $subject,
        public ?string $email,
        public ?string $name,
        public bool $emailVerified,
    ) {}
}
