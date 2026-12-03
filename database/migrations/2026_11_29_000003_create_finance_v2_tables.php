<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 60)->unique();
            $table->string('name', 150);
            $table->bigInteger('opening_balance')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('revision')->default(1);
            $table->string('last_reason', 500)->nullable();
            $table->json('balance_check_json')->nullable();
            $table->timestamps();
        });

        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('position', 100)->nullable();
            $table->bigInteger('base_salary')->default(0);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('revision')->default(1);
            $table->string('last_reason', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('loans', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('lender', 150);
            $table->bigInteger('opening_balance')->default(0);
            $table->bigInteger('installment')->default(0);
            $table->date('next_due_date')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('revision')->default(1);
            $table->string('last_reason', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->uuid('payment_uuid')->unique();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('account_id')->nullable()->constrained('finance_accounts')->nullOnDelete();
            $table->date('payment_date')->index();
            $table->bigInteger('amount');
            $table->string('method', 100)->default('Pembayaran');
            $table->text('notes')->nullable();
            $table->string('request_id', 100)->nullable()->unique();
            $table->unsignedInteger('revision')->default(1);
            $table->boolean('is_active')->default(true)->index();
            $table->string('last_reason', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('payment_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('revision');
            $table->string('request_id', 100)->nullable()->unique();
            $table->json('snapshot_json');
            $table->string('reason', 500);
            $table->string('actor_name', 150)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['payment_id', 'revision']);
        });

        Schema::create('finance_entries', function (Blueprint $table) {
            $table->id();
            $table->uuid('entry_uuid')->unique();
            $table->enum('kind', [
                'EXPENSE', 'STOCK', 'ASSET', 'SALARY', 'BONUS',
                'LOAN_DRAW', 'LOAN_PAY', 'TRANSFER', 'ADJUST', 'OWNER', 'OTHER_IN',
            ])->index();
            $table->date('entry_date')->index();
            $table->foreignId('account_id')->constrained('finance_accounts')->restrictOnDelete();
            $table->foreignId('target_account_id')->nullable()->constrained('finance_accounts')->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('loan_id')->nullable()->constrained()->nullOnDelete();

            $table->string('description', 500);
            $table->string('category', 100)->nullable()->index();
            $table->string('supplier', 150)->nullable();
            $table->bigInteger('amount');

            // Breakdown khusus pinjaman, gaji, dan penyesuaian saldo
            $table->bigInteger('principal')->default(0);
            $table->bigInteger('interest')->default(0);
            $table->bigInteger('fee')->default(0);
            $table->bigInteger('salary_base')->default(0);
            $table->bigInteger('salary_extra')->default(0);
            $table->bigInteger('salary_deduction')->default(0);
            $table->date('period_from')->nullable();
            $table->date('period_to')->nullable();
            $table->date('next_due_date')->nullable();
            $table->bigInteger('adjust_actual')->nullable();
            $table->bigInteger('adjust_before')->nullable();
            $table->bigInteger('adjust_delta')->nullable();

            $table->json('items_json')->nullable();
            $table->string('evidence_path', 255)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedInteger('revision')->default(1);
            $table->string('request_id', 100)->nullable()->unique();
            $table->string('last_reason', 500)->nullable();
            $table->string('actor_name', 150)->nullable();
            $table->timestamps();
        });

        Schema::create('finance_entry_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('finance_entry_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('revision');
            $table->string('request_id', 100)->nullable()->unique();
            $table->json('snapshot_json');
            $table->string('reason', 500);
            $table->string('actor_name', 150)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['finance_entry_id', 'revision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_entry_revisions');
        Schema::dropIfExists('finance_entries');
        Schema::dropIfExists('payment_revisions');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('loans');
        Schema::dropIfExists('employees');
        Schema::dropIfExists('finance_accounts');
    }
};
