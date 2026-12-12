<?php

namespace App\Models;

use App\Enums\PrinterConnection;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasActiveScope;
use Database\Factories\MobileDeviceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An Android phone running the offline collection app.
 * Its access token is stored only as a SHA-256 hash.
 */
#[Fillable(['device_uuid', 'booth_id', 'code', 'name', 'user_id', 'printer_id', 'printer_connection', 'printer_updated_at', 'token_hash', 'is_active', 'last_seen_at', 'last_synced_at'])]
#[Hidden(['token_hash'])]
class MobileDevice extends Model
{
    /** @use HasFactory<MobileDeviceFactory> */
    use Auditable, HasActiveScope, HasFactory;

    protected array $auditExclude = ['token_hash', 'last_seen_at', 'last_synced_at', 'printer_updated_at'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'printer_connection' => PrinterConnection::class,
            'printer_updated_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'last_synced_at' => 'datetime',
        ];
    }

    /** Stamps every change of the printer setting, so a phone's offline change cannot overwrite a newer one. */
    protected static function booted(): void
    {
        static::saving(function (MobileDevice $device): void {
            if ($device->exists && $device->isDirty(['printer_id', 'printer_connection'])) {
                $device->printer_updated_at = now();
            }
        });
    }

    public function booth(): BelongsTo
    {
        return $this->belongsTo(Booth::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function printer(): BelongsTo
    {
        return $this->belongsTo(Printer::class);
    }

    public function shiftSessions(): HasMany
    {
        return $this->hasMany(ShiftSession::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(TollTransaction::class);
    }

    /** The phone's own connection, or else its printer's. Null when neither is set (the phone keeps its local choice). */
    public function effectivePrinterConnection(): ?PrinterConnection
    {
        return $this->printer_connection ?? $this->printer?->connection_type;
    }

    /**
     * The printer setting the phone app works with: its assigned printer, its own connection
     * override and every active printer of its booth (the operator may switch while offline).
     *
     * @return array{printer_id: ?int, connection: ?string, updated_at: ?string, available: list<array<string, mixed>>}
     */
    public function printerSettings(): array
    {
        return [
            'printer_id' => $this->printer_id,
            'connection' => $this->printer_connection?->value,
            'updated_at' => $this->printer_updated_at?->toDateTimeString(),
            'available' => Printer::query()
                ->where('booth_id', $this->booth_id)
                ->active()
                ->orderBy('name')
                ->get()
                ->map(fn (Printer $printer): array => $printer->profile())
                ->all(),
        ];
    }

    public static function hashToken(string $plainToken): string
    {
        return hash('sha256', $plainToken);
    }

    /** Ticket number prefix for this phone, e.g. "B01-M2". */
    public function ticketPrefix(): string
    {
        return $this->booth->code.'-'.$this->code;
    }
}
