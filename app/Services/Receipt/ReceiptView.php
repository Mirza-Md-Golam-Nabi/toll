<?php

namespace App\Services\Receipt;

use Illuminate\Contracts\View\View;

/**
 * Renders the receipt as HTML: the browser-printable page, or an on-screen preview that
 * never prints. Both share the same markup, so the preview cannot drift from the receipt.
 */
class ReceiptView
{
    public function __construct(private readonly ReceiptPrinter $printer) {}

    public function page(ReceiptData $receipt): View
    {
        return view('receipts.ticket', $this->data($receipt, showSubtitle: true));
    }

    /** The thermal printer cannot print the Bangla name, so a direct-print preview leaves it out. */
    public function preview(ReceiptData $receipt): View
    {
        return view('receipts.preview', $this->data($receipt, showSubtitle: ! $this->printer->isDirect()));
    }

    /** @return array{receipt: ReceiptData, showSubtitle: bool, paperWidth: int, padding: string} */
    private function data(ReceiptData $receipt, bool $showSubtitle): array
    {
        return [
            'receipt' => $receipt,
            'showSubtitle' => $showSubtitle,
            'paperWidth' => (int) config('toll.printer.paper_width'),
            'padding' => collect(['top', 'right', 'bottom', 'left'])
                ->map(fn (string $side): string => max(0, (int) config("toll.printer.padding_{$side}")).'mm')
                ->implode(' '),
        ];
    }
}
