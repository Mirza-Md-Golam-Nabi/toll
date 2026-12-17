<?php

namespace App\Services\Receipt;

use App\Models\TollTransaction;
use Mike42\Escpos\PrintConnectors\FilePrintConnector;
use Mike42\Escpos\PrintConnectors\NetworkPrintConnector;
use Mike42\Escpos\PrintConnectors\PrintConnector;
use Mike42\Escpos\PrintConnectors\WindowsPrintConnector;
use Mike42\Escpos\Printer;
use Throwable;

/**
 * Prints a receipt straight to an ESC/POS thermal printer (paper size from config/toll.php).
 * Returns false when direct printing is disabled or fails, so the UI can fall back
 * to the browser receipt page.
 */
class ReceiptPrinter
{
    public function isDirect(): bool
    {
        return config('toll.printer.driver') === 'escpos';
    }

    public function print(TollTransaction $transaction): bool
    {
        if (! $this->isDirect()) {
            return false;
        }

        $printer = null;

        try {
            $printer = new Printer($this->connector());
            $this->render($printer, ReceiptData::fromTransaction($transaction));

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        } finally {
            $printer?->close();
        }
    }

    private function render(Printer $printer, ReceiptData $receipt): void
    {
        $this->feed($printer, (int) config('toll.printer.feed_top'));

        foreach (ReceiptLayout::lines($receipt, ReceiptPaper::boothPc(isDirect: true)->charsPerLine) as $line) {
            $printer->setJustification($line['center'] ? Printer::JUSTIFY_CENTER : Printer::JUSTIFY_LEFT);
            $printer->setEmphasis($line['bold']);
            $printer->setTextSize($line['width'], $line['height']);
            $printer->setReverseColors($line['reverse']);
            $printer->text($line['text']."\n");
        }

        $this->feed($printer, (int) config('toll.printer.feed_bottom'));
        $printer->cut();
    }

    /** Feeds blank lines; 0 feeds none (the library refuses 0). */
    private function feed(Printer $printer, int $lines): void
    {
        if ($lines > 0) {
            $printer->feed(min($lines, 255));
        }
    }

    private function connector(): PrintConnector
    {
        $target = (string) config('toll.printer.target');

        return match (config('toll.printer.connector')) {
            'network' => new NetworkPrintConnector($target, (int) config('toll.printer.port')),
            'file' => new FilePrintConnector($target),
            default => new WindowsPrintConnector($target),
        };
    }
}
