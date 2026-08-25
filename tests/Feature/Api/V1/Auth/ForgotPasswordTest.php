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

test('allows three attempts then blocks the fourth within fifteen minutes', function () {
    Notification::fake();

    foreach (range(1, 3) as $_) {
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'unknown@example.com'])
            ->assertOk();
    }

    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'unknown@example.com'])
        ->assertTooManyRequests()
        ->assertJsonPath('success', false)
        ->assertJsonPath('message', 'Too many password reset requests. Please try again later.')
        ->assertHeader('Retry-After');
});

test('short window recovers without bypassing the hourly counter', function () {
    Notification::fake();

    foreach (range(1, 3) as $_) {
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'short@example.com'])->assertOk();
    }

    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'short@example.com'])
        ->assertTooManyRequests();

    $this->travel(16)->minutes();

    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'short@example.com'])
        ->assertOk();
});

test('blocks the sixth accepted attempt within one hour', function () {
    Notification::fake();

    foreach (range(1, 3) as $_) {
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'hour@example.com'])->assertOk();
    }

    $this->travel(16)->minutes();

    foreach (range(1, 2) as $_) {
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'hour@example.com'])->assertOk();
    }

    $response = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'hour@example.com'])
        ->assertTooManyRequests();

    expect((int) $response->headers->get('Retry-After'))->toBeGreaterThan(15 * 60);
});

test('normalizes equivalent email addresses into one limiter identity', function () {
    Notification::fake();
    $variants = ['User@Example.com', ' user@example.com ', 'USER@example.com'];

    foreach ($variants as $index => $email) {
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.'.($index + 1)])
            ->postJson('/api/v1/auth/forgot-password', ['email' => $email])
            ->assertOk();
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.10'])
        ->postJson('/api/v1/auth/forgot-password', ['email' => 'user@example.com'])
        ->assertTooManyRequests();
});

test('same IP cannot bypass protection by rotating email addresses', function () {
    Notification::fake();

    foreach (range(1, 3) as $attempt) {
        $this->withServerVariables(['REMOTE_ADDR' => '10.1.0.1'])
            ->postJson('/api/v1/auth/forgot-password', ['email' => "person{$attempt}@example.com"])
            ->assertOk();
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.1.0.1'])
        ->postJson('/api/v1/auth/forgot-password', ['email' => 'another@example.com'])
        ->assertTooManyRequests();
});

test('different emails and IPs have independent limiter identities', function () {
    Notification::fake();

    foreach (range(1, 4) as $attempt) {
        $this->withServerVariables(['REMOTE_ADDR' => '10.2.0.'.$attempt])
            ->postJson('/api/v1/auth/forgot-password', ['email' => "independent{$attempt}@example.com"])
            ->assertOk();
    }
});

test('rate limited responses do not reveal account existence', function () {
    Notification::fake();
    User::factory()->create(['email' => 'known@example.com']);
    $responses = [];

    foreach ([['known@example.com', '10.3.0.1'], ['missing@example.com', '10.3.0.2']] as [$email, $ip]) {
        foreach (range(1, 3) as $_) {
            $this->withServerVariables(['REMOTE_ADDR' => $ip])
                ->postJson('/api/v1/auth/forgot-password', ['email' => $email])
                ->assertOk();
        }

        $responses[] = $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/api/v1/auth/forgot-password', ['email' => $email])
            ->assertTooManyRequests();
    }

    expect($responses[0]->json())->toBe($responses[1]->json());
});
