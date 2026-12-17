<?php

use App\Enums\ReceiptItem;
use App\Filament\Pages\Settings;
use App\Filament\Resources\TollTransactions\Pages\ListTollTransactions;
use App\Filament\Resources\TollTransactions\Pages\ViewTollTransaction;
use App\Models\MobileDevice;
use App\Models\Printer;
use App\Models\TollTransaction;
use App\Models\User;
use App\Services\Receipt\ReceiptView;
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

it('previews the same page the browser prints, only without the print command', function () {
    $this->actingAs($this->setup->operator);
    $printed = $this->get(route('receipts.print', $this->ticket))->assertSee('window.print()', false)->getContent();
    $previewed = app(ReceiptView::class)->previewTicket($this->ticket->fresh())->getData()['pages'][0]['html'];

    $withoutBodyTag = fn (string $html): string => preg_replace('/<body[^>]*>/', '<body>', $html);

    expect($withoutBodyTag($previewed))->toBe($withoutBodyTag($printed))
        ->and($previewed)->not->toContain('window.print');
});

it('previews a phone ticket on the paper of its printer', function () {
    $printer = Printer::factory()->paper58()->create(['booth_id' => $this->setup->booth->id]);
    $device = MobileDevice::factory()->create(['booth_id' => $this->setup->booth->id, 'printer_id' => $printer->id]);
    $this->ticket->update(['mobile_device_id' => $device->id]);

    $page = app(ReceiptView::class)->previewTicket($this->ticket->fresh())->getData()['pages'][0];

    expect($page['width'])->toBe(58)->and($page['html'])->toContain('--chars: 32');
});

it('previews the settings once for every paper size in use', function (string $mode, array $widths) {
    config(['toll.mode' => $mode]);
    Printer::factory()->count(2)->create(['booth_id' => $this->setup->booth->id, 'name' => 'A']);
    Printer::factory()->paper58()->create(['booth_id' => $this->setup->booth->id, 'name' => 'B']);

    expect(array_column(app(ReceiptView::class)->previewSettings([])->getData()['pages'], 'width'))->toBe($widths);
})->with([
    'central: the printers of the phones' => ['central', [80, 58]],
    'booth: the PC' => ['booth', [80]],
]);

it('previews and saves the items ticked in the settings', function () {
    $this->actingAs(User::factory()->superAdmin()->create());

    Livewire::test(Settings::class)
        ->assertFormSet(['receipt_items' => ReceiptItem::values()])
        ->fillForm(['receipt_items' => ['amount', 'lessee'], 'receipt_lessee' => 'Lessee: New Company'])
        ->mountAction('previewReceipt')
        ->assertMountedActionModalSee(['Lessee: New Company', 'Tk 50.00'])
        ->assertMountedActionModalDontSee(['TOLL RECEIPT', 'Private Car'])
        ->unmountAction()
        ->call('save')
        ->assertHasNoFormErrors()
        ->fillForm(['receipt_items' => []])
        ->call('save')
        ->assertHasFormErrors(['receipt_items']);

    Livewire::test(Settings::class)
        ->fillForm(['bridge_name_width' => 2, 'bridge_name_height' => 5])
        ->call('save')
        ->assertHasFormErrors(['bridge_name_height'])
        ->fillForm(['bridge_name_height' => 3])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(AppSettings::get('bridge_name_width'))->toEqual(2)
        ->and(AppSettings::get('bridge_name_height'))->toEqual(3)
        ->and(AppSettings::get('receipt_items'))->toBe('lessee,amount')
        ->and(AppSettings::get('receipt_lessee'))->toBe('Lessee: New Company');
});

it('restores the receipt items on a settings page opened before they existed', function () {
    $this->actingAs(User::factory()->superAdmin()->create());

    Livewire::test(Settings::class)
        ->set('data', ['bridge_name_en' => 'Typed Name'])
        ->assertSet('data.receipt_items', ReceiptItem::values())
        ->set('data.receipt_items', true)
        ->assertSet('data.receipt_items', ReceiptItem::values())
        ->assertSet('data.receipt_lessee', AppSettings::get('receipt_lessee'))
        ->assertSet('data.bridge_name_en', 'Typed Name');
});
