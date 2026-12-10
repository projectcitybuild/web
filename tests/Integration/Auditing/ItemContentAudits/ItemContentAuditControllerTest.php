<?php

use App\Http\Routes\RoutesWebAdmin;
use App\Models\Account;
use App\Models\ItemContentAudit;
use App\Models\ItemContentVersion;
use App\Models\Role;
use Illuminate\Support\Str;

function createItemContentAuditAdministrator(): Account
{
    $account = Account::factory()->hasFinishedTotp()->create();
    $role = Role::factory()->create([
        'is_admin' => true,
        'role_type' => 'staff',
    ]);
    $account->roles()->attach($role->id);

    return $account;
}

function createItemContentAuditStaff(): Account
{
    $account = Account::factory()->hasFinishedTotp()->create();
    $role = Role::factory()->staff()->create();
    $account->roles()->attach($role->id);

    return $account;
}

function createItemContentAuditRecord(
    string $content,
    string $moderationStatus,
    array $fields,
    array $findings = [],
    array $auditOverrides = [],
): ItemContentAudit {
    $version = ItemContentVersion::factory()->create([
        'content' => $content,
        'content_fields' => $fields,
        'scan_status' => $moderationStatus,
        'severity' => $findings[0]['severity'] ?? null,
        'findings' => $findings,
    ]);

    return ItemContentAudit::query()->create(array_merge([
        'id' => (string) Str::uuid(),
        'server_id' => $version->server_id,
        'event_id' => (string) Str::uuid(),
        'occurred_at' => now(),
        'player_uuid' => '123e4567-e89b-12d3-a456-426614174000',
        'player_name' => 'ExamplePlayer',
        'content_version_id' => $version->id,
        'object_type' => $version->content_type->value,
        'metadata' => [],
        'moderation_status' => $moderationStatus,
    ], $auditOverrides));
}

it('allows administrators to search retained item content', function () {
    config(['inertia.ssr.enabled' => false]);
    $administrator = createItemContentAuditAdministrator();
    $matching = createItemContentAuditRecord(
        'A clean retained book',
        'clean',
        [
            'book.pages[0]' => 'A clean retained book',
            'book.title' => 'Searchable title',
            'book.author' => 'ExamplePlayer',
        ],
        auditOverrides: [
            'player_name' => 'ExamplePlayer',
            'occurred_at' => now()->subDay(),
        ],
    );
    createItemContentAuditRecord(
        'A flagged retained book',
        'flagged',
        ['book.pages[0]' => 'A flagged retained book'],
        [[
            'field_path' => 'book.pages[0]',
            'category' => 'hate',
            'severity' => 'high',
        ]],
        [
            'player_name' => 'AnotherPlayer',
            'occurred_at' => now()->subDay(),
        ],
    );
    $expiredVersion = ItemContentVersion::factory()->create([
        'content' => null,
        'scan_status' => 'clean',
        'content_fields' => null,
    ]);
    ItemContentAudit::factory()->create([
        'server_id' => $expiredVersion->server_id,
        'content_version_id' => $expiredVersion->id,
        'object_type' => 'book',
        'moderation_status' => 'clean',
        'occurred_at' => now()->subDay(),
    ]);

    $this->actingAs($administrator)
        ->get(route(RoutesWebAdmin::AUDITING_ITEM_CONTENT_AUDITS_INDEX, [
            'player' => 'Example',
            'from' => now()->subDays(2)->toDateString(),
            'to' => now()->toDateString(),
            'content_type' => 'book',
            'moderation_status' => 'clean',
            'content' => 'Searchable title',
        ]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('ItemContentAudits/ItemContentAuditList')
            ->where('records.total', 1)
            ->where('records.data.0.id', $matching->id)
            ->where('records.data.0.moderation_status', 'clean')
            ->where('filters.player', 'Example')
        );
});

it('does not expose retained item content to non-administrative staff', function () {
    config(['inertia.ssr.enabled' => false]);
    $staff = createItemContentAuditStaff();

    $this->actingAs($staff)
        ->get(route(RoutesWebAdmin::AUDITING_ITEM_CONTENT_AUDITS_INDEX))
        ->assertForbidden();
});
