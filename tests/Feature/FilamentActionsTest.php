<?php

use App\Enums\ShiftStatus;
use App\Enums\TransactionStatus;
use App\Filament\Pages\TollCollection;
use App\Filament\Resources\ShiftSessions\Pages\ListShiftSessions;
use App\Filament\Resources\TollTransactions\Pages\ListTollTransactions;
use App\Filament\Widgets\CategoryChart;
use App\Filament\Widgets\LatestShiftSessions;
use App\Filament\Widgets\LatestTickets;
use App\Filament\Widgets\RevenueChart;
use App\Filament\Widgets\ShiftsAwaitingCash;
use App\Filament\Widgets\TollStatsOverview;
use App\Models\ShiftSession;
use App\Models\TollTransaction;
use App\Models\User;
use App\Services\ShiftService;
use App\Services\TollTransactionService;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

beforeEach(function () {
    $this->setup = tollSetup();
});

it('renders every dashboard widget for the super admin', function (string $widget) {
    openShift($this->setup);
    app(TollTransactionService::class)->issue($this->setup->operator, $this->setup->car);
    app(TollTransactionService::class)->issue($this->setup->operator, $this->setup->car);

    $this->actingAs(User::factory()->superAdmin()->create());

    Livewire::test($widget)->assertOk();
})->with([TollStatsOverview::class, RevenueChart::class, CategoryChart::class, LatestTickets::class, ShiftsAwaitingCash::class, LatestShiftSessions::class]);

it('shows the latest shift sessions on the dashboard to the super admin only', function () {
    $session = openShift($this->setup);

    $this->actingAs($this->setup->manager);
    expect(LatestShiftSessions::canView())->toBeFalse()
        ->and(ShiftsAwaitingCash::canView())->toBeTrue();

    $this->actingAs($this->setup->operator);
    expect(LatestShiftSessions::canView())->toBeFalse();

    $this->actingAs(User::factory()->superAdmin()->create());
    expect(LatestShiftSessions::canView())->toBeTrue()
        ->and(ShiftsAwaitingCash::canView())->toBeTrue();

    Livewire::test(LatestShiftSessions::class)
        ->assertCanSeeTableRecords([$session])
        ->assertSee(__('View all'));
});

it('opens and closes a shift from the collection screen without asking for cash', function () {
    $this->actingAs($this->setup->operator);

    Livewire::test(TollCollection::class)
        ->callAction('openShift', data: ['shift_id' => $this->setup->shift->id])
        ->assertHasNoFormErrors()
        ->call('issue', $this->setup->car->id)
        ->callAction('closeShift')
        ->assertHasNoFormErrors();

    expect(ShiftSession::query()->sole())
        ->status->toBe(ShiftStatus::Closed)
        ->opening_cash->toBe('0.00')
        ->expected_cash->toBe('50.00')
        ->declared_cash->toBeNull();
});

it('lets the plaza manager enter the collected cash from the dashboard', function () {
    $session = openShift($this->setup);
    app(TollTransactionService::class)->issue($this->setup->operator, $this->setup->car);
    app(ShiftService::class)->close($session, $this->setup->operator);
    $this->actingAs($this->setup->manager);

    Livewire::test(ShiftsAwaitingCash::class)
        ->assertCanSeeTableRecords([$session])
        ->callAction(TestAction::make('recordCash')->table($session), data: ['declared_cash' => 45])
        ->assertHasNoFormErrors()
        ->assertCanNotSeeTableRecords([$session]);

    expect($session->fresh())
        ->declared_cash->toBe('45.00')
        ->cash_difference->toBe('-5.00');
});

it('keeps the collected cash away from the booth operator', function () {
    $session = openShift($this->setup);
    app(ShiftService::class)->close($session, $this->setup->operator);
    $this->actingAs($this->setup->operator);

    expect(ShiftsAwaitingCash::canView())->toBeFalse()
        ->and($this->setup->operator->can('recordCash', $session->fresh()))->toBeFalse()
        ->and($this->setup->manager->can('recordCash', $session->fresh()))->toBeTrue();
});

it('lets the super admin delete a closed shift session with its tickets', function () {
    $session = openShift($this->setup);
    app(TollTransactionService::class)->issue($this->setup->operator, $this->setup->car);
    app(ShiftService::class)->close($session, $this->setup->operator);
    $this->actingAs(User::factory()->superAdmin()->create());

    Livewire::test(ListShiftSessions::class)
        ->callAction(TestAction::make('deleteSession')->table($session))
        ->assertCanNotSeeTableRecords([$session]);

    expect(ShiftSession::whereKey($session->id)->exists())->toBeFalse()
        ->and(TollTransaction::count())->toBe(0);
});

it('never offers to delete a running shift session or to users without the permission', function () {
    $open = openShift($this->setup);
    $closed = ShiftSession::factory()->create([
        'booth_id' => $this->setup->booth->id,
        'shift_id' => $this->setup->shift->id,
        'user_id' => $this->setup->operator->id,
        'status' => ShiftStatus::Closed,
    ]);
    $admin = User::factory()->superAdmin()->create();

    expect($admin->can('delete', $open))->toBeFalse()
        ->and($admin->can('delete', $closed))->toBeTrue()
        ->and($this->setup->manager->can('delete', $closed))->toBeFalse();
});

it('voids a ticket from the table only with the manager PIN', function () {
    openShift($this->setup);
    $ticket = app(TollTransactionService::class)->issue($this->setup->operator, $this->setup->car);

    $this->actingAs($this->setup->operator);

    // A wrong PIN halts the action: the modal stays open and nothing changes.
    Livewire::test(ListTollTransactions::class)
        ->callAction(TestAction::make('void')->table($ticket), data: [
            'reason' => 'Duplicate print',
            'approver_id' => $this->setup->manager->id,
            'approval_pin' => '9999',
        ])
        ->assertActionMounted(TestAction::make('void')->table($ticket));
    expect($ticket->fresh()->status)->toBe(TransactionStatus::Paid);

    Livewire::test(ListTollTransactions::class)->callAction(TestAction::make('void')->table($ticket), data: [
        'reason' => 'Duplicate print',
        'approver_id' => $this->setup->manager->id,
        'approval_pin' => '1234',
    ]);
    expect($ticket->fresh()->status)->toBe(TransactionStatus::Voided);
});
