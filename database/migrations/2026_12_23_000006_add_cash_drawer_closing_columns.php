<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_drawers', function (Blueprint $table) {
            $table->bigInteger('closing_balance')->nullable()->after('opening_balance');
            $table->bigInteger('expected_balance')->nullable()->after('closing_balance');
            $table->bigInteger('difference')->nullable()->after('expected_balance');
            $table->timestamp('closed_at')->nullable()->after('difference');
        });
    }

    public function down(): void
    {
        Schema::table('cash_drawers', function (Blueprint $table) {
            $table->dropColumn(['closed_at', 'difference', 'expected_balance', 'closing_balance']);
        });
    }
};
