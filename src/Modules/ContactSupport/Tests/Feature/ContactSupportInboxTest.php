<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\ContactSupport\Models\ContactSupport;
use Shared\Domain\Enums\Permission as PermissionName;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

/** @param list<PermissionName> $permissions */
function contactInboxActor(array $permissions = []): User
{
    $user = User::factory()->create();

    foreach ($permissions as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    return $user;
}

function contactInboxStaff(): User
{
    return contactInboxActor([
        PermissionName::ViewAnyContactSupport,
        PermissionName::ViewContactSupport,
        PermissionName::UpdateContactSupport,
        PermissionName::DeleteContactSupport,
        PermissionName::RestoreContactSupport,
        PermissionName::BulkDeleteContactSupport,
        PermissionName::BulkRestoreContactSupport,
    ]);
}

/** @param array<string, mixed> $attributes */
function contactInboxMessage(array $attributes = []): ContactSupport
{
    $message = new ContactSupport;
    $message->forceFill([
        'first_name' => 'Ada',
        'last_name' => 'Lovelace',
        'email' => 'ada@example.com',
        'phone' => '+17135550199',
        'subject' => 'Ceiling leak',
        'message' => 'Water is coming through the ceiling.',
        'sms_consent' => true,
        'sms_consent_ip' => '203.0.113.9',
        'sms_consent_user_agent' => 'SecretAgent/1.0',
        'readed' => false,
        ...$attributes,
    ])->save();

    return $message;
}

/** @return array<string, array{string, string}> */
function contactInboxRoutes(): array
{
    $uuid = '0192f0c0-0000-7000-8000-000000000001';

    return [
        'list' => ['getJson', '/contact-supports'],
        'unread feed' => ['getJson', '/contact-supports/unread'],
        'detail' => ['getJson', "/contact-supports/{$uuid}"],
        'mark read' => ['patchJson', "/contact-supports/{$uuid}/read"],
        'delete' => ['deleteJson', "/contact-supports/{$uuid}"],
        'restore' => ['patchJson', "/contact-supports/{$uuid}/restore"],
        'bulk delete' => ['postJson', '/contact-supports/bulk-delete'],
        'bulk restore' => ['postJson', '/contact-supports/bulk-restore'],
    ];
}

it('returns 401 to a guest', function (string $method, string $url): void {
    $this->{$method}($url)->assertUnauthorized();
})->with(contactInboxRoutes());

it('returns 403 without the permission', function (string $method, string $url): void {
    $this->actingAs(contactInboxActor())->{$method}($url)->assertForbidden();
})->with(contactInboxRoutes());

it('lists rows without the message body, phone or consent evidence', function (): void {
    $message = contactInboxMessage();

    $this->actingAs(contactInboxStaff())
        ->get('/contact-supports')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('ContactSupport/Index')
            ->where('messages.total', 1)
            ->where('messages.data.0.uuid', $message->uuid)
            ->where('messages.data.0.full_name', 'Ada Lovelace')
            ->where('messages.data.0.is_read', false)
            ->missing('messages.data.0.message')
            ->missing('messages.data.0.phone')
            ->missing('messages.data.0.id')
            ->where('canBulkDelete', true));
});

it('filters by read state, deletion and a full-name search', function (): void {
    $unread = contactInboxMessage();
    $read = contactInboxMessage(['first_name' => 'Grace', 'last_name' => 'Hopper', 'readed' => true]);
    $deleted = contactInboxMessage(['first_name' => 'Alan', 'last_name' => 'Turing']);
    $deleted->delete();
    $staff = contactInboxStaff();

    $expected = [
        'filter[status]=unread' => $unread->uuid,
        'filter[status]=read' => $read->uuid,
        'filter[trashed]=1' => $deleted->uuid,
        'search=grace+hopper' => $read->uuid,
    ];

    foreach ($expected as $query => $uuid) {
        $this->actingAs($staff)
            ->get('/contact-supports?'.$query)
            ->assertInertia(fn (Assert $page) => $page
                ->where('messages.total', 1)
                ->where('messages.data.0.uuid', $uuid));
    }
});

it('treats search wildcards as literal text', function (): void {
    contactInboxMessage();

    $this->actingAs(contactInboxStaff())
        ->get('/contact-supports?search=%25')
        ->assertInertia(fn (Assert $page) => $page->where('messages.total', 0));
});

it('returns 422 on a query outside the allowlist', function (string $query): void {
    $this->actingAs(contactInboxStaff())
        ->getJson('/contact-supports?'.$query)
        ->assertUnprocessable();
})->with(['sort=sms_consent_ip', 'filter[status]=spam', 'per_page=1000']);

it('shows one message without the consent IP or user agent, and leaves it unread', function (): void {
    $message = contactInboxMessage();

    $response = $this->actingAs(contactInboxStaff())->get('/contact-supports/'.$message->uuid);

    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('ContactSupport/Show')
        ->where('contact.message', 'Water is coming through the ceiling.')
        ->where('contact.sms_consent', true)
        ->missing('contact.sms_consent_ip')
        ->missing('contact.sms_consent_user_agent')
        ->where('canDelete', true)
        ->where('canRestore', false));

    expect($response->getContent())->not->toContain('203.0.113.9')->not->toContain('SecretAgent')
        ->and($message->refresh()->readed)->toBeFalse();
});

it('marks a message as read and unread again', function (): void {
    $message = contactInboxMessage();
    $staff = contactInboxStaff();

    $this->actingAs($staff)
        ->patch("/contact-supports/{$message->uuid}/read", ['read' => true])
        ->assertRedirect()
        ->assertSessionHas('status', 'Message marked as read.');
    expect($message->refresh()->readed)->toBeTrue();

    $this->actingAs($staff)->patch("/contact-supports/{$message->uuid}/read", ['read' => false]);
    expect($message->refresh()->readed)->toBeFalse();
});

it('rejects marking without a boolean, and marking a deleted message', function (): void {
    $message = contactInboxMessage();
    $staff = contactInboxStaff();

    $this->actingAs($staff)
        ->patchJson("/contact-supports/{$message->uuid}/read", ['read' => 'maybe'])
        ->assertUnprocessable();

    $message->delete();

    $this->actingAs($staff)
        ->patchJson("/contact-supports/{$message->uuid}/read", ['read' => true])
        ->assertNotFound();
});

it('deletes and restores one message, auditing the actor without personal data', function (): void {
    $message = contactInboxMessage();
    $staff = contactInboxStaff();

    $this->actingAs($staff)->delete("/contact-supports/{$message->uuid}")->assertRedirect();
    expect($message->refresh()->trashed())->toBeTrue();
    $this->actingAs($staff)->deleteJson("/contact-supports/{$message->uuid}")->assertNotFound();

    $this->actingAs($staff)->patch("/contact-supports/{$message->uuid}/restore")->assertRedirect();
    expect($message->refresh()->trashed())->toBeFalse();
    $this->actingAs($staff)->patchJson("/contact-supports/{$message->uuid}/restore")->assertNotFound();

    $entries = Activity::query()
        ->where('log_name', 'contact_support')
        ->where('causer_id', $staff->id)
        ->get();

    expect($entries->pluck('event')->all())->toContain('deleted', 'restored')
        ->and($entries->toJson())
        ->not->toContain('Lovelace')
        ->not->toContain('ada@example.com')
        ->not->toContain('ceiling');
});

it('bulk deletes and bulk restores, skipping unknown ids', function (): void {
    $uuids = [contactInboxMessage()->uuid, contactInboxMessage()->uuid, (string) Str::uuid7()];
    $staff = contactInboxStaff();

    $this->actingAs($staff)
        ->post('/contact-supports/bulk-delete', ['uuids' => $uuids])
        ->assertSessionHas('status', '2 messages deleted.');
    expect(ContactSupport::query()->count())->toBe(0);

    $this->actingAs($staff)
        ->post('/contact-supports/bulk-restore', ['uuids' => $uuids])
        ->assertSessionHas('status', '2 messages restored.');
    expect(ContactSupport::query()->count())->toBe(2);
});

it('returns 422 on an invalid bulk selection', function (string $url, array $uuids): void {
    $this->actingAs(contactInboxStaff())
        ->postJson($url, ['uuids' => $uuids])
        ->assertUnprocessable();
})->with(['/contact-supports/bulk-delete', '/contact-supports/bulk-restore'])
    ->with(['empty' => [[]], 'not a uuid' => [['1']]]);

it('feeds only live unread messages, without contact details', function (): void {
    $waiting = contactInboxMessage();
    contactInboxMessage(['readed' => true]);
    contactInboxMessage()->delete();

    $this->actingAs(contactInboxStaff())
        ->getJson('/contact-supports/unread')
        ->assertOk()
        ->assertJsonPath('count', 1)
        ->assertJsonPath('latest.0.uuid', $waiting->uuid)
        ->assertJsonPath('latest.0.full_name', 'Ada Lovelace')
        ->assertJsonMissingPath('latest.0.email')
        ->assertJsonMissingPath('latest.0.phone')
        ->assertJsonMissingPath('latest.0.message');
});

it('previews at most five unread messages while counting them all', function (): void {
    foreach (range(1, 7) as $ignored) {
        contactInboxMessage();
    }

    $this->actingAs(contactInboxStaff())
        ->getJson('/contact-supports/unread')
        ->assertJsonPath('count', 7)
        ->assertJsonCount(5, 'latest');
});

it('does not let the polled badge keep an idle session alive', function (): void {
    $staff = contactInboxStaff();
    $before = now()->getTimestamp() - 100;

    $this->actingAs($staff)
        ->withSession(['auth.last_activity_at' => $before])
        ->getJson('/contact-supports/unread')
        ->assertOk()
        ->assertSessionHas('auth.last_activity_at', $before);

    $this->actingAs($staff)->get('/contact-supports')->assertOk();

    expect(session('auth.last_activity_at'))->toBeGreaterThan($before);
});

it('grants the inbox to ADMIN and SUPER_ADMIN on fresh and existing installs', function (): void {
    $this->seed(RolePermissionSeeder::class);

    $inboxIsGranted = fn (string $role): bool => Role::query()
        ->where('name', $role)
        ->firstOrFail()
        ->hasAllPermissions([
            PermissionName::ViewAnyContactSupport->value,
            PermissionName::BulkRestoreContactSupport->value,
        ]);

    expect($inboxIsGranted('ADMIN'))->toBeTrue()
        ->and($inboxIsGranted('SUPER_ADMIN'))->toBeTrue()
        ->and($inboxIsGranted('MANAGER'))->toBeFalse();

    // An install from before the inbox existed.
    Permission::query()->where('name', 'like', '%CONTACT_SUPPORT')->delete();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->seed(RolePermissionSeeder::class);

    expect($inboxIsGranted('ADMIN'))->toBeTrue()
        ->and($inboxIsGranted('SUPER_ADMIN'))->toBeTrue()
        ->and($inboxIsGranted('MANAGER'))->toBeFalse();
});
