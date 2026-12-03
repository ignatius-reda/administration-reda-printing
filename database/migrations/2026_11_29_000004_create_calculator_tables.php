<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('papers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->decimal('length_cm', 8, 2);
            $table->decimal('width_cm', 8, 2);
            $table->decimal('gsm', 8, 2);
            $table->bigInteger('price_per_kg');
            $table->timestamps();
        });

        Schema::create('rate_presets', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->enum('mode', ['lengkap', 'ongkos'])->default('lengkap');
            $table->boolean('is_default')->default(false);
            $table->json('config_json');
            $table->timestamps();
        });

        Schema::create('quotes', function (Blueprint $table) {
            $table->id();
            $table->enum('mode', ['lengkap', 'ongkos'])->default('lengkap');
            $table->string('job_name', 200);
            $table->string('customer_name', 150)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('unit', 30)->default('buku');
            $table->unsignedInteger('oplah')->nullable();
            $table->json('payload_json');
            $table->json('result_json');
            $table->bigInteger('total_cost')->default(0);
            $table->bigInteger('total_price')->default(0);
            $table->decimal('unit_price', 16, 2)->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotes');
        Schema::dropIfExists('rate_presets');
        Schema::dropIfExists('papers');
    }
};
