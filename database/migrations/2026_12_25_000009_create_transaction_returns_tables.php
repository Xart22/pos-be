<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transaction_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id')->constrained('transactions')->cascadeOnDelete();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->date('tanggal');
            $table->string('refund_method', 20); // Cash | Transfer
            $table->unsignedBigInteger('bank_account_id')->nullable();
            $table->bigInteger('total_refund');
            $table->bigInteger('hpp_reversed')->default(0);
            $table->unsignedBigInteger('cash_out_id')->nullable();
            $table->string('reason', 500);
            $table->timestamps();

            $table->index(['tanggal']);
            $table->index(['transaction_id']);
        });

        Schema::create('transaction_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_return_id')->constrained('transaction_returns')->cascadeOnDelete();
            $table->foreignId('transaction_detail_id')->constrained('transaction_details')->cascadeOnDelete();
            $table->integer('quantity');
            $table->bigInteger('amount');
            $table->boolean('restock')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transaction_return_items');
        Schema::dropIfExists('transaction_returns');
    }
};
