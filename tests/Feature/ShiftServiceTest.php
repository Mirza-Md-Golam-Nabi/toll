<?php

use App\Enums\AuditEvent;
use App\Enums\ShiftStatus;
use App\Exceptions\TollException;
use App\Models\AuditLog;
use App\Models\MobileDevice;
use App\Models\Shift;
use App\Models\ShiftSession;
use App\Models\User;
use App\Services\ShiftService;
use App\Services\TollTransactionService;

beforeEach(function () {
    $this->setup = tollSetup();
});

it('allows only one open shift per booth', function () {
    openShift($this->setup);
    $other = User::factory()->operator($this->setup->booth)->create();

    app(ShiftService::class)->open($other, $this->setup->shift);
})->throws(TollException::class);

it('opens every shift with no opening cash', function () {
    expect(openShift($this->setup)->opening_cash)->toBe('0.00');
});

it('closes a shift without any cash and leaves it awaiting the collection', function () {
    $session = openShift($this->setup);
    $service = app(TollTransactionService::class);
    $service->issue($this->setup->operator, $this->setup->car);
    $service->issue($this->setup->operator, $this->setup->car);

    $closed = app(ShiftService::class)->close($session, $this->setup->operator);

    expect($closed->status)->toBe(ShiftStatus::Closed)
        ->and($closed->expected_cash)->toBe('100.00')
        ->and($closed->transaction_count)->toBe(2)
        ->and($closed->declared_cash)->toBeNull()
        ->and($closed->cash_difference)->toBeNull()
        ->and(ShiftSession::query()->awaitingCash()->pluck('id')->all())->toBe([$session->id]);
});

it('reconciles the collected cash a manager enters, and lets it be corrected', function () {
    $session = openShift($this->setup);
    app(TollTransactionService::class)->issue($this->setup->operator, $this->setup->car);
    app(TollTransactionService::class)->issue($this->setup->operator, $this->setup->car);
    $service = app(ShiftService::class);
    $service->close($session, $this->setup->operator);

    $recorded = $service->recordCash($session->fresh(), 90, 'Short by 10', $this->setup->manager);

    expect($recorded->declared_cash)->toBe('90.00')
        ->and($recorded->cash_difference)->toBe('-10.00')
        ->and(ShiftSession::query()->awaitingCash()->exists())->toBeFalse();

    $corrected = $service->recordCash($recorded, 100, null, $this->setup->manager);

    expect($corrected->cash_difference)->toBe('0.00')
        ->and(AuditLog::query()->where('event', AuditEvent::ShiftCashRecorded)->count())->toBe(2);
});

it('refuses the collected cash of a shift that is still open', function () {
    app(ShiftService::class)->recordCash(openShift($this->setup), 100, null, $this->setup->manager);
})->throws(TollException::class);

it('lets the central server enter the cash of phone shifts only', function () {
    $session = openShift($this->setup);
    app(ShiftService::class)->close($session, $this->setup->operator);
    config(['toll.mode' => 'central']);

    expect($session->fresh()->isOwnedHere())->toBeFalse();

    $session->update(['mobile_device_id' => MobileDevice::factory()->create()->id]);

    expect($session->fresh()->isOwnedHere())->toBeTrue();
});

it('detects the shift that covers an overnight time', function () {
    $night = Shift::factory()->create(['name' => 'Night', 'start_time' => '22:00:00', 'end_time' => '06:00:00', 'sort_order' => 0]);

    expect($night->covers(now()->setTime(23, 30)))->toBeTrue()
        ->and($night->covers(now()->setTime(3, 0)))->toBeTrue()
        ->and($night->covers(now()->setTime(12, 0)))->toBeFalse();
});
