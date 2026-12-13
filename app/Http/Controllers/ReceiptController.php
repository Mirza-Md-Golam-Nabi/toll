<?php

namespace App\Http\Controllers;

use App\Models\TollTransaction;
use App\Services\Receipt\ReceiptData;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;

/**
 * Browser-printable receipt sized to the configured paper width (fallback when direct ESC/POS printing is off or fails).
 */
class ReceiptController extends Controller
{
    public function __invoke(TollTransaction $transaction): View
    {
        Gate::authorize('view', $transaction);

        return view('receipts.ticket', [
            'receipt' => ReceiptData::fromTransaction($transaction),
            'paperWidth' => (int) config('toll.printer.paper_width'),
            'padding' => collect(['top', 'right', 'bottom', 'left'])
                ->map(fn (string $side): string => max(0, (int) config("toll.printer.padding_{$side}")).'mm')
                ->implode(' '),
        ]);
    }
}
