<?php

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\Reports;
use App\Filament\Pages\Settings;
use App\Filament\Pages\TollCollection;
use App\Filament\Resources\AuditLogs\AuditLogResource;
use App\Filament\Resources\Booths\BoothResource;
use App\Filament\Resources\Roles\RoleResource;
use App\Filament\Resources\Shifts\ShiftResource;
use App\Filament\Resources\ShiftSessions\Pages\ListShiftSessions;
use App\Filament\Resources\ShiftSessions\Pages\ViewShiftSession;
use App\Filament\Resources\ShiftSessions\ShiftSessionResource;
use App\Filament\Resources\TollTransactions\Pages\ListTollTransactions;
use App\Filament\Resources\TollTransactions\TollTransactionResource;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Resources\VehicleCategories\VehicleCategoryResource;
use App\Filament\Resources\Vehicles\VehicleResource;
use App\Models\Role;
use App\Models\ShiftSession;
use App\Models\TollTransaction;
use App\Models\User;
use App\Models\VehicleCategory;
use App\Services\RolePermissionService;
use App\Services\ShiftService;
use App\Services\TollTransactionService;
use Livewire\Livewire;

beforeEach(function () {
    $this->setup = tollSetup();
    openShift($this->setup);

    // Several rows so lazy-loading violations (N+1) would throw.
    VehicleCategory::factory()->withRate(20)->count(2)->create();
    foreach (range(1, 3) as $i) {
        app(TollTransactionService::class)->issue($this->setup->operator, $this->setup->car, "DHAKA-KA 11-000{$i}");
    }
});

it('renders every resource and page for a super admin without N+1 queries', function (string $url) {
    $this->actingAs(User::factory()->superAdmin()->create())
        ->get($url)
        ->assertOk();
})->with([
    'dashboard' => fn () => Dashboard::getUrl(),
    'reports' => fn () => Reports::getUrl(),
    'settings' => fn () => Settings::getUrl(),
    'tickets' => fn () => TollTransactionResource::getUrl(),
    'ticket view' => fn () => TollTransactionResource::getUrl('view', ['record' => TollTransaction::query()->first()]),
    'shift sessions' => fn () => ShiftSessionResource::getUrl(),
    'categories' => fn () => VehicleCategoryResource::getUrl(),
    'category edit' => fn () => VehicleCategoryResource::getUrl('edit', ['record' => VehicleCategory::query()->first()]),
    'vehicles' => fn () => VehicleResource::getUrl(),
    'shifts' => fn () => ShiftResource::getUrl(),
    'booths' => fn () => BoothResource::getUrl(),
    'users' => fn () => UserResource::getUrl(),
    'roles' => fn () => RoleResource::getUrl(),
    'role edit' => fn () => RoleResource::getUrl('edit', ['record' => Role::findByName(UserRole::PlazaManager->value)]),
    'audit logs' => fn () => AuditLogResource::getUrl(),
]);

it('keeps operators out of management screens', function () {
    $this->actingAs($this->setup->operator);

    $this->get(UserResource::getUrl())->assertForbidden();
    $this->get(Reports::getUrl())->assertForbidden();
    $this->get(TollCollection::getUrl())->assertOk();
});

it('hides the collection reports and the audit trail from the plaza manager', function () {
    $this->actingAs(User::factory()->manager()->create());

    expect(Reports::canAccess())->toBeFalse()
        ->and(AuditLogResource::canAccess())->toBeFalse();

    $this->get(Reports::getUrl())->assertForbidden();
    $this->get(AuditLogResource::getUrl())->assertForbidden();
});

it('issues a ticket from the collection screen', function () {
    $this->actingAs($this->setup->operator);

    Livewire::test(TollCollection::class)
        ->set('plateNumber', 'narail-ga 12-3456')
        ->call('issue', $this->setup->car->id)
        ->assertHasNoErrors()
        ->assertDispatched('toll-print-receipt')
        ->assertSet('plateNumber', null);

    expect(TollTransaction::query()->where('plate_number', 'NARAIL-GA 12-3456')->exists())->toBeTrue();
});

it('shows the browser receipt to its operator', function () {
    $ticket = TollTransaction::query()->first();

    $this->actingAs($this->setup->operator)
        ->get(route('receipts.print', $ticket))
        ->assertOk()
        ->assertSee($ticket->ticket_no);
});

it('lets the super admin choose which roles see the ticket and shift session menus', function () {
    $ticket = TollTransaction::query()->first();
    $this->actingAs($this->setup->operator);

    expect(TollTransactionResource::canAccess())->toBeTrue()
        ->and(ShiftSessionResource::canAccess())->toBeTrue();

    app(RolePermissionService::class)->update(UserRole::BoothOperator, [Permission::CollectToll]);
    $this->actingAs($this->setup->operator->fresh());

    expect(TollTransactionResource::canAccess())->toBeFalse()
        ->and(ShiftSessionResource::canAccess())->toBeFalse();

    $this->get(TollTransactionResource::getUrl())->assertForbidden();
    $this->get(TollTransactionResource::getUrl('view', ['record' => $ticket]))->assertForbidden();
    $this->get(ShiftSessionResource::getUrl())->assertForbidden();

    $this->get(route('receipts.print', $ticket))->assertOk();

    Livewire::test(TollCollection::class)
        ->callAction('closeShift')
        ->assertHasNoActionErrors();

    expect($ticket->shiftSession->fresh()->isOpen())->toBeFalse();
});

it('hides ticket totals and the shift cash difference from the plaza manager', function (bool $isSuperAdmin) {
    $session = ShiftSession::query()->first();
    app(ShiftService::class)->close($session, $this->setup->operator);
    $this->actingAs($isSuperAdmin ? User::factory()->superAdmin()->create() : User::factory()->manager()->create());

    $tickets = Livewire::test(ListTollTransactions::class);
    expect($tickets->instance()->getTable()->getColumn('amount')->getSummarizers())->toHaveCount($isSuperAdmin ? 1 : 0);

    $sessions = Livewire::test(ListShiftSessions::class)->assertTableColumnVisible('declared_cash');
    foreach (['transaction_count', 'expected_cash', 'cash_difference'] as $column) {
        $isSuperAdmin ? $sessions->assertTableColumnVisible($column) : $sessions->assertTableColumnHidden($column);
    }

    $page = $this->get(ShiftSessionResource::getUrl('view', ['record' => $session]))->assertOk()->assertSee(__('Collected cash'));
    foreach ([__('Cash reconciliation'), __('Expected cash'), __('Difference')] as $text) {
        $isSuperAdmin ? $page->assertSee($text) : $page->assertDontSee($text);
    }

    Livewire::test(ViewShiftSession::class, ['record' => $session->getRouteKey()])
        ->callAction('recordCash', data: ['declared_cash' => 140])
        ->assertHasNoActionErrors();

    expect($session->fresh()->declared_cash)->toBe('140.00');
})->with(['super admin' => true, 'plaza manager' => false]);

it('hides the collected cash from the booth operator', function () {
    $session = ShiftSession::query()->first();
    app(ShiftService::class)->close($session, $this->setup->operator);
    $this->actingAs($this->setup->operator);

    Livewire::test(ListShiftSessions::class)
        ->assertTableColumnHidden('declared_cash')
        ->assertTableColumnHidden('cash_difference')
        ->assertTableActionHidden('recordCash', $session);
});

it('redirects to the home page after signing out of the panel', function () {
    $this->actingAs(User::factory()->superAdmin()->create())
        ->post(route('filament.admin.auth.logout'))
        ->assertRedirect(route('home'));

    $this->assertGuest();
});
