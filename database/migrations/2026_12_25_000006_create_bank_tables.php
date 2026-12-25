<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('type', 20)->default('bank'); // bank | qris | ewallet
            $table->string('account_number')->nullable();
            $table->bigInteger('opening_balance')->default(0);
            $table->bigInteger('current_balance')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('bank_mutations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_account_id')->constrained('bank_accounts')->cascadeOnDelete();
            $table->date('tanggal');
            $table->string('type', 20); // credit | debit
            $table->bigInteger('amount');
            $table->string('reference_type')->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('description')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['bank_account_id', 'tanggal']);
            $table->index(['reference_type', 'reference_id']);
        });

        Schema::create('payment_settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_account_id')->constrained('bank_accounts')->cascadeOnDelete();
            $table->date('tanggal');
            $table->bigInteger('gross_amount');
            $table->bigInteger('fee_amount')->default(0);
            $table->bigInteger('net_amount');
            $table->string('note')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('payment_settlement_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_settlement_id')->constrained('payment_settlements')->cascadeOnDelete();
            $table->foreignId('transaction_id')->constrained('transactions')->cascadeOnDelete();
            $table->bigInteger('amount');
            $table->timestamps();

            $table->unique('transaction_id');
        });

        Schema::table('cash_outs', function (Blueprint $table) {
            $table->unsignedBigInteger('bank_account_id')->nullable()->after('cashbon_id');
            $table->index('bank_account_id');
        });

        Schema::table('cashbons', function (Blueprint $table) {
            $table->unsignedBigInteger('bank_account_id')->nullable()->after('source');
            $table->index('bank_account_id');
        });
    }

    public function down(): void
    {
        Schema::table('cashbons', function (Blueprint $table) {
            $table->dropIndex(['bank_account_id']);
        });
        Schema::table('cashbons', function (Blueprint $table) {
            $table->dropColumn('bank_account_id');
        });
        Schema::table('cash_outs', function (Blueprint $table) {
            $table->dropIndex(['bank_account_id']);
        });
        Schema::table('cash_outs', function (Blueprint $table) {
            $table->dropColumn('bank_account_id');
        });
        Schema::dropIfExists('payment_settlement_items');
        Schema::dropIfExists('payment_settlements');
        Schema::dropIfExists('bank_mutations');
        Schema::dropIfExists('bank_accounts');
    }
};
