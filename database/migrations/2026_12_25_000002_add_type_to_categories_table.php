<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->string('type', 20)->nullable()->after('icon');
        });

        // Backfill dari pengelompokan lama (berdasarkan ID) supaya laporan lama tetap konsisten.
        DB::table('categories')->whereIn('id', [2, 3, 4, 5, 6, 7, 8, 9, 18])->update(['type' => 'kitchen']);
        DB::table('categories')->whereIn('id', [1, 10, 11, 12, 14, 16, 17])->update(['type' => 'bar']);
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('type');
        });
    }
};
