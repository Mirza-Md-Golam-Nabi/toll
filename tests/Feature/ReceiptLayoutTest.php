<?php

use App\Models\TollTransaction;
use App\Services\Receipt\ReceiptPrinter;
use App\Services\TollTransactionService;

beforeEach(function () {
    $this->setup = tollSetup();
    openShift($this->setup);

    $this->ticket = app(TollTransactionService::class)->issue($this->setup->operator, $this->setup->car, 'DHAKA-KA 11-0001');
});

/** Prints the ticket straight to a file the way the booth PC prints to its thermal printer. */
function printToFile(TollTransaction $ticket, int $feedTop, int $feedBottom): string
{
    $path = tempnam(sys_get_temp_dir(), 'receipt');

    config([
        'toll.printer.driver' => 'escpos',
        'toll.printer.connector' => 'file',
        'toll.printer.target' => $path,
        'toll.printer.feed_top' => $feedTop,
        'toll.printer.feed_bottom' => $feedBottom,
    ]);

    expect(app(ReceiptPrinter::class)->print($ticket))->toBeTrue();

    return tap(file_get_contents($path), fn () => unlink($path));
}

it('feeds the configured blank lines before and after a directly printed receipt', function () {
    $bytes = printToFile($this->ticket, 2, 4);

    expect($bytes)->toStartWith("\x1b@\x1bd\x02")
        ->toEndWith("\x1bd\x04\x1dVA\x03");
});

it('feeds no blank lines when both feeds are zero', function () {
    $bytes = printToFile($this->ticket, 0, 0);

    expect($bytes)->toStartWith("\x1b@\x1ba\x01")
        ->not->toContain("\x1bd")
        ->toEndWith("\n\x1dVA\x03");
});

it('pads the browser receipt as configured', function () {
    config([
        'toll.printer.padding_top' => 5,
        'toll.printer.padding_right' => 2,
        'toll.printer.padding_bottom' => 8,
        'toll.printer.padding_left' => 1,
    ]);

    $this->actingAs($this->setup->operator)
        ->get(route('receipts.print', $this->ticket))
        ->assertOk()
        ->assertSee('padding: 5mm 2mm 8mm 1mm;', false);
});
