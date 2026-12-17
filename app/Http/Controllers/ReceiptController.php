<?php

namespace App\Http\Controllers;

use App\Models\TollTransaction;
use App\Services\Receipt\ReceiptData;
use App\Services\Receipt\ReceiptView;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;

/**
 * Browser-printable receipt sized to the configured paper width (fallback when direct ESC/POS printing is off or fails).
 */
class ReceiptController extends Controller
{
    public function __invoke(TollTransaction $transaction, ReceiptView $view): View
    {
        Gate::authorize('view', $transaction);

        return $view->page(ReceiptData::fromTransaction($transaction));
    }
}
