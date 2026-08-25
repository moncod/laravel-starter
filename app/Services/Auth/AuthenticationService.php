<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;

class AuthenticationService
{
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
}
