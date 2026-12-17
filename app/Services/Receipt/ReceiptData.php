<?php

namespace App\Services\Receipt;

use App\Enums\ReceiptItem;
use App\Enums\TransactionStatus;
use App\Models\TollTransaction;
use App\Models\VehicleCategory;
use App\Support\Settings;

/**
 * What is on a receipt, with the items chosen on the Settings page. ReceiptLayout turns it into
 * printed lines. Same as fromTicket() in public/mobile/receipt-core.js.
 */
final readonly class ReceiptData
{
    /** Largest bridge name: thermal printers only enlarge letters in whole steps. */
    public const MAX_TITLE_SIZE = 4;

    /**
     * @param  list<string>  $headers  lines below the title
     * @param  list<array{0: string, 1: string}>  $rows  label => value pairs
     * @param  list<string>  $footers
     */
    public function __construct(
        public string $title,
        public int $titleWidth,
        public int $titleHeight,
        public array $headers,
        public array $rows,
        public string $amount,
        public array $footers,
        public string $ticketNo,
        public bool $duplicate,
        public bool $exempt,
    ) {}

    /** @param  array<string, mixed>|null  $settings  receipt settings to use instead of the saved ones */
    public static function fromTransaction(TollTransaction $transaction, ?array $settings = null): self
    {
        $settings ??= Settings::all();
        $transaction->loadMissing(['category:id,code,name_en,name_bn']);

        $isExempt = $transaction->status === TransactionStatus::Exempt;
        $items = explode(',', $settings['receipt_items']);
        $pick = fn (ReceiptItem $item, ?string $value): string => in_array($item->value, $items, true) ? (string) $value : '';

        $size = fn (string $key): int => min(self::MAX_TITLE_SIZE, max(1, (int) $settings[$key]));

        return new self(
            title: $pick(ReceiptItem::BridgeName, $settings['bridge_name_en']),
            titleWidth: $size('bridge_name_width'),
            titleHeight: $size('bridge_name_height'),
            headers: [
                $pick(ReceiptItem::Lessee, $settings['receipt_lessee']),
                $pick(ReceiptItem::Division, $settings['receipt_division']),
                $pick(ReceiptItem::Header, $settings['receipt_header']),
            ],
            rows: [
                ['Ticket', $pick(ReceiptItem::TicketNo, $transaction->ticket_no)],
                ['Date', $pick(ReceiptItem::Date, $transaction->issued_at->format('d/m/Y h:i:s A'))],
                ['Vehicle', $pick(ReceiptItem::Vehicle, $transaction->category->english_name)],
                ['Plate', $pick(ReceiptItem::Plate, $transaction->plate_number)],
                ['Exempt', $isExempt ? $pick(ReceiptItem::ExemptReason, $transaction->exempt_reason) : ''],
            ],
            amount: $pick(ReceiptItem::Amount, 'Tk '.number_format((float) $transaction->amount, 2, '.', '')),
            footers: [
                $pick(ReceiptItem::Footer, $settings['receipt_footer']),
                $pick(ReceiptItem::Helpline, $settings['helpline'] ? 'Helpline: '.$settings['helpline'] : ''),
            ],
            ticketNo: $transaction->ticket_no,
            duplicate: $transaction->print_count > 1,
            exempt: $isExempt,
        );
    }

    /**
     * A made-up ticket (never saved) showing how the given, possibly unsaved, settings print.
     * Blank texts fall back to the config defaults, exactly as they do once saved.
     *
     * @param  array<string, mixed>  $settings
     */
    public static function sample(array $settings): self
    {
        $ticket = new TollTransaction([
            'ticket_no' => config('toll.booth_code').'-'.now()->format('ymd').'-000001',
            'issued_at' => now(),
            'plate_number' => 'DHAKA-KA 11-0001',
            'amount' => 50,
            'status' => TransactionStatus::Paid,
            'print_count' => 1,
        ]);
        $ticket->setRelation('category', new VehicleCategory(['name_en' => 'Private Car']));

        return self::fromTransaction($ticket, array_merge(config('toll.defaults'), array_filter($settings, filled(...))));
    }
}
