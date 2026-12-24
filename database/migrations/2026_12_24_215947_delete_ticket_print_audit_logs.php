<?php

use App\Enums\AuditEvent;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Issuing and reprinting tickets is no longer written to the audit log: the ticket row already holds
 * it, and one audit entry per vehicle made the table as large as the tickets themselves. This removes
 * the entries already stored. They cannot be brought back.
 */
return new class extends Migration
{
    public function up(): void
    {
        $events = [AuditEvent::TicketIssued->value, AuditEvent::TicketReprinted->value];

        do {
            $deleted = DB::table('audit_logs')->whereIn('event', $events)->limit(5000)->delete();
        } while ($deleted > 0);
    }

    public function down(): void
    {
        //
    }
};
