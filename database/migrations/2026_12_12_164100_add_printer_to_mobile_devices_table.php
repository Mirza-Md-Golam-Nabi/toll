<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Each phone prints on its own printer. `printer_connection` overrides the printer's
 * connection for this phone only; `printer_updated_at` lets the server detect that an
 * admin changed the setting while the phone was offline.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mobile_devices', function (Blueprint $table) {
            $table->foreignId('printer_id')->nullable()->after('user_id')->constrained()->nullOnDelete();
            $table->string('printer_connection', 20)->nullable()->after('printer_id');
            $table->timestamp('printer_updated_at')->nullable()->after('printer_connection');
        });
    }

    public function down(): void
    {
        Schema::table('mobile_devices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('printer_id');
            $table->dropColumn(['printer_connection', 'printer_updated_at']);
        });
    }
};
