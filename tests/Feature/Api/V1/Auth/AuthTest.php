<?php

use App\Models\User;
use Laravel\Sanctum\Sanctum;

test('a user can log in and receive a Sanctum token', function () {
    $user = User::factory()->create([
        'name' => 'John Doe',
        'email' => 'john@example.com',
        'password' => 'password',
    ]);

    $response = $this->postJson('/api/v1/auth/login', [
        'email' => 'john@example.com',
        'password' => 'password',
    ]);

    $response
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('message', 'Login successful.')
        ->assertJsonPath('data.user.id', $user->id)
        ->assertJsonPath('data.user.name', 'John Doe')
        ->assertJsonPath('data.user.email', 'john@example.com')
        ->assertJsonStructure([
            'success',
            'message',
            'data' => ['user' => ['id', 'name', 'email', 'email_verified_at', 'created_at', 'updated_at'], 'token'],
        ])
        ->assertJsonMissingPath('data.user.password');

    expect($response->json('data.token'))->toBeString()->not->toBeEmpty();
});

test('login rejects invalid credentials with the validation contract', function () {
    User::factory()->create([
        'email' => 'john@example.com',
        'password' => 'password',
    ]);

    $this->postJson('/api/v1/auth/login', [
        'email' => 'john@example.com',
        'password' => 'incorrect-password',
    ])
        ->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonPath('message', 'The given data was invalid.')
        ->assertJsonPath('errors.email.0', 'The provided credentials are incorrect.');
});

test('login requires an email address', function () {
    $this->postJson('/api/v1/auth/login', ['password' => 'password'])
        ->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonPath('message', 'The given data was invalid.')
        ->assertJsonStructure(['errors' => ['email']]);
});

test('login requires a password', function () {
    $this->postJson('/api/v1/auth/login', ['email' => 'john@example.com'])
        ->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonPath('message', 'The given data was invalid.')
        ->assertJsonStructure(['errors' => ['password']]);
});

test('an authenticated user can retrieve their profile', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('message', 'User retrieved successfully.')
        ->assertJsonPath('data.id', $user->id)
        ->assertJsonMissingPath('data.password');
});

test('an unauthenticated profile request uses the error contract', function () {
    $this->getJson('/api/v1/auth/me')
        ->assertUnauthorized()
        ->assertJsonPath('success', false)
        ->assertJsonPath('message', 'Unauthenticated.')
        ->assertJsonPath('errors', []);
});

test('an authenticated user can log out and revoke their current token', function () {
    $user = User::factory()->create();
    $token = $user->createToken('test-token');

    $this->withToken($token->plainTextToken)
        ->postJson('/api/v1/auth/logout')
        ->assertOk()
        ->assertJson([
            'success' => true,
            'message' => 'Logout successful.',
            'data' => null,
        ]);

    $this->assertDatabaseMissing('personal_access_tokens', ['id' => $token->accessToken->id]);
});
