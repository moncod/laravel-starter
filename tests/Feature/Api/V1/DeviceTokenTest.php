<?php

use App\Models\DeviceToken;
use App\Models\User;

function deviceHeaders(User $user): array
{
    return ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];
}

test('authenticated user registers a device token idempotently', function () {
    $user = User::factory()->create();
    $payload = ['token' => 'fcm-token-1', 'platform' => 'android', 'device_name' => 'Pixel'];

    $this->postJson('/api/v1/device-tokens', $payload, deviceHeaders($user))->assertOk();
    $this->postJson('/api/v1/device-tokens', $payload, deviceHeaders($user))->assertOk();

    expect(DeviceToken::query()->count())->toBe(1)
        ->and(DeviceToken::query()->first()->user_id)->toBe($user->id);
});

test('registering an existing token safely transfers ownership', function () {
    $first = User::factory()->create();
    $second = User::factory()->create();
    DeviceToken::query()->create([
        'user_id' => $first->id,
        'token' => 'shared-device-token',
        'platform' => 'ios',
    ]);

    $this->postJson('/api/v1/device-tokens', [
        'token' => 'shared-device-token',
        'platform' => 'android',
    ], deviceHeaders($second))->assertOk();

    $token = DeviceToken::query()->sole();
    expect($token->user_id)->toBe($second->id)
        ->and($token->platform)->toBe('android');
});

test('user can remove own token but not another users token', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    DeviceToken::query()->create(['user_id' => $user->id, 'token' => 'own', 'platform' => 'ios']);
    DeviceToken::query()->create(['user_id' => $other->id, 'token' => 'other', 'platform' => 'ios']);

    $this->deleteJson('/api/v1/device-tokens', ['token' => 'other'], deviceHeaders($user))->assertOk();
    $this->deleteJson('/api/v1/device-tokens', ['token' => 'own'], deviceHeaders($user))->assertOk();

    expect(DeviceToken::query()->where('token', 'own')->exists())->toBeFalse()
        ->and(DeviceToken::query()->where('token', 'other')->exists())->toBeTrue();
});

test('device token endpoints require authentication and validate platform', function () {
    $this->postJson('/api/v1/device-tokens', ['token' => 'token', 'platform' => 'android'])
        ->assertUnauthorized();

    $user = User::factory()->create();
    $this->postJson('/api/v1/device-tokens', ['token' => 'token', 'platform' => 'web'], deviceHeaders($user))
        ->assertUnprocessable()
        ->assertJsonStructure(['errors' => ['platform']]);
});
