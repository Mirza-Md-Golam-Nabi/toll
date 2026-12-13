<?php

namespace App\Models;

use App\Enums\PrinterConnection;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasActiveScope;
use Database\Factories\PrinterFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A receipt printer of a booth. Phones lay their receipts out with its paper width and
 * characters per line, and print through its connection unless the phone overrides it.
 * (The column is `connection_type` because Eloquent models already use `$connection`.)
 */
#[Fillable(['booth_id', 'name', 'connection_type', 'address', 'paper_width', 'chars_per_line', 'feed_top', 'feed_bottom', 'padding_top', 'padding_bottom', 'padding_left', 'padding_right', 'auto_cut', 'print_qr', 'is_active'])]
class Printer extends Model
{
    /** @use HasFactory<PrinterFactory> */
    use Auditable, HasActiveScope, HasFactory;

    public const DEFAULT_PAPER_WIDTH = 80;

    public const DEFAULT_CHARS_PER_LINE = 48;

    /** Blank lines fed before a receipt (ESC/POS). */
    public const DEFAULT_FEED_TOP = 0;

    /** Blank lines fed after a receipt, before it is cut or torn off (ESC/POS). */
    public const DEFAULT_FEED_BOTTOM = 3;

    /** Page padding on each side in mm (browser print). */
    public const DEFAULT_PADDING = 3;

    protected function casts(): array
    {
        return [
            'connection_type' => PrinterConnection::class,
            'paper_width' => 'integer',
            'chars_per_line' => 'integer',
            'feed_top' => 'integer',
            'feed_bottom' => 'integer',
            'padding_top' => 'integer',
            'padding_bottom' => 'integer',
            'padding_left' => 'integer',
            'padding_right' => 'integer',
            'auto_cut' => 'boolean',
            'print_qr' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** A connection chosen by the admin replaces any phone's own choice for this printer. */
    protected static function booted(): void
    {
        static::updated(function (Printer $printer): void {
            if ($printer->wasChanged('connection_type')) {
                $printer->mobileDevices()
                    ->whereNotNull('printer_connection')
                    ->each(fn (MobileDevice $device) => $device->update(['printer_connection' => null]));
            }
        });
    }

    public function booth(): BelongsTo
    {
        return $this->belongsTo(Booth::class);
    }

    public function mobileDevices(): HasMany
    {
        return $this->hasMany(MobileDevice::class);
    }

    /**
     * Characters per line in the printer's standard font (12 dots wide at 8 dots/mm):
     * 58mm paper prints 48mm wide (32 chars), 80mm paper prints 72mm wide (48 chars).
     */
    public static function suggestedCharsPerLine(int $paperWidth): int
    {
        $printableWidth = $paperWidth - ($paperWidth >= 76 ? 8 : 10);

        return max(16, intdiv($printableWidth * 8, 12));
    }

    /**
     * Layout of the printer as the phone app uses it.
     *
     * @return array{id: int, name: string, connection: string, address: ?string, paper_width: int, chars_per_line: int, feed_top: int, feed_bottom: int, padding_top: int, padding_bottom: int, padding_left: int, padding_right: int, auto_cut: bool, print_qr: bool}
     */
    public function profile(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'connection' => $this->connection_type->value,
            'address' => $this->address,
            'paper_width' => $this->paper_width,
            'chars_per_line' => $this->chars_per_line,
            'feed_top' => $this->feed_top,
            'feed_bottom' => $this->feed_bottom,
            'padding_top' => $this->padding_top,
            'padding_bottom' => $this->padding_bottom,
            'padding_left' => $this->padding_left,
            'padding_right' => $this->padding_right,
            'auto_cut' => $this->auto_cut,
            'print_qr' => $this->print_qr,
        ];
    }
}
