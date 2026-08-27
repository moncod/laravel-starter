<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Services\Notifications\SecurityNotificationService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class AuthenticationService
{
    public function __construct(private readonly SecurityNotificationService $securityNotificationService) {}

    /**
     * Retrieve a user when the supplied credentials are valid.
     */
    public function authenticate(string $email, string $password): ?User
    {
        $user = User::query()->where('email', $email)->first();

        if (! $user || ! Hash::check($password, $user->password)) {
            return null;
        }

        return $user;
    }

    /**
     * Ask Laravel's password broker to create a token and notify the user.
     *
     * The broker intentionally treats an unknown email as a normal outcome;
     * callers must not reveal account existence.
     */
    public function sendPasswordResetLink(string $email): void
    {
        Password::sendResetLink(['email' => $email]);
    }

    /** @param array<string, string> $credentials */
    public function resetPassword(array $credentials): bool
    {
        $status = Password::reset(
            $credentials,
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();

                $user->tokens()->delete();
                event(new PasswordReset($user));
                $this->securityNotificationService->passwordChanged($user);
            },
        );

        return $status === Password::PasswordReset;
    }
}
