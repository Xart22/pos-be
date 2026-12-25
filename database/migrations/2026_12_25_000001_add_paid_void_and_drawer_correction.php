<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->timestamp('paid_at')->nullable()->after('payment_status');
            $table->timestamp('voided_at')->nullable()->after('paid_at');
            $table->unsignedBigInteger('voided_by')->nullable()->after('voided_at');
            $table->string('void_reason', 500)->nullable()->after('voided_by');
        });

        Schema::table('cash_drawers', function (Blueprint $table) {
            $table->timestamp('corrected_at')->nullable()->after('closed_by');
            $table->unsignedBigInteger('corrected_by')->nullable()->after('corrected_at');
            $table->string('correction_note', 500)->nullable()->after('corrected_by');
        });

        // Backfill: transaksi terbayar memakai updated_at (waktu settle untuk open bill lama) atau created_at.
        DB::table('transactions')->orderBy('id')->chunkById(200, function ($rows) {
            foreach ($rows as $row) {
                $isUnpaid = $row->payment_status === 'UNPAID';
                if ($isUnpaid || $row->paid_at !== null) {
                    continue;
                }
                DB::table('transactions')->where('id', $row->id)->update([
                    'paid_at' => $row->updated_at ?? $row->created_at,
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropColumn(['paid_at', 'voided_at', 'voided_by', 'void_reason']);
        });
        Schema::table('cash_drawers', function (Blueprint $table) {
            $table->dropColumn(['corrected_at', 'corrected_by', 'correction_note']);
        });
    }
};
