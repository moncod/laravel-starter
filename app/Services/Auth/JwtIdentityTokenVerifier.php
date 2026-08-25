<?php

namespace App\Services\Auth;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class JwtIdentityTokenVerifier implements IdentityTokenVerifier
{
    public function verify(string $provider, string $identityToken, ?string $nonce = null): ProviderIdentity
    {
        $settings = $this->settings($provider);

        try {
            $claims = (array) JWT::decode($identityToken, JWK::parseKeySet($this->keys($provider, $settings['keys_url'])));
        } catch (Throwable $exception) {
            report($exception);
            throw new RuntimeException('The provider identity token is invalid.');
        }

        if (! in_array((string) ($claims['iss'] ?? ''), $settings['issuers'], true)
            || ! $this->validAudience($claims['aud'] ?? null, $settings['audiences'])
            || empty($claims['sub'])) {
            throw new RuntimeException('The provider identity token has invalid claims.');
        }

        if ($provider === 'apple' && $nonce !== null
            && ! hash_equals((string) ($claims['nonce'] ?? ''), hash('sha256', $nonce))) {
            throw new RuntimeException('The Apple identity nonce is invalid.');
        }

        return new ProviderIdentity(
            subject: (string) $claims['sub'],
            email: isset($claims['email']) ? mb_strtolower((string) $claims['email']) : null,
            name: isset($claims['name']) ? (string) $claims['name'] : null,
            emailVerified: filter_var($claims['email_verified'] ?? false, FILTER_VALIDATE_BOOL),
        );
    }

    /** @return array{keys_url: string, issuers: list<string>, audiences: list<string>} */
    private function settings(string $provider): array
    {
        $settings = match ($provider) {
            'google' => [
                'keys_url' => 'https://www.googleapis.com/oauth2/v3/certs',
                'issuers' => ['accounts.google.com', 'https://accounts.google.com'],
                'audiences' => config('services.google.client_ids', []),
            ],
            'apple' => [
                'keys_url' => 'https://appleid.apple.com/auth/keys',
                'issuers' => ['https://appleid.apple.com'],
                'audiences' => config('services.apple.client_ids', []),
            ],
            default => throw new RuntimeException('Unsupported identity provider.'),
        };

        if ($settings['audiences'] === []) {
            throw new RuntimeException("The {$provider} client ID is not configured.");
        }

        return $settings;
    }

    /** @return array<string, mixed> */
    private function keys(string $provider, string $url): array
    {
        return Cache::remember("auth.{$provider}.jwks", now()->addHour(), function () use ($url): array {
            return Http::timeout(8)->retry(2, 200)->get($url)->throw()->json();
        });
    }

    /** @param list<string> $expected */
    private function validAudience(mixed $actual, array $expected): bool
    {
        $actual = is_array($actual) ? $actual : [$actual];

        return array_intersect($actual, $expected) !== [];
    }
}
