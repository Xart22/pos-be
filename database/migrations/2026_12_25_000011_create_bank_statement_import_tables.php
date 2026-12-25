<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_import_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_account_id')->constrained('bank_accounts')->cascadeOnDelete();
            $table->string('filename');
            $table->string('file_hash', 64);
            $table->string('account_no')->nullable();
            $table->string('account_name')->nullable();
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->decimal('starting_balance', 18, 2)->nullable();
            $table->decimal('ending_balance', 18, 2)->nullable();
            $table->decimal('total_credit', 18, 2)->default(0);
            $table->decimal('total_debit', 18, 2)->default(0);
            $table->unsignedInteger('imported_rows')->default(0);
            $table->unsignedInteger('matched_rows')->default(0);
            $table->unsignedInteger('unmatched_rows')->default(0);
            $table->unsignedInteger('duplicate_rows')->default(0);
            $table->json('warnings')->nullable();
            $table->unsignedBigInteger('imported_by')->nullable();
            $table->timestamps();

            $table->unique(['bank_account_id', 'file_hash']);
        });

        Schema::create('bank_statement_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_account_id')->constrained('bank_accounts')->cascadeOnDelete();
            $table->foreignId('bank_import_batch_id')->constrained('bank_import_batches')->cascadeOnDelete();
            $table->date('tanggal');
            $table->text('description');
            $table->string('branch')->nullable();
            $table->decimal('amount', 18, 2);
            $table->string('type', 20); // credit | debit
            $table->decimal('balance_after', 18, 2)->nullable();
            $table->string('external_hash', 64);
            $table->unsignedBigInteger('matched_mutation_id')->nullable();
            $table->string('match_status', 20)->default('unmatched');
            $table->timestamps();

            $table->unique(['bank_account_id', 'external_hash']);
            $table->index(['bank_account_id', 'tanggal']);
            $table->index('matched_mutation_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_statement_lines');
        Schema::dropIfExists('bank_import_batches');
    }
};
