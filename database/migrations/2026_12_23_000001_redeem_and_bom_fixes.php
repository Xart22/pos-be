<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->boolean('is_redeem')->default(false)->after('status');
            $table->enum('payment_method', ['CASH', 'TRANSFER', 'QRIS', 'REDEEM'])->change();
        });

        Schema::table('bahan_bakus', function (Blueprint $table) {
            $table->boolean('is_redeem_excluded')->default(false)->after('satuan');
            $table->decimal('stock', 14, 3)->default(0)->change();
        });

        Schema::table('bahans', function (Blueprint $table) {
            $table->decimal('jumlah', 12, 3)->change();
        });

        // Preserve the previous redeem behavior for existing data.
        DB::table('bahan_bakus')->whereIn('id', [4, 11, 10])->update(['is_redeem_excluded' => true]);
        DB::table('transactions')->where('total_price', 0)->update(['is_redeem' => true]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('transactions')->where('is_redeem', true)->update(['is_redeem' => false]);

        Schema::table('bahans', function (Blueprint $table) {
            $table->bigInteger('jumlah')->change();
        });

        Schema::table('bahan_bakus', function (Blueprint $table) {
            $table->dropColumn('is_redeem_excluded');
            $table->integer('stock')->default(0)->change();
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->enum('payment_method', ['CASH', 'TRANSFER', 'QRIS'])->change();
            $table->dropColumn('is_redeem');
        });
    }
};
