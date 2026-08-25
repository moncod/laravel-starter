<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;

test('a valid broker token resets the password and revokes Sanctum tokens', function () {
    $user = User::factory()->create(['password' => 'old-password']);
    $apiToken = $user->createToken('existing-device');
    $resetToken = Password::createToken($user);

    $this->postJson('/api/v1/auth/reset-password', [
        'token' => $resetToken,
        'email' => $user->email,
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])->assertOk()->assertExactJson([
        'success' => true,
        'message' => 'Password reset successfully.',
        'data' => null,
    ]);

    $user->refresh();
    expect(Hash::check('new-password', $user->password))->toBeTrue()
        ->and(Hash::check('old-password', $user->password))->toBeFalse();
    $this->assertDatabaseMissing('personal_access_tokens', ['id' => $apiToken->accessToken->id]);
    $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);

    $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'old-password',
    ])->assertUnprocessable();
    $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'new-password',
    ])->assertOk();
});

test('reset password requires a token', function () {
    $this->postJson('/api/v1/auth/reset-password', resetPayload(['token' => null]))
        ->assertUnprocessable()
        ->assertJsonPath('message', 'The given data was invalid.')
        ->assertJsonStructure(['errors' => ['token']]);
});

test('reset password rejects an invalid email', function () {
    $this->postJson('/api/v1/auth/reset-password', resetPayload(['email' => 'invalid']))
        ->assertUnprocessable()
        ->assertJsonStructure(['errors' => ['email']]);
});

test('reset password requires matching confirmation', function () {
    $this->postJson('/api/v1/auth/reset-password', resetPayload([
        'password_confirmation' => 'different-password',
    ]))->assertUnprocessable()->assertJsonStructure(['errors' => ['password']]);
});

test('an invalid reset token receives a safe error', function () {
    $user = User::factory()->create();

    $this->postJson('/api/v1/auth/reset-password', resetPayload([
        'email' => $user->email,
        'token' => 'invalid-token',
    ]))->assertUnprocessable()->assertExactJson([
        'success' => false,
        'message' => 'This password reset link is invalid or has expired.',
        'errors' => [],
    ]);
});

test('an expired reset token receives the safe error', function () {
    $user = User::factory()->create();
    $resetToken = Password::createToken($user);
    $this->travel(2)->hours();

    $this->postJson('/api/v1/auth/reset-password', resetPayload([
        'email' => $user->email,
        'token' => $resetToken,
    ]))->assertUnprocessable()
        ->assertJsonPath('message', 'This password reset link is invalid or has expired.');
});

/** @param array<string, mixed> $overrides */
function resetPayload(array $overrides = []): array
{
    return array_merge([
        'token' => 'token',
        'email' => 'john@example.com',
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ], $overrides);
}
