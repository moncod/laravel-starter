<?php

use App\Jobs\SendPushNotification;
use App\Models\User;
use App\Notifications\AppNotification;
use App\Services\Notifications\NotificationService;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

function notificationHeaders(User $user): array
{
    return ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];
}

function notifyUser(User $user, string $title = 'System update'): string
{
    $notification = new AppNotification('system', $title, 'Something changed.', ['route' => '/notifications']);
    $notification->id = (string) Str::uuid();
    $user->notifyNow($notification);

    return $notification->id;
}

test('authenticated user lists only their paginated notifications', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    notifyUser($user, 'Mine');
    notifyUser($other, 'Not mine');

    $this->getJson('/api/v1/notifications?per_page=1', notificationHeaders($user))
        ->assertOk()
        ->assertJsonPath('data.0.title', 'Mine')
        ->assertJsonMissing(['title' => 'Not mine'])
        ->assertJsonPath('meta.per_page', 1)
        ->assertJsonPath('meta.total', 1);
});

test('notification pagination is newest first, supports later pages, and caps page size', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $baseTime = now()->subHour();

    foreach (range(1, 25) as $index) {
        $id = notifyUser($user, "Notice {$index}");
        $user->notifications()->whereKey($id)->update([
            'created_at' => $baseTime->addMinutes($index),
        ]);
    }
    notifyUser($other, 'Foreign notice');

    $this->getJson('/api/v1/notifications?page=1&per_page=10', notificationHeaders($user))
        ->assertOk()
        ->assertJsonCount(10, 'data')
        ->assertJsonPath('data.0.title', 'Notice 25')
        ->assertJsonPath('data.9.title', 'Notice 16')
        ->assertJsonPath('meta.current_page', 1)
        ->assertJsonPath('meta.last_page', 3)
        ->assertJsonPath('meta.per_page', 10)
        ->assertJsonPath('meta.total', 25)
        ->assertJsonMissing(['title' => 'Foreign notice']);

    $this->getJson('/api/v1/notifications?page=2&per_page=10', notificationHeaders($user))
        ->assertOk()
        ->assertJsonCount(10, 'data')
        ->assertJsonPath('data.0.title', 'Notice 15')
        ->assertJsonPath('meta.current_page', 2);

    $this->getJson('/api/v1/notifications?per_page=500', notificationHeaders($user))
        ->assertOk()
        ->assertJsonPath('meta.per_page', 100);
});

test('unread count and read operations are scoped to the authenticated user', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $ownId = notifyUser($user);
    $otherId = notifyUser($other);

    $this->getJson('/api/v1/notifications/unread-count', notificationHeaders($user))
        ->assertOk()
        ->assertJsonPath('data.count', 1);

    $this->patchJson("/api/v1/notifications/{$otherId}/read", [], notificationHeaders($user))
        ->assertNotFound();

    $this->patchJson("/api/v1/notifications/{$ownId}/read", [], notificationHeaders($user))
        ->assertOk()
        ->assertJsonPath('data.is_read', true);
});

test('mark all read affects only current user', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    notifyUser($user);
    $otherId = notifyUser($other);

    $this->postJson('/api/v1/notifications/read-all', [], notificationHeaders($user))->assertOk();

    expect($user->fresh()->unreadNotifications()->count())->toBe(0)
        ->and($other->notifications()->whereKey($otherId)->first()->read_at)->toBeNull();
});

test('notification service stores history and queues push delivery', function () {
    Queue::fake();
    $user = User::factory()->create();

    app(NotificationService::class)->send(
        $user,
        'security',
        'Account update',
        'Your account was updated.',
        ['route' => '/notifications'],
    );

    expect($user->notifications()->count())->toBe(1);
    Queue::assertPushed(SendPushNotification::class, fn (SendPushNotification $job): bool => $job->userId === $user->id);
});

test('notification endpoints require authentication', function () {
    $this->getJson('/api/v1/notifications')->assertUnauthorized();
    $this->getJson('/api/v1/notifications/unread-count')->assertUnauthorized();
    $this->postJson('/api/v1/notifications/read-all')->assertUnauthorized();
});
