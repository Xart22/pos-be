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
        Schema::table('transaction_details', function (Blueprint $table) {
            $table->bigInteger('price')->nullable()->after('quantity');
        });

        Schema::table('transaction_detail_variants', function (Blueprint $table) {
            $table->bigInteger('price')->nullable()->after('variant_options_id');
        });

        Schema::create('transaction_detail_ingredients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_detail_id')->constrained('transaction_details')->cascadeOnDelete();
            $table->foreignId('bahan_baku_id')->nullable()->constrained('bahan_bakus')->nullOnDelete();
            $table->string('name');
            $table->string('unit')->nullable();
            $table->decimal('quantity', 12, 3)->default(0);
            $table->decimal('unit_cost', 18, 4)->default(0);
            $table->decimal('total_cost', 18, 2)->default(0);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transaction_detail_ingredients');

        Schema::table('transaction_detail_variants', function (Blueprint $table) {
            $table->dropColumn('price');
        });

        Schema::table('transaction_details', function (Blueprint $table) {
            $table->dropColumn('price');
        });
    }
};
