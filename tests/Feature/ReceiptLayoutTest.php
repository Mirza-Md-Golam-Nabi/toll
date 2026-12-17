<?php

use App\Enums\ReceiptItem;
use App\Enums\TransactionStatus;
use App\Models\TollTransaction;
use App\Services\Receipt\ReceiptData;
use App\Services\Receipt\ReceiptLayout;
use App\Services\Receipt\ReceiptPrinter;
use App\Services\Receipt\ReceiptView;
use App\Services\TollTransactionService;
use App\Support\Settings;
use Illuminate\Support\Facades\Process;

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
        ->assertSee('--padding: 5mm 0 8mm; --char: 1.5mm; --chars: 48', false);
});

/** The text lines of an ESC/POS byte stream, without the control sequences. */
function escposText(string $bytes): array
{
    $text = preg_replace('/\x1b@|\x1b[a!dE].|\x1d[B!].|\x1dV\x42.|\x1dVA./s', '', $bytes);

    return explode("\n", rtrim($text, "\n"));
}

/** What the phone app's own code makes of the ticket: lines, printer bytes and browser print HTML. */
function phoneReceipt(TollTransaction $ticket, int $charsPerLine): array
{
    $input = json_encode([
        'ticket' => [
            'ticket_no' => $ticket->ticket_no,
            'issued_at' => $ticket->issued_at->toDateTimeString(),
            'plate_number' => $ticket->plate_number,
            'amount' => $ticket->amount,
            'print_count' => $ticket->print_count,
            'is_exempt' => $ticket->status === TransactionStatus::Exempt,
            'exempt_reason' => $ticket->exempt_reason,
        ],
        'category' => $ticket->category->only(['code', 'name_en', 'name_bn']),
        'settings' => Settings::all(),
        'paper' => ['paper_width' => 80, 'chars_per_line' => $charsPerLine, 'padding_top' => 0, 'padding_bottom' => 0, 'padding_left' => 3, 'padding_right' => 3],
    ]);
    $script = <<<'JS'
        globalThis.self = globalThis;
        const fs = require('fs');
        const input = JSON.parse(fs.readFileSync(0, 'utf8'));
        (0, eval)(fs.readFileSync('public/mobile/receipt-core.js', 'utf8'));
        const receipt = TollReceipt.fromTicket(input.ticket, input.category, input.settings);
        console.log(JSON.stringify({
            lines: TollReceipt.lines(receipt, input.paper.chars_per_line),
            bytes: Buffer.from(TollReceipt.escpos(receipt, input.paper)).toString('base64'),
            html: TollReceipt.html(receipt, input.paper),
        }));
        JS;

    return json_decode(Process::path(base_path())->input($input)->run(['node', '-e', $script])->throw()->output(), true);
}

it('prints four header lines by default', function () {
    $lines = ReceiptLayout::lines(ReceiptData::fromTransaction($this->ticket), 48);

    expect(array_slice(array_column($lines, 'text'), 0, 5))->toBe([
        'Syed Mash-ud Rumi Bridge',
        'Lessee: M/S Three Star Agro Industries',
        'Roads Division, Kushtia',
        'TOLL RECEIPT',
        str_repeat('-', 48),
    ]);
});

it('prints only the items chosen in the settings', function () {
    Settings::set(['receipt_items' => 'bridge_name,ticket_no,amount']);

    expect(array_column(ReceiptLayout::lines(ReceiptData::fromTransaction($this->ticket), 32), 'text'))->toBe([
        'Syed Mash-ud Rumi Bridge',
        str_repeat('-', 32),
        'Ticket: '.$this->ticket->ticket_no,
        str_repeat('-', 32),
        'Tk 50.00',
    ]);
});

it('prints the bridge name in the letter size of the settings', function () {
    config(['toll.printer.chars_per_line' => 32]);
    Settings::set(['bridge_name_width' => 2, 'bridge_name_height' => 3]);

    $lines = ReceiptLayout::lines(ReceiptData::fromTransaction($this->ticket), 32);

    expect(array_slice($lines, 0, 2))->each->toMatchArray(['width' => 2, 'height' => 3, 'bold' => true])
        ->and(array_column(array_slice($lines, 0, 3), 'text'))->toBe(['Syed Mash-ud', 'Rumi Bridge', 'Lessee: M/S Three Star Agro'])
        ->and($lines[2])->toMatchArray(['width' => 1, 'height' => 1])
        ->and(printToFile($this->ticket, 0, 0))->toContain("\x1d!\x12\x1dB\x00Syed Mash-ud\n");
});

it('breaks long lines between words on narrow paper', function () {
    $lines = array_column(ReceiptLayout::lines(ReceiptData::fromTransaction($this->ticket), 32), 'text');

    expect($lines)->toContain('Lessee: M/S Three Star Agro', 'Industries')
        ->and(max(array_map(strlen(...), $lines)))->toBe(32);
});

it('prints the very same receipt from the phone, the booth PC browser and the booth PC thermal printer', function (int $charsPerLine, array $ticket, array $settings) {
    config(['toll.printer.chars_per_line' => $charsPerLine, 'toll.printer.padding_top' => 0, 'toll.printer.padding_bottom' => 0]);
    $this->ticket->update($ticket);
    Settings::set($settings);
    $ticket = $this->ticket->fresh();
    $receipt = ReceiptData::fromTransaction($ticket);

    $phone = phoneReceipt($ticket, $charsPerLine);
    $texts = array_column($phone['lines'], 'text');
    preg_match('/<div class="receipt".*<\/div>/s', app(ReceiptView::class)->page($receipt)->render(), $page);

    expect(ReceiptLayout::lines($receipt, $charsPerLine))->toBe($phone['lines'])
        ->and(escposText(base64_decode($phone['bytes'])))->toBe($texts)
        ->and(escposText(printToFile($ticket, 0, 0)))->toBe($texts)
        ->and(preg_replace('/>\s+</', '><', $page[0]))->toBe($phone['html']);
})->with([32, 48])->with([
    'paid ticket' => [[], []],
    'reprinted exempt ticket with Bangla and long texts' => [
        ['status' => TransactionStatus::Exempt, 'exempt_reason' => 'Police জরুরি  duty & "escort" of a VeryLongUnbrokenWordThatNeverFitsOnOneSingleReceiptLine', 'print_count' => 2, 'amount' => 0],
        ['helpline' => '01700000000', 'receipt_footer' => 'ধন্যবাদ'],
    ],
    'few items and a large amount' => [['amount' => 12345.5], ['receipt_items' => 'header,vehicle,amount,helpline']],
    'wide bridge name' => [[], ['bridge_name_width' => 3, 'bridge_name_height' => 1]],
    'bridge name size out of range' => [[], ['bridge_name_width' => 0, 'bridge_name_height' => 99]],
    'no rows' => [[], ['receipt_items' => 'bridge_name,footer']],
])->skip(fn (): bool => Process::run(['node', '--version'])->failed(), 'Node.js is not installed.');

it('knows every receipt item on the phone too', function () {
    expect(file_get_contents(public_path('mobile/receipt-core.js')))
        ->toContain(...array_map(fn (string $item): string => "pick('{$item}'", ReceiptItem::values()));
});
