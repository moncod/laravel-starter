<?php

namespace App\Services\Auth;

use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class SocialAuthenticationService
{
    public function __construct(private readonly IdentityTokenVerifier $verifier) {}

    public function authenticate(string $provider, string $token, ?string $nonce, ?string $providedName): User
    {
        $identity = $this->verifier->verify($provider, $token, $nonce);

        return DB::transaction(function () use ($provider, $identity, $providedName): User {
            $account = SocialAccount::query()
                ->where('provider', $provider)
                ->where('provider_user_id', $identity->subject)
                ->lockForUpdate()
                ->first();

            if ($account) {
                return $account->user;
            }

            $user = null;
            if ($identity->email !== null && $identity->emailVerified) {
                $user = User::query()->whereRaw('LOWER(email) = ?', [$identity->email])->lockForUpdate()->first();
            }

            if (! $user && ($identity->email === null || ! $identity->emailVerified)) {
                throw new RuntimeException('The provider did not supply a verified email address. Sign in another way and link the account first.');
            }

            $user ??= User::query()->create([
                'name' => $identity->name ?: $providedName ?: Str::before((string) $identity->email, '@') ?: 'User',
                'email' => $identity->email,
                'email_verified_at' => now(),
                'password' => Str::random(64),
            ]);

            try {
                $user->socialAccounts()->create([
                    'provider' => $provider,
                    'provider_user_id' => $identity->subject,
                    'email' => $identity->email,
                ]);
            } catch (UniqueConstraintViolationException) {
                $owner = SocialAccount::query()
                    ->where('provider', $provider)
                    ->where('provider_user_id', $identity->subject)
                    ->firstOrFail()->user;
                if (! $owner->is($user)) {
                    throw new RuntimeException('This social account is already linked to another user.');
                }
            }

            return $user;
        }, 3);
    }
}
