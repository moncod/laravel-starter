<?php

namespace App\Services\Auth;

use Illuminate\Cache\RateLimiter;

class ForgotPasswordRateLimiter
{
    private const LIMITS = [
        'email-short' => [3, 15 * 60],
        'email-hour' => [5, 60 * 60],
        'ip-short' => [3, 15 * 60],
        'ip-hour' => [5, 60 * 60],
    ];

    public function __construct(private readonly RateLimiter $rateLimiter) {}

    /**
     * Record an accepted attempt or return the number of seconds until every
     * exceeded limit can accept another attempt.
     */
    public function hit(string $email, string $ip): ?int
    {
        $keys = $this->keys($email, $ip);
        $retryAfter = 0;

        foreach (self::LIMITS as $name => [$maxAttempts]) {
            if ($this->rateLimiter->tooManyAttempts($keys[$name], $maxAttempts)) {
                $retryAfter = max($retryAfter, $this->rateLimiter->availableIn($keys[$name]));
            }
        }

        if ($retryAfter > 0) {
            return $retryAfter;
        }

        foreach (self::LIMITS as $name => [, $decaySeconds]) {
            $this->rateLimiter->hit($keys[$name], $decaySeconds);
        }

        return null;
    }

    /** @return array<string, string> */
    private function keys(string $email, string $ip): array
    {
        $emailHash = hash('sha256', $email);
        $ipHash = hash('sha256', $ip);

        return [
            'email-short' => "forgot-password:email:{$emailHash}:short",
            'email-hour' => "forgot-password:email:{$emailHash}:hour",
            'ip-short' => "forgot-password:ip:{$ipHash}:short",
            'ip-hour' => "forgot-password:ip:{$ipHash}:hour",
        ];
    }
}
