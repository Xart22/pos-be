<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_drawers', function (Blueprint $table) {
            $table->date('business_date')->nullable()->after('id');
            $table->unsignedBigInteger('closed_by')->nullable()->after('closed_at');
            $table->index('business_date');
        });

        Schema::table('cashbons', function (Blueprint $table) {
            $table->timestamp('approved_at')->nullable()->after('status');
            $table->unsignedBigInteger('approved_by')->nullable()->after('approved_at');
        });

        // Backfill hari operasional. Baris lama yang belum punya closed_at dianggap sesi lama selesai,
        // supaya tidak terbaca sebagai drawer aktif setelah deploy.
        DB::table('cash_drawers')->orderBy('id')->chunkById(100, function ($rows) {
            foreach ($rows as $row) {
                $createdAt = Carbon::parse($row->created_at, config('app.timezone', 'Asia/Jakarta'));
                DB::table('cash_drawers')->where('id', $row->id)->update([
                    'business_date' => $createdAt->toDateString(),
                    'closed_at' => $row->closed_at ?? ($row->updated_at ?? $row->created_at),
                ]);
            }
        });

        DB::table('cashbons')
            ->where('status', 'Disetujui')
            ->whereNull('approved_at')
            ->orderBy('id')
            ->chunkById(100, function ($rows) {
                foreach ($rows as $row) {
                    DB::table('cashbons')->where('id', $row->id)->update([
                        'approved_at' => $row->updated_at ?? $row->created_at,
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('cash_drawers', function (Blueprint $table) {
            $table->dropIndex(['business_date']);
        });
        Schema::table('cash_drawers', function (Blueprint $table) {
            $table->dropColumn(['business_date', 'closed_by']);
        });
        Schema::table('cashbons', function (Blueprint $table) {
            $table->dropColumn(['approved_at', 'approved_by']);
        });
    }
};
