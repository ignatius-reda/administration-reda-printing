<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('job_no', 50)->unique();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('customer_name', 150)->index();
            $table->string('customer_phone', 40)->nullable();
            $table->enum('segment', ['broker', 'real'])->default('broker')->index();
            $table->string('title', 200);
            $table->string('order_type', 60)->default('Lainnya');
            $table->string('received_by', 100)->nullable();
            $table->date('entry_date')->index();
            $table->date('deadline')->nullable()->index();
            $table->string('priority', 30)->default('Biasa');
            $table->string('production_status', 40)->default('Baru')->index();

            // Nominal uang dalam rupiah bulat (BIGINT) untuk menghindari error floating point
            $table->bigInteger('subtotal')->default(0);
            $table->bigInteger('extra_cost')->default(0);
            $table->bigInteger('discount')->default(0);
            $table->decimal('ppn_percent', 5, 2)->default(0);
            $table->bigInteger('total')->default(0);
            $table->bigInteger('paid')->default(0);
            $table->bigInteger('remaining')->default(0);
            $table->bigInteger('material_cost')->default(0);
            $table->bigInteger('other_cost')->default(0);
            $table->bigInteger('margin')->default(0);

            $table->date('invoice_date')->nullable()->index();
            $table->date('due_date')->nullable()->index();
            $table->date('print_completed_date')->nullable();
            $table->unsignedInteger('quantity_count')->nullable();
            $table->string('quantity_unit', 30)->default('buku');
            $table->json('calculation_json')->nullable();
            $table->string('spk_pdf_path', 255)->nullable();
            $table->string('invoice_pdf_path', 255)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('job_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('line_no')->default(1);
            $table->string('print_type', 60)->default('Buku');
            $table->string('title', 200)->nullable();
            $table->string('paper_size', 100)->nullable();
            $table->string('paper_type', 100)->nullable();
            $table->decimal('quantity', 14, 2)->nullable();
            $table->string('color', 80)->nullable();
            $table->string('banner_material', 80)->nullable();
            $table->decimal('length_m', 10, 2)->nullable();
            $table->decimal('width_m', 10, 2)->nullable();
            $table->string('finishing', 150)->nullable();
            $table->string('machine', 120)->nullable();
            $table->string('druk', 120)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['order_id', 'line_no']);
        });

        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('line_no')->default(1);
            $table->string('item_type', 30)->default('Cetak');
            $table->string('description', 255);
            $table->decimal('qty', 14, 2)->default(1);
            $table->string('unit', 30)->nullable();
            $table->decimal('unit_price', 16, 2)->default(0);
            $table->bigInteger('subtotal')->default(0);
            $table->unsignedInteger('folds')->nullable();
            $table->enum('calc_mode', ['unit', 'sum', 'fixed', 'direct'])->default('unit');
            $table->json('components_json')->nullable();
            $table->bigInteger('fixed_cost')->default(0);
            $table->string('formula_text', 255)->nullable();
            $table->timestamps();

            $table->index(['order_id', 'line_no']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_items');
        Schema::dropIfExists('job_details');
        Schema::dropIfExists('orders');
    }
};
