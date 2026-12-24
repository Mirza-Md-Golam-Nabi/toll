<?php

use App\Enums\ShiftStatus;
use App\Filament\Pages\Reports;
use App\Models\ShiftSession;
use App\Models\TollTransaction;
use App\Models\User;
use App\Services\Reports\ReportFilters;
use App\Services\Reports\ReportService;
use Livewire\Livewire;

beforeEach(function () {
    $this->setup = tollSetup();
    $this->session = openShift($this->setup);
    $this->reports = app(ReportService::class);

    $ticket = fn () => TollTransaction::factory()->for($this->session)->state([
        'booth_id' => $this->setup->booth->id,
        'user_id' => $this->setup->operator->id,
        'vehicle_category_id' => $this->setup->car->id,
        'amount' => 50,
    ]);

    $ticket()->count(3)->create();
    $ticket()->exempt()->create();
    $ticket()->voided()->create();
    $ticket()->create(['issued_at' => now()->subDays(2)]);
});

it('totals only counted tickets', function () {
    expect($this->reports->totals(ReportFilters::today()))->toBe([
        'vehicles' => 4,
        'revenue' => 150.0,
        'paid_count' => 3,
        'exempt_count' => 1,
        'voided_count' => 1,
    ]);
});

it('groups by category and zero-fills missing days', function () {
    $days = $this->reports->byDay(ReportFilters::lastDays(3));

    expect($days)->toHaveCount(3)
        ->and($days->pluck('vehicles')->all())->toBe([1, 0, 4])
        ->and($this->reports->byCategory(ReportFilters::today())->first()['revenue'])->toBe(150.0);
});

it('streams a CSV export', function () {
    $response = $this->reports->exportCsv(ReportFilters::today());

    ob_start();
    $response->sendContent();
    $csv = ob_get_clean();

    expect(substr_count($csv, "\n"))->toBe(6);
});

it('lists the days on the reports page newest first', function () {
    $this->actingAs(User::factory()->superAdmin()->create());

    $days = Livewire::test(Reports::class)->instance()->daily;

    expect($days->first()['label'])->toBe(now()->toDateString())
        ->and($days->last()['label'] < $days->first()['label'])->toBeTrue();
});

it('lists shift sessions newest first', function () {
    $older = ShiftSession::factory()->create([
        'booth_id' => $this->setup->booth->id,
        'shift_id' => $this->setup->shift->id,
        'user_id' => $this->setup->operator->id,
        'status' => ShiftStatus::Closed,
        'opened_at' => now()->subHours(20),
        'closed_at' => now()->subHours(12),
    ]);
    TollTransaction::factory()->for($older)->create([
        'booth_id' => $this->setup->booth->id,
        'user_id' => $this->setup->operator->id,
        'vehicle_category_id' => $this->setup->car->id,
        'issued_at' => now()->subHours(15),
    ]);

    $sessions = $this->reports->byShiftSession(ReportFilters::lastDays(3));

    expect($sessions)->toHaveCount(2)
        ->and((string) $sessions->first()['opened_at'] > (string) $sessions->last()['opened_at'])->toBeTrue();
});

it('lists operators in alphabetical order of their name', function (string $locale, array $names, array $expected) {
    app()->setLocale($locale);

    foreach ($names as $name) {
        TollTransaction::factory()->for($this->session)->create([
            'booth_id' => $this->setup->booth->id,
            'user_id' => User::factory()->create(['name' => $name])->id,
            'vehicle_category_id' => $this->setup->car->id,
        ]);
    }

    $labels = $this->reports->byOperator(ReportFilters::today())->pluck('label')->all();

    expect(array_values(array_intersect($labels, $names)))->toBe($expected);
})->with([
    'English, any letter case' => ['en', ['zia', 'Babul', 'anis'], ['anis', 'Babul', 'zia']],
    'Bangla alphabet' => ['bn', ['হাবিল', 'য়াসিন', 'জিয়া', 'অনিক'], ['অনিক', 'জিয়া', 'য়াসিন', 'হাবিল']],
]);
