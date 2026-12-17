<?php

namespace App\Services\Receipt;

use App\Enums\TransactionStatus;
use App\Models\TollTransaction;
use App\Models\VehicleCategory;
use App\Support\Settings;

/**
 * Printer-agnostic receipt content. Both the ESC/POS printer and the browser
 * receipt view render from this, so the receipt layout is defined only once.
 */
final readonly class ReceiptData
{
    /**
     * @param  array<int, array{0: string, 1: string}>  $rows  label => value pairs
     */
    public function __construct(
        public string $title,
        public string $subtitle,
        public string $header,
        public array $rows,
        public string $amount,
        public string $footer,
        public ?string $helpline,
        public string $ticketNo,
        public bool $duplicate,
        public bool $exempt,
    ) {}

    /** @param  array<string, mixed>|null  $settings  receipt texts to use instead of the saved settings */
    public static function fromTransaction(TollTransaction $transaction, ?array $settings = null): self
    {
        $settings ??= Settings::all();
        $transaction->loadMissing(['category:id,code,name_en,name_bn']);

        $rows = array_filter([
            ['Ticket', $transaction->ticket_no],
            ['Date', $transaction->issued_at->format('d/m/Y h:i:s A')],
            ['Vehicle', $transaction->category->english_name],
            $transaction->plate_number ? ['Plate', $transaction->plate_number] : null,
            $transaction->status === TransactionStatus::Exempt ? ['Exempt', (string) $transaction->exempt_reason] : null,
        ]);

        return new self(
            title: $settings['bridge_name_en'],
            subtitle: $settings['bridge_name_bn'],
            header: $settings['receipt_header'],
            rows: array_values($rows),
            amount: 'Tk '.number_format((float) $transaction->amount, 2),
            footer: $settings['receipt_footer'],
            helpline: $settings['helpline'] ?: null,
            ticketNo: $transaction->ticket_no,
            duplicate: $transaction->print_count > 1,
            exempt: $transaction->status === TransactionStatus::Exempt,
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
