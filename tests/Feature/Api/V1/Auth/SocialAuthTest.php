<?php

use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Auth\IdentityTokenVerifier;
use App\Services\Auth\ProviderIdentity;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

beforeEach(function () {
    $this->identity = new ProviderIdentity('provider-subject', 'social@example.com', 'Social User', true);
    $verifier = Mockery::mock(IdentityTokenVerifier::class);
    $verifier->shouldReceive('verify')->andReturnUsing(fn () => $this->identity);
    $this->app->instance(IdentityTokenVerifier::class, $verifier);
});

test('google login links an existing verified-email user and returns a Sanctum token', function () {
    $user = User::factory()->create(['email' => 'social@example.com']);

    $response = $this->postJson('/api/v1/auth/google', ['id_token' => 'valid-token']);

    $response->assertOk()
        ->assertJsonPath('data.user.id', $user->id)
        ->assertJsonStructure(['data' => ['user', 'token']]);
    expect($response->json('data.token'))->toBeString()->not->toBeEmpty();
    $this->assertDatabaseHas('social_accounts', [
        'user_id' => $user->id,
        'provider' => 'google',
        'provider_user_id' => 'provider-subject',
    ]);
});

test('google login creates a local user without a provider password', function () {
    $response = $this->postJson('/api/v1/auth/google', ['id_token' => 'valid-token']);

    $response->assertOk()->assertJsonPath('data.user.email', 'social@example.com');
    $user = User::query()->where('email', 'social@example.com')->firstOrFail();
    expect(Hash::check('valid-token', $user->password))->toBeFalse();
});

test('apple login links an existing user', function () {
    $user = User::factory()->create(['email' => 'social@example.com']);

    $this->postJson('/api/v1/auth/apple', [
        'id_token' => 'valid-token',
        'nonce' => 'raw-nonce',
    ])->assertOk()->assertJsonPath('data.user.id', $user->id);
});

test('apple login creates a user and preserves first-authorization name', function () {
    $this->identity = new ProviderIdentity('apple-subject', 'relay@privaterelay.appleid.com', null, true);

    $this->postJson('/api/v1/auth/apple', [
        'id_token' => 'valid-token',
        'name' => 'Apple Person',
    ])->assertOk()->assertJsonPath('data.user.name', 'Apple Person');
});

test('invalid identity token uses the validation error contract', function () {
    $verifier = Mockery::mock(IdentityTokenVerifier::class);
    $verifier->shouldReceive('verify')->andThrow(new RuntimeException('The provider identity token is invalid.'));
    $this->app->instance(IdentityTokenVerifier::class, $verifier);

    $this->postJson('/api/v1/auth/google', ['id_token' => 'invalid'])
        ->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonPath('errors.id_token.0', 'The provider identity token is invalid.');
});

test('repeated provider login reuses one social identity', function () {
    $first = $this->postJson('/api/v1/auth/google', ['id_token' => 'valid-token'])->json('data.user.id');
    $second = $this->postJson('/api/v1/auth/google', ['id_token' => 'valid-token']);

    $second->assertOk()->assertJsonPath('data.user.id', $first);
    expect(SocialAccount::query()->count())->toBe(1);
});

test('social Sanctum token authenticates a protected route', function () {
    $token = $this->postJson('/api/v1/auth/google', ['id_token' => 'valid-token'])->json('data.token');

    $this->withToken($token)->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.email', 'social@example.com');
});
