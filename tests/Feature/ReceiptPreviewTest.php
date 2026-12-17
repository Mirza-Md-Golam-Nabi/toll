<?php

use App\Filament\Pages\Settings;
use App\Filament\Resources\TollTransactions\Pages\ListTollTransactions;
use App\Filament\Resources\TollTransactions\Pages\ViewTollTransaction;
use App\Models\TollTransaction;
use App\Models\User;
use App\Services\TollTransactionService;
use App\Support\Settings as AppSettings;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

beforeEach(function () {
    $this->setup = tollSetup();
    openShift($this->setup);
    $this->ticket = app(TollTransactionService::class)->issue($this->setup->operator, $this->setup->car, 'DHAKA-KA 11-0009');
});

it('previews a ticket receipt without printing or counting it', function (string $mode) {
    config(['toll.mode' => $mode]);
    $this->actingAs(User::factory()->superAdmin()->create());
    $printCount = $this->ticket->fresh()->print_count;

    Livewire::test(ListTollTransactions::class)
        ->mountAction(TestAction::make('previewReceipt')->table($this->ticket))
        ->assertMountedActionModalSee([$this->ticket->ticket_no, 'DHAKA-KA 11-0009', 'Tk 50.00', AppSettings::get('receipt_header')])
        ->assertMountedActionModalDontSee(['DUPLICATE', 'window.print'])
        ->assertNotDispatched('toll-print-receipt');

    Livewire::test(ViewTollTransaction::class, ['record' => $this->ticket->getRouteKey()])
        ->mountAction('previewReceipt')
        ->assertMountedActionModalSee('Tk 50.00');

    expect($this->ticket->fresh()->print_count)->toBe($printCount);
})->with(['booth', 'central']);

it('marks the preview of a reprinted ticket as duplicate', function () {
    app(TollTransactionService::class)->registerReprint($this->ticket, $this->setup->operator);
    $this->actingAs($this->setup->operator);

    Livewire::test(ListTollTransactions::class)
        ->mountAction(TestAction::make('previewReceipt')->table($this->ticket))
        ->assertMountedActionModalSee('DUPLICATE');
});

it('previews unsaved settings on a sample ticket without saving anything', function () {
    $this->actingAs(User::factory()->superAdmin()->create());

    Livewire::test(Settings::class)
        ->fillForm(['receipt_header' => 'NEW HEADER', 'helpline' => '01700000000'])
        ->mountAction('previewReceipt')
        ->assertMountedActionModalSee(['NEW HEADER', 'Helpline: 01700000000', 'Private Car', 'Tk 50.00']);

    expect(AppSettings::get('receipt_header'))->not->toBe('NEW HEADER')
        ->and(TollTransaction::query()->count())->toBe(1);
});

it('previews a cleared footer the way it prints once saved', function () {
    $this->actingAs(User::factory()->superAdmin()->create());

    $page = Livewire::test(Settings::class)->fillForm(['receipt_footer' => ''])->call('save')->assertHasNoFormErrors();

    expect(AppSettings::get('receipt_footer'))->toBe(config('toll.defaults.receipt_footer'));
    $page->mountAction('previewReceipt')->assertMountedActionModalSee(config('toll.defaults.receipt_footer'));
});

it('shows the Bangla name only when the browser prints the receipt', function (string $driver, bool $isShown) {
    config(['toll.printer.driver' => $driver]);
    $this->actingAs($this->setup->operator);
    $name = AppSettings::get('bridge_name_bn');

    $page = Livewire::test(ListTollTransactions::class)->mountAction(TestAction::make('previewReceipt')->table($this->ticket));

    $isShown ? $page->assertMountedActionModalSee($name) : $page->assertMountedActionModalDontSee($name);
})->with([['browser', true], ['escpos', false]]);
