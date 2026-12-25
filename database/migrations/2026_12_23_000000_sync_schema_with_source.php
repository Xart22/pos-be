<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->bigInteger('base_gaji')->default(0)->after('role');
            $table->enum('role', ['admin', 'kasir', 'owner', 'waiters', 'helper', 'barista'])->change();
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->integer('position')->default(0)->after('icon');
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->bigInteger('sub_total')->default(0)->after('discount');
            $table->string('customer_name')->nullable()->change();
        });

        Schema::table('recipes', function (Blueprint $table) {
            $table->foreignId('variant_options_id')
                ->nullable()
                ->after('instructions')
                ->constrained('variant_options')
                ->nullOnDelete();
        });

        Schema::table('transaction_detail_variants', function (Blueprint $table) {
            $table->renameColumn('variant_option_id', 'variant_options_id');
        });

        Schema::table('transaction_detail_variants', function (Blueprint $table) {
            $table->foreignId('variant_id')
                ->nullable()
                ->after('transaction_detail_id')
                ->constrained('variants')
                ->cascadeOnDelete();
            $table->dropColumn(['value', 'price']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('transaction_detail_variants', function (Blueprint $table) {
            $table->dropConstrainedForeignId('variant_id');
            $table->string('value')->default('');
            $table->bigInteger('price')->default(0);
        });

        Schema::table('transaction_detail_variants', function (Blueprint $table) {
            $table->renameColumn('variant_options_id', 'variant_option_id');
        });

        Schema::table('recipes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('variant_options_id');
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->dropColumn('sub_total');
            $table->string('customer_name')->nullable(false)->change();
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('position');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('base_gaji');
            $table->enum('role', ['admin', 'kasir', 'owner'])->change();
        });
    }
};
