<?php

use App\Enums\ReceiptItem;

return [

    /*
    | booth   = installed on the toll booth PC (local MySQL, works offline, pushes data).
    | central = online server that receives data from booths and serves reports.
    */
    'mode' => env('TOLL_MODE', 'booth'),

    /* Code of the booth this installation represents (booth mode). */
    'booth_code' => env('TOLL_BOOTH_CODE', 'B01'),

    'sync' => [
        'central_url' => env('TOLL_CENTRAL_URL'),
        'token' => env('TOLL_SYNC_TOKEN'),
        'batch_size' => (int) env('TOLL_SYNC_BATCH', 200),
        'timeout' => (int) env('TOLL_SYNC_TIMEOUT', 20),
    ],

    'printer' => [
        // escpos = print directly to the thermal printer, browser = open a printable receipt page.
        'driver' => env('TOLL_PRINTER_DRIVER', 'browser'),
        // windows (shared printer name) | network (IP) | file (device path / debug file)
        'connector' => env('TOLL_PRINTER_CONNECTOR', 'windows'),
        'target' => env('TOLL_PRINTER_TARGET', 'POS58'),
        'port' => (int) env('TOLL_PRINTER_PORT', 9100),
        // Paper roll width in mm (58 / 80) and characters per line in the standard font (32 / 48).
        // Phones use the printer set up on the Printers page instead.
        'paper_width' => (int) env('TOLL_PRINTER_PAPER', 80),
        'chars_per_line' => (int) env('TOLL_PRINTER_CHARS', 48),
        // Blank lines fed before and after the receipt (escpos driver).
        'feed_top' => (int) env('TOLL_PRINTER_FEED_TOP', 0),
        'feed_bottom' => (int) env('TOLL_PRINTER_FEED_BOTTOM', 2),
        // Page padding in mm around the receipt (browser driver).
        'padding_top' => (int) env('TOLL_PRINTER_PADDING_TOP', 3),
        'padding_bottom' => (int) env('TOLL_PRINTER_PADDING_BOTTOM', 6),
        'padding_left' => (int) env('TOLL_PRINTER_PADDING_LEFT', 3),
        'padding_right' => (int) env('TOLL_PRINTER_PADDING_RIGHT', 3),
    ],

    /* Editable from the Settings page; these are the fallbacks. */
    'defaults' => [
        'bridge_name_bn' => 'সৈয়দ মাছ-উদ রুমী সেতু',
        'bridge_name_en' => 'Syed Mash-ud Rumi Bridge',
        // Letter size of the bridge name on the receipt, 1 to 4 times the normal width / height.
        'bridge_name_width' => 1,
        'bridge_name_height' => 1,
        'receipt_lessee' => 'Lessee: M/S Three Star Agro Industries',
        'receipt_division' => 'Roads Division, Kushtia',
        'receipt_header' => 'TOLL RECEIPT',
        'receipt_footer' => 'Thank you. Have a safe journey.',
        'helpline' => '',
        'currency' => '৳',
        // What is printed on the receipt, comma separated (App\Enums\ReceiptItem).
        'receipt_items' => implode(',', ReceiptItem::values()),

        // Old toll transactions are pruned daily to keep the database small. When enabled, only the
        // last `retention_days` days of tickets are kept; older ones are deleted. Shift summaries and
        // the audit trail are not touched. Configured on the Settings page (central / stand-alone).
        'retention_enabled' => true,
        'retention_days' => 7,
    ],
];
