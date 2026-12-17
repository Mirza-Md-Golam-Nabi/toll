<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasLabel;

/**
 * What can be printed on a receipt, in printing order. The Settings page picks which; the
 * choice is stored comma separated (setting `receipt_items`) and also read by the phone app.
 */
enum ReceiptItem: string implements HasLabel
{
    use EnumHelpers;

    case BridgeName = 'bridge_name';
    case Lessee = 'lessee';
    case Division = 'division';
    case Header = 'header';
    case TicketNo = 'ticket_no';
    case Date = 'date';
    case Vehicle = 'vehicle';
    case Plate = 'plate';
    case ExemptReason = 'exempt_reason';
    case Amount = 'amount';
    case Footer = 'footer';
    case Helpline = 'helpline';
}
