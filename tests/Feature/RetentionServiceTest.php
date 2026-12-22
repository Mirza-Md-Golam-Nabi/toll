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
