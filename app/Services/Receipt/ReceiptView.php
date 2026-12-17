<?php

namespace App\Services\Receipt;

use App\Enums\AppMode;
use App\Models\TollTransaction;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;

/**
 * Renders the receipt as a page: printed by the booth PC's browser, or shown in a preview
 * (the same page, without the print command) on the paper the ticket is really printed on.
 */
class ReceiptView
{
    public function __construct(private readonly ReceiptPrinter $printer) {}

    public function page(ReceiptData $receipt): View
    {
        return $this->ticketPage($receipt, ReceiptPaper::boothPc(isDirect: false), autoPrint: true);
    }

    public function previewTicket(TollTransaction $transaction): View
    {
        return $this->preview(ReceiptData::fromTransaction($transaction), collect([
            $transaction->mobile_device_id ? ReceiptPaper::forPhone($transaction->mobileDevice) : $this->boothPcPaper(),
        ]));
    }

    /**
     * A sample ticket with the given settings, once for every paper size in use.
     *
     * @param  array<string, mixed>  $settings
     */
    public function previewSettings(array $settings): View
    {
        return $this->preview(
            ReceiptData::sample($settings),
            AppMode::isBooth() ? collect([$this->boothPcPaper()]) : ReceiptPaper::ofPhones(),
        );
    }

    /** @param  Collection<int, ReceiptPaper>  $papers */
    private function preview(ReceiptData $receipt, Collection $papers): View
    {
        return view('receipts.preview', [
            'pages' => $papers->map(fn (ReceiptPaper $paper): array => [
                'html' => $this->ticketPage($receipt, $paper, autoPrint: false)->render(),
                'width' => $paper->width,
            ])->all(),
        ]);
    }

    private function boothPcPaper(): ReceiptPaper
    {
        return ReceiptPaper::boothPc($this->printer->isDirect());
    }

    private function ticketPage(ReceiptData $receipt, ReceiptPaper $paper, bool $autoPrint): View
    {
        return view('receipts.ticket', [
            'ticketNo' => $receipt->ticketNo,
            'lines' => ReceiptLayout::lines($receipt, $paper->charsPerLine),
            'paper' => $paper,
            'autoPrint' => $autoPrint,
        ]);
    }
}
