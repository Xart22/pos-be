<?php

use App\Support\BusinessDay;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_outs', function (Blueprint $table) {
            $table->unsignedBigInteger('cashbon_id')->nullable()->after('bahan_baku_id');
            $table->unique('cashbon_id');
        });

        // Backfill kasbon yang sudah disetujui menjadi Cash Out tunai (tanpa nama pegawai).
        DB::table('cashbons')->where('status', 'Disetujui')->orderBy('id')->chunkById(100, function ($rows) {
            foreach ($rows as $cashbon) {
                if (DB::table('cash_outs')->where('cashbon_id', $cashbon->id)->exists()) {
                    continue;
                }
                $approvedAt = $cashbon->approved_at ?? $cashbon->updated_at ?? $cashbon->created_at;
                if (!$approvedAt) {
                    continue;
                }
                DB::table('cash_outs')->insert([
                    'tanggal' => BusinessDay::dateFor($approvedAt),
                    'bahan_baku_id' => null,
                    'cashbon_id' => $cashbon->id,
                    'description' => 'Kasbon pegawai',
                    'kategori' => 'Lainnya',
                    'source' => 'Cash',
                    'amount' => (int) round((float) $cashbon->jumlah),
                    'created_at' => $approvedAt,
                    'updated_at' => $approvedAt,
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('cash_outs', function (Blueprint $table) {
            $table->dropUnique(['cashbon_id']);
        });
        Schema::table('cash_outs', function (Blueprint $table) {
            $table->dropColumn('cashbon_id');
        });
    }
};
