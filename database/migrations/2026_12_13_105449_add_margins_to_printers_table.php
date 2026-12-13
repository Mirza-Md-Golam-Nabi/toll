<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Blank space around a receipt: feed lines before and after it for ESC/POS printing,
 * and page padding in mm for the browser print fallback.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('printers', function (Blueprint $table) {
            $table->unsignedTinyInteger('feed_top')->default(0)->after('chars_per_line');
            $table->unsignedTinyInteger('feed_bottom')->default(3)->after('feed_top');
            $table->unsignedTinyInteger('padding_top')->default(3)->after('feed_bottom');
            $table->unsignedTinyInteger('padding_bottom')->default(3)->after('padding_top');
            $table->unsignedTinyInteger('padding_left')->default(3)->after('padding_bottom');
            $table->unsignedTinyInteger('padding_right')->default(3)->after('padding_left');
        });
    }

    public function down(): void
    {
        Schema::table('printers', function (Blueprint $table) {
            $table->dropColumn(['feed_top', 'feed_bottom', 'padding_top', 'padding_bottom', 'padding_left', 'padding_right']);
        });
    }
};
