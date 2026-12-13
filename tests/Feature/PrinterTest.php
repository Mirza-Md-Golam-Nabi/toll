<?php

use App\Enums\AuditEvent;
use App\Enums\PrinterConnection;
use App\Filament\Resources\MobileDevices\Pages\ManageMobileDevices;
use App\Filament\Resources\Printers\Pages\ManagePrinters;
use App\Filament\Resources\Printers\PrinterResource;
use App\Models\AuditLog;
use App\Models\Booth;
use App\Models\MobileDevice;
use App\Models\Printer;
use App\Services\Mobile\MobileDeviceService;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    config(['toll.mode' => 'central']);
    $this->setup = tollSetup();

    ['device' => $device, 'token' => $token] = app(MobileDeviceService::class)->signIn($this->setup->operator, (string) Str::uuid(), 'Counter 1 phone');
    $this->device = $device;
    $this->headers = ['Authorization' => 'Bearer '.$token];
});

/** Assigns the printer to the test phone the way an admin does (stamps printer_updated_at). */
function assignPrinter(MobileDevice $device, ?Printer $printer, ?PrinterConnection $connection = null): MobileDevice
{
    $device->update(['printer_id' => $printer?->id, 'printer_connection' => $connection]);

    return $device->refresh();
}

it('suggests characters per line from the paper width', function (int $paperWidth, int $chars) {
    expect(Printer::suggestedCharsPerLine($paperWidth))->toBe($chars);
})->with([
    '58mm roll' => [58, 32],
    '80mm roll' => [80, 48],
]);

it('sends the phone its printer and every active printer of its booth', function () {
    $counterOne = Printer::factory()->create(['booth_id' => $this->setup->booth->id, 'name' => 'P1', 'address' => 'BT-P1']);
    $counterTwo = Printer::factory()->paper58()->create(['booth_id' => $this->setup->booth->id, 'name' => 'P2', 'connection_type' => PrinterConnection::Rawbt]);
    Printer::factory()->inactive()->create(['booth_id' => $this->setup->booth->id, 'name' => 'P3']);
    Printer::factory()->create(['booth_id' => Booth::factory(), 'name' => 'Other booth']);
    assignPrinter($this->device, $counterOne);

    $printer = $this->getJson('/api/mobile/bootstrap', $this->headers)->assertOk()->json('data.printer');

    expect($printer['printer_id'])->toBe($counterOne->id)
        ->and($printer['connection'])->toBeNull()
        ->and($printer['updated_at'])->toBe($this->device->printer_updated_at->toDateTimeString())
        ->and($printer['available'])->toBe([$counterOne->fresh()->profile(), $counterTwo->fresh()->profile()])
        ->and($printer['available'][0])->toMatchArray([
            'connection' => 'ble', 'address' => 'BT-P1', 'paper_width' => 80, 'chars_per_line' => 48,
            'feed_top' => 0, 'feed_bottom' => 3, 'padding_top' => 3, 'padding_bottom' => 3, 'padding_left' => 3, 'padding_right' => 3,
        ])
        ->and($printer['available'][1])->toMatchArray(['connection' => 'rawbt', 'paper_width' => 58, 'chars_per_line' => 32]);
});

it('saves the printer and connection the operator chose on the phone, with an audit entry', function () {
    $counterOne = Printer::factory()->create(['booth_id' => $this->setup->booth->id]);
    $counterTwo = Printer::factory()->create(['booth_id' => $this->setup->booth->id]);
    $device = assignPrinter($this->device, $counterOne);

    $this->putJson('/api/mobile/printer', [
        'printer_id' => $counterTwo->id,
        'connection' => 'rawbt',
        'base' => $device->printer_updated_at->toDateTimeString(),
    ], $this->headers)
        ->assertOk()
        ->assertJsonPath('applied', true)
        ->assertJsonPath('printer.printer_id', $counterTwo->id)
        ->assertJsonPath('printer.connection', 'rawbt');

    expect($device->fresh())
        ->printer_id->toBe($counterTwo->id)
        ->printer_connection->toBe(PrinterConnection::Rawbt);

    $audit = AuditLog::query()->where('event', AuditEvent::Updated)->where('auditable_id', $device->id)->latest('created_at')->first();

    expect($audit->user_id)->toBe($this->setup->operator->id)
        ->and($audit->new_values)->toBe(['printer_id' => $counterTwo->id, 'printer_connection' => 'rawbt']);
});

it('stores a connection equal to the printer\'s own as no override', function () {
    $printer = Printer::factory()->create(['booth_id' => $this->setup->booth->id, 'connection_type' => PrinterConnection::Ble]);

    $this->putJson('/api/mobile/printer', ['printer_id' => $printer->id, 'connection' => 'ble', 'base' => null], $this->headers)
        ->assertJsonPath('applied', true);

    expect($this->device->fresh())->printer_id->toBe($printer->id)->printer_connection->toBeNull();
});

it('keeps the admin\'s newer setting when the phone sends an outdated change', function () {
    $counterOne = Printer::factory()->create(['booth_id' => $this->setup->booth->id]);
    $counterTwo = Printer::factory()->create(['booth_id' => $this->setup->booth->id]);
    $staleBase = assignPrinter($this->device, $counterOne)->printer_updated_at->toDateTimeString();

    $this->travel(5)->minutes();
    assignPrinter($this->device, $counterOne, PrinterConnection::Browser);

    $this->putJson('/api/mobile/printer', ['printer_id' => $counterTwo->id, 'connection' => 'rawbt', 'base' => $staleBase], $this->headers)
        ->assertOk()
        ->assertJsonPath('applied', false)
        ->assertJsonPath('printer.printer_id', $counterOne->id)
        ->assertJsonPath('printer.connection', 'browser');

    expect($this->device->fresh())->printer_id->toBe($counterOne->id);
});

it('refuses a printer of another booth or an inactive one', function (bool $sameBooth, bool $active) {
    $printer = Printer::factory()->create([
        'booth_id' => $sameBooth ? $this->setup->booth->id : Booth::factory(),
        'is_active' => $active,
    ]);

    $this->putJson('/api/mobile/printer', ['printer_id' => $printer->id, 'connection' => 'ble', 'base' => null], $this->headers)
        ->assertJsonValidationErrors('printer_id');
})->with([
    'another booth' => [false, true],
    'inactive' => [true, false],
]);

it('gives the admin\'s new printer connection priority over the phones\' own choice', function () {
    $printer = Printer::factory()->create(['booth_id' => $this->setup->booth->id]);
    $device = assignPrinter($this->device, $printer, PrinterConnection::Rawbt);
    $before = $device->printer_updated_at;

    $this->travel(1)->minutes();
    $printer->update(['connection_type' => PrinterConnection::Browser]);

    $device->refresh();

    expect($device->printer_connection)->toBeNull()
        ->and($device->effectivePrinterConnection())->toBe(PrinterConnection::Browser)
        ->and($device->printer_updated_at->isAfter($before))->toBeTrue();
});

it('refuses blank space outside 0 to 20', function (string $field, int $value) {
    $this->actingAs($this->setup->manager);

    Livewire::test(ManagePrinters::class)
        ->callAction('create', data: [
            'booth_id' => $this->setup->booth->id,
            'name' => 'P1',
            'connection_type' => PrinterConnection::Ble->value,
            $field => $value,
        ])
        ->assertHasFormErrors([$field]);
})->with([
    'negative feed' => ['feed_top', -1],
    'too many lines' => ['feed_bottom', 21],
    'too much padding' => ['padding_left', 21],
]);

it('lets managers add printers and assign them to phones, but not operators', function () {
    $this->actingAs($this->setup->manager)->get(PrinterResource::getUrl())->assertOk();

    Livewire::test(ManagePrinters::class)
        ->callAction('create', data: [
            'booth_id' => $this->setup->booth->id,
            'name' => 'P1 - Counter 1',
            'connection_type' => PrinterConnection::Ble->value,
            'paper_width' => 58,
            'chars_per_line' => 32,
            'feed_top' => 1,
            'feed_bottom' => 5,
            'padding_top' => 2,
            'padding_bottom' => 6,
            'padding_left' => 0,
            'padding_right' => 4,
        ])
        ->assertHasNoFormErrors();

    $printer = Printer::query()->sole();

    expect($printer)->paper_width->toBe(58)->chars_per_line->toBe(32)->connection_type->toBe(PrinterConnection::Ble)
        ->and($printer->profile())->toMatchArray([
            'feed_top' => 1, 'feed_bottom' => 5, 'padding_top' => 2, 'padding_bottom' => 6, 'padding_left' => 0, 'padding_right' => 4,
        ]);

    Livewire::test(ManageMobileDevices::class)
        ->callAction(TestAction::make('edit')->table($this->device), data: ['printer_id' => $printer->id])
        ->assertHasNoFormErrors();

    expect($this->device->fresh())->printer_id->toBe($printer->id)->printer_updated_at->not->toBeNull();

    $this->actingAs($this->setup->operator)->get(PrinterResource::getUrl())->assertForbidden();
});

it('saves an edited printer without its booth being changed', function () {
    $printer = Printer::factory()->create(['booth_id' => $this->setup->booth->id, 'name' => 'P1']);
    $this->actingAs($this->setup->manager);

    Livewire::test(ManagePrinters::class)
        ->callAction(TestAction::make('edit')->table($printer), data: ['name' => 'P1 - Counter 1', 'feed_bottom' => 5])
        ->assertHasNoFormErrors();

    expect($printer->fresh())->name->toBe('P1 - Counter 1')->feed_bottom->toBe(5)->booth_id->toBe($this->setup->booth->id);
});
