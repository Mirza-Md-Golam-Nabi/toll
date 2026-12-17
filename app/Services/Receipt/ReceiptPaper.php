<?php

namespace App\Services\Receipt;

use App\Models\MobileDevice;
use App\Models\Printer;
use Illuminate\Support\Collection;

/**
 * The paper a receipt is printed on: its size and the blank space around the receipt.
 */
final readonly class ReceiptPaper
{
    /** A thermal character is 12 dots wide at 8 dots/mm. */
    private const CHAR_WIDTH_MM = 1.5;

    private const LINE_HEIGHT_MM = 3.75;

    private function __construct(
        public int $width,
        public int $charsPerLine,
        private float $top,
        private float $bottom,
        private int $sides = 0,
    ) {}

    /** Paper of the booth PC (config/toll.php): spaced by feed lines when printed directly, else by page padding. */
    public static function boothPc(bool $isDirect): self
    {
        $config = fn (string $key): int => max(0, (int) config("toll.printer.{$key}"));

        return new self(
            $config('paper_width'),
            max(1, $config('chars_per_line')),
            $isDirect ? $config('feed_top') * self::LINE_HEIGHT_MM : $config('padding_top'),
            $isDirect ? $config('feed_bottom') * self::LINE_HEIGHT_MM : $config('padding_bottom'),
            $isDirect ? 0 : $config('padding_left') + $config('padding_right'),
        );
    }

    /** Paper of the printer assigned to the phone; without a usable one the app assumes an 80mm roll. */
    public static function forPhone(?MobileDevice $device): self
    {
        $printer = $device?->printer;

        return self::forPrinter($printer?->is_active && $printer->booth_id === $device->booth_id ? $printer : null);
    }

    /** @return Collection<int, self> one for every paper size of the phones' printers */
    public static function ofPhones(): Collection
    {
        $papers = Printer::query()->active()->orderBy('name')->get()->toBase()->map(self::forPrinter(...));

        return ($papers->isEmpty() ? collect([self::forPrinter(null)]) : $papers)
            ->unique(fn (self $paper): string => $paper->width.'|'.$paper->charsPerLine)
            ->values();
    }

    /** CSS variables of public/mobile/receipt.css. */
    public function style(): string
    {
        $charWidth = min(self::CHAR_WIDTH_MM, ($this->width - $this->sides) / $this->charsPerLine);

        return "--paper: {$this->width}mm; --padding: {$this->top}mm 0 {$this->bottom}mm; --char: {$charWidth}mm; --chars: {$this->charsPerLine}";
    }

    private static function forPrinter(?Printer $printer): self
    {
        return new self(
            $printer->paper_width ?? Printer::DEFAULT_PAPER_WIDTH,
            $printer->chars_per_line ?? Printer::DEFAULT_CHARS_PER_LINE,
            ($printer->feed_top ?? Printer::DEFAULT_FEED_TOP) * self::LINE_HEIGHT_MM,
            ($printer->feed_bottom ?? Printer::DEFAULT_FEED_BOTTOM) * self::LINE_HEIGHT_MM,
        );
    }
}
