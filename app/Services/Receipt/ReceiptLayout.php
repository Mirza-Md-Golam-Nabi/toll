<?php

namespace App\Services\Receipt;

use Normalizer;

/**
 * The one receipt layout: the lines that go on paper, whatever prints them (thermal printer or
 * browser). Same as lines() in public/mobile/receipt-core.js, which phones print with offline;
 * change both together (ReceiptLayoutTest compares them).
 */
final class ReceiptLayout
{
    /** Lines with at least this many characters (80mm-class paper) get the amount in double width too. */
    private const WIDE_CHARS = 42;

    /**
     * Blank texts take no line.
     *
     * @return list<array{text: string, center: bool, bold: bool, width: int, height: int, reverse: bool}>
     */
    public static function lines(ReceiptData $receipt, int $charsPerLine): array
    {
        $line = fn (string $text, bool $center = true, bool $bold = false, int $width = 1, int $height = 1, bool $reverse = false): array => array_map(
            fn (string $part): array => ['text' => $part, 'center' => $center, 'bold' => $bold, 'width' => $width, 'height' => $height, 'reverse' => $reverse],
            self::wrap(self::ascii($text), intdiv($charsPerLine, $width)),
        );
        $rule = $line(str_repeat('-', $charsPerLine));
        $rows = array_values(array_filter($receipt->rows, fn (array $row): bool => self::ascii($row[1]) !== ''));

        return array_merge(...[
            $line($receipt->title, bold: true, width: $receipt->titleWidth, height: $receipt->titleHeight),
            ...array_map(fn (string $text): array => $line($text), $receipt->headers),
            $receipt->duplicate ? $line('DUPLICATE', reverse: true) : [],
            $rule,
            ...array_map(fn (array $row): array => $line("{$row[0]}: {$row[1]}", center: false), $rows),
            $rows === [] ? [] : $rule,
            $line(($receipt->exempt ? 'EXEMPT ' : '').$receipt->amount, bold: true, width: $charsPerLine >= self::WIDE_CHARS ? 2 : 1, height: 2),
            ...array_map(fn (string $text): array => $line($text), $receipt->footers),
        ]);
    }

    /** Thermal printers only print plain ASCII reliably (no Bangla glyphs). */
    private static function ascii(string $text): string
    {
        $ascii = preg_replace('/[^\x20-\x7E]/u', '', (string) Normalizer::normalize($text, Normalizer::FORM_KD));

        return trim((string) preg_replace('/ +/', ' ', (string) $ascii));
    }

    /**
     * Breaks a text between words; only a word longer than the line is cut.
     *
     * @return list<string>
     */
    private static function wrap(string $text, int $width): array
    {
        return $text === '' ? [] : explode("\n", wordwrap($text, max(1, $width), "\n", true));
    }
}
