<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;

const FORGOT_PASSWORD_MESSAGE = 'If an account exists for that email, a password reset link has been sent.';

test('an existing user receives a password reset notification', function () {
    Notification::fake();
    $user = User::factory()->create(['email' => 'john@example.com']);

    $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])
        ->assertOk()
        ->assertExactJson([
            'success' => true,
            'message' => FORGOT_PASSWORD_MESSAGE,
            'data' => null,
        ]);

    Notification::assertSentTo($user, ResetPassword::class);
});

test('an unknown email receives the same safe response', function () {
    Notification::fake();

    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'unknown@example.com'])
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('message', FORGOT_PASSWORD_MESSAGE);

    Notification::assertNothingSent();
});

test('forgot password requires an email', function () {
    $this->postJson('/api/v1/auth/forgot-password')
        ->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonPath('message', 'The given data was invalid.')
        ->assertJsonStructure(['errors' => ['email']]);
});

test('forgot password rejects an invalid email', function () {
    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'not-an-email'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.email.0', 'The email field must be a valid email address.');
});

test('forgot password is rate limited', function () {
    Notification::fake();

    foreach (range(1, 5) as $_) {
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'unknown@example.com'])
            ->assertOk();
    }

    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'unknown@example.com'])
        ->assertTooManyRequests()
        ->assertJsonPath('success', false)
        ->assertJsonPath('message', 'Too many requests.');
});
