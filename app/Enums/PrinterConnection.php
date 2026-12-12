<?php

namespace App\Enums;

use App\Enums\Concerns\EnumHelpers;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * How the phone app hands a receipt to its printer. The phone's browser cannot open raw
 * network sockets, so LAN / WiFi printers are reached through the RawBT app as well.
 */
enum PrinterConnection: string implements HasColor, HasLabel
{
    use EnumHelpers;

    /** Web Bluetooth straight from the app — BLE printers only, no extra app needed. */
    case Ble = 'ble';

    /** The RawBT Android app — classic Bluetooth, USB, LAN or WiFi printers. */
    case Rawbt = 'rawbt';

    /** The Android print dialog. */
    case Browser = 'browser';

    case None = 'none';

    public function getColor(): string
    {
        return match ($this) {
            self::Ble => 'primary',
            self::Rawbt => 'info',
            self::Browser => 'warning',
            self::None => 'gray',
        };
    }
}
