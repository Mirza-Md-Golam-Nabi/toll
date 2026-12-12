<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Receipt printers of a booth. Paper width and characters per line are set here by an
 * admin / manager; every phone assigned to the printer lays its receipts out from them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('printers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booth_id')->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->string('connection_type', 20)->default('ble');
            $table->string('address')->nullable();
            $table->unsignedTinyInteger('paper_width')->default(80);
            $table->unsignedTinyInteger('chars_per_line')->default(48);
            $table->boolean('auto_cut')->default(true);
            $table->boolean('print_qr')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('printers');
    }
};
