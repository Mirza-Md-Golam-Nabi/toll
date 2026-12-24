<?php

use App\Enums\AuditEvent;
use App\Enums\ShiftStatus;
use App\Models\AuditLog;
use App\Models\ShiftSession;
use App\Models\TollTransaction;
use App\Services\RetentionService;
use App\Support\Settings;

beforeEach(function () {
    $this->setup = tollSetup();
    Settings::set(['retention_enabled' => true, 'retention_days' => 7]);
});

/** A closed shift session with tickets issued on the given day. */
function closedSessionWithTickets(object $setup, string $issuedAt, int $count = 1): ShiftSession
{
    $session = ShiftSession::factory()->create([
        'booth_id' => $setup->booth->id,
        'shift_id' => $setup->shift->id,
        'user_id' => $setup->operator->id,
        'status' => ShiftStatus::Closed,
        'closed_at' => $issuedAt,
    ]);

    TollTransaction::factory()->count($count)->create([
        'shift_session_id' => $session->id,
        'vehicle_category_id' => $setup->car->id,
        'issued_at' => $issuedAt,
    ]);

    return $session;
}

it('deletes tickets older than the retention window and keeps recent ones', function () {
    closedSessionWithTickets($this->setup, now()->subDays(10)->toDateTimeString(), 3);
    closedSessionWithTickets($this->setup, now()->subDays(2)->toDateTimeString(), 2);

    $deleted = app(RetentionService::class)->pruneExpired();

    expect($deleted)->toBe(3)
        ->and(TollTransaction::count())->toBe(2);
});

it('never deletes tickets of a running shift, however old', function () {
    $open = ShiftSession::factory()->create([
        'booth_id' => $this->setup->booth->id,
        'shift_id' => $this->setup->shift->id,
        'user_id' => $this->setup->operator->id,
        'status' => ShiftStatus::Open,
    ]);
    TollTransaction::factory()->create([
        'shift_session_id' => $open->id,
        'vehicle_category_id' => $this->setup->car->id,
        'issued_at' => now()->subDays(30),
    ]);

    app(RetentionService::class)->pruneExpired();

    expect(TollTransaction::count())->toBe(1);
});

it('keeps the shift summary and records one audit entry when pruning', function () {
    $session = closedSessionWithTickets($this->setup, now()->subDays(20)->toDateTimeString(), 4);

    app(RetentionService::class)->pruneExpired();

    expect(ShiftSession::whereKey($session->id)->exists())->toBeTrue()
        ->and(AuditLog::where('event', AuditEvent::Deleted)->count())->toBe(1);
});

it('deletes every ticket of one closed shift on request', function () {
    $session = closedSessionWithTickets($this->setup, now()->toDateTimeString(), 5);

    $deleted = app(RetentionService::class)->purgeSession($session, $this->setup->manager);

    expect($deleted)->toBe(5)
        ->and(TollTransaction::count())->toBe(0)
        ->and(ShiftSession::whereKey($session->id)->exists())->toBeTrue();
});

it('refuses to delete tickets of a running shift by hand', function () {
    $open = ShiftSession::factory()->create([
        'booth_id' => $this->setup->booth->id,
        'shift_id' => $this->setup->shift->id,
        'user_id' => $this->setup->operator->id,
        'status' => ShiftStatus::Open,
    ]);
    TollTransaction::factory()->create([
        'shift_session_id' => $open->id,
        'vehicle_category_id' => $this->setup->car->id,
        'issued_at' => now(),
    ]);

    $deleted = app(RetentionService::class)->purgeSession($open, $this->setup->manager);

    expect($deleted)->toBe(0)
        ->and(TollTransaction::count())->toBe(1);
});

it('deletes shift sessions older than the retention window and keeps recent ones', function () {
    $old = closedSessionWithTickets($this->setup, now()->subDays(10)->toDateTimeString(), 3);
    $recent = closedSessionWithTickets($this->setup, now()->subDays(2)->toDateTimeString(), 2);

    $retention = app(RetentionService::class);
    $retention->pruneExpired();
    $deleted = $retention->pruneExpiredSessions();

    expect($deleted)->toBe(1)
        ->and(ShiftSession::whereKey($old->id)->exists())->toBeFalse()
        ->and(ShiftSession::whereKey($recent->id)->exists())->toBeTrue();
});

it('follows the number of days the admin sets', function () {
    Settings::set(['retention_days' => 10]);
    $kept = closedSessionWithTickets($this->setup, now()->subDays(8)->toDateTimeString());
    $expired = closedSessionWithTickets($this->setup, now()->subDays(12)->toDateTimeString());

    $retention = app(RetentionService::class);
    $retention->pruneExpired();
    $retention->pruneExpiredSessions();

    expect(ShiftSession::whereKey($kept->id)->exists())->toBeTrue()
        ->and(ShiftSession::whereKey($expired->id)->exists())->toBeFalse();
});

it('never deletes a running shift session, however old', function () {
    $open = ShiftSession::factory()->create([
        'booth_id' => $this->setup->booth->id,
        'shift_id' => $this->setup->shift->id,
        'user_id' => $this->setup->operator->id,
        'status' => ShiftStatus::Open,
        'opened_at' => now()->subDays(30),
    ]);

    app(RetentionService::class)->pruneExpiredSessions();

    expect(ShiftSession::whereKey($open->id)->exists())->toBeTrue();
});

it('keeps an old shift session while it still has tickets', function () {
    $session = closedSessionWithTickets($this->setup, now()->subDays(10)->toDateTimeString(), 2);

    $deleted = app(RetentionService::class)->pruneExpiredSessions();

    expect($deleted)->toBe(0)
        ->and(ShiftSession::whereKey($session->id)->exists())->toBeTrue();
});

it('deletes one closed shift session with its tickets on request', function () {
    $session = closedSessionWithTickets($this->setup, now()->toDateTimeString(), 4);

    $deleted = app(RetentionService::class)->deleteSession($session, $this->setup->manager);

    expect($deleted)->toBeTrue()
        ->and(ShiftSession::whereKey($session->id)->exists())->toBeFalse()
        ->and(TollTransaction::count())->toBe(0)
        ->and(AuditLog::where('event', AuditEvent::Deleted)->count())->toBe(1);
});

it('refuses to delete a running shift session by hand', function () {
    $open = ShiftSession::factory()->create([
        'booth_id' => $this->setup->booth->id,
        'shift_id' => $this->setup->shift->id,
        'user_id' => $this->setup->operator->id,
        'status' => ShiftStatus::Open,
    ]);

    $deleted = app(RetentionService::class)->deleteSession($open, $this->setup->manager);

    expect($deleted)->toBeFalse()
        ->and(ShiftSession::whereKey($open->id)->exists())->toBeTrue();
});

/** An audit log entry written the given number of days ago. */
function auditEntryDaysAgo(int $days, ?string $syncedAt = null): AuditLog
{
    return AuditLog::query()->create([
        'event' => AuditEvent::Deleted,
        'created_at' => now()->subDays($days),
        'synced_at' => $syncedAt,
    ]);
}

it('deletes audit log entries older than the retention window and keeps recent ones', function () {
    $old = auditEntryDaysAgo(10);
    $recent = auditEntryDaysAgo(2);

    $deleted = app(RetentionService::class)->pruneExpiredAuditLogs();

    expect($deleted)->toBe(1)
        ->and(AuditLog::whereKey($old->id)->exists())->toBeFalse()
        ->and(AuditLog::whereKey($recent->id)->exists())->toBeTrue();
});

it('keeps audit log entries a syncing booth has not delivered yet', function () {
    config(['toll.mode' => 'booth', 'toll.sync.central_url' => 'http://central.test', 'toll.sync.token' => 'x']);
    $unsynced = auditEntryDaysAgo(10);
    $synced = auditEntryDaysAgo(10, now()->subDays(9)->toDateTimeString());

    app(RetentionService::class)->pruneExpiredAuditLogs();

    expect(AuditLog::whereKey($unsynced->id)->exists())->toBeTrue()
        ->and(AuditLog::whereKey($synced->id)->exists())->toBeFalse();
});

it('prunes tickets, shift sessions and audit logs from the daily command', function () {
    $session = closedSessionWithTickets($this->setup, now()->subDays(10)->toDateTimeString(), 2);
    $old = auditEntryDaysAgo(10);

    $this->artisan('toll:prune')->assertSuccessful();

    expect(TollTransaction::count())->toBe(0)
        ->and(ShiftSession::whereKey($session->id)->exists())->toBeFalse()
        ->and(AuditLog::whereKey($old->id)->exists())->toBeFalse();
});

it('removes the stored ticket issue and reprint audit entries and keeps the rest', function () {
    foreach ([AuditEvent::TicketIssued, AuditEvent::TicketReprinted, AuditEvent::TicketVoided] as $event) {
        AuditLog::query()->create(['event' => $event]);
    }

    $migration = require database_path('migrations/2026_12_24_215947_delete_ticket_print_audit_logs.php');
    $migration->up();

    expect(AuditLog::query()->whereIn('event', [AuditEvent::TicketIssued, AuditEvent::TicketReprinted])->count())->toBe(0)
        ->and(AuditLog::query()->where('event', AuditEvent::TicketVoided)->count())->toBe(1);
});

/** A running shift session opened the given number of days ago, with tickets issued when it opened. */
function openSessionDaysAgo(object $setup, int $days, int $tickets = 0, ?string $syncedAt = null): ShiftSession
{
    $session = ShiftSession::factory()->create([
        'booth_id' => $setup->booth->id,
        'shift_id' => $setup->shift->id,
        'user_id' => $setup->operator->id,
        'status' => ShiftStatus::Open,
        'opened_at' => now()->subDays($days),
        'closed_at' => null,
    ]);

    TollTransaction::factory()->count($tickets)->create([
        'shift_session_id' => $session->id,
        'vehicle_category_id' => $setup->car->id,
        'issued_at' => now()->subDays($days),
        'synced_at' => $syncedAt,
    ]);

    return $session;
}

it('closes and deletes a shift left running since before the retention window', function () {
    $stale = openSessionDaysAgo($this->setup, 10, 3);

    $deleted = app(RetentionService::class)->pruneStaleSessions();

    expect($deleted)->toBe(1)
        ->and(ShiftSession::whereKey($stale->id)->exists())->toBeFalse()
        ->and(TollTransaction::count())->toBe(0)
        ->and(AuditLog::where('event', AuditEvent::ShiftClosed)->where('auditable_id', $stale->id)->exists())->toBeTrue();
});

it('leaves a shift running that opened inside the retention window', function () {
    $running = openSessionDaysAgo($this->setup, 2, 1);

    $deleted = app(RetentionService::class)->pruneStaleSessions();

    expect($deleted)->toBe(0)
        ->and($running->fresh()->status)->toBe(ShiftStatus::Open)
        ->and(TollTransaction::count())->toBe(1);
});

it('only closes a stale shift on a syncing booth until its tickets reach central', function () {
    config(['toll.mode' => 'booth', 'toll.sync.central_url' => 'http://central.test', 'toll.sync.token' => 'x']);
    $stale = openSessionDaysAgo($this->setup, 10, 2);

    $deleted = app(RetentionService::class)->pruneStaleSessions();

    expect($deleted)->toBe(0)
        ->and($stale->fresh()->status)->toBe(ShiftStatus::Closed)
        ->and(TollTransaction::count())->toBe(2);
});

it('closes and deletes stale running shifts from the daily command', function () {
    $stale = openSessionDaysAgo($this->setup, 10, 2);
    $running = openSessionDaysAgo($this->setup, 1, 1);

    $this->artisan('toll:prune')->assertSuccessful();

    expect(ShiftSession::whereKey($stale->id)->exists())->toBeFalse()
        ->and(ShiftSession::whereKey($running->id)->exists())->toBeTrue()
        ->and(TollTransaction::count())->toBe(1);
});
