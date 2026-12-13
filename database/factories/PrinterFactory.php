<?php

namespace Database\Factories;

use App\Enums\PrinterConnection;
use App\Models\Booth;
use App\Models\Printer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Printer>
 */
class PrinterFactory extends Factory
{
    public function definition(): array
    {
        return [
            'booth_id' => Booth::factory(),
            'name' => 'P'.fake()->unique()->numberBetween(1, 99),
            'connection_type' => PrinterConnection::Ble,
            'address' => null,
            'paper_width' => Printer::DEFAULT_PAPER_WIDTH,
            'chars_per_line' => Printer::DEFAULT_CHARS_PER_LINE,
            'feed_top' => Printer::DEFAULT_FEED_TOP,
            'feed_bottom' => Printer::DEFAULT_FEED_BOTTOM,
            'padding_top' => Printer::DEFAULT_PADDING,
            'padding_bottom' => Printer::DEFAULT_PADDING,
            'padding_left' => Printer::DEFAULT_PADDING,
            'padding_right' => Printer::DEFAULT_PADDING,
            'auto_cut' => true,
            'print_qr' => true,
            'is_active' => true,
        ];
    }

    public function paper58(): static
    {
        return $this->state(['paper_width' => 58, 'chars_per_line' => 32]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
