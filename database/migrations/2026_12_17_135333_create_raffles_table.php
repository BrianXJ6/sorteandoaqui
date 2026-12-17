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
        Schema::create('raffles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('receiving_account_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('prize_name', 100);
            $table->text('description')->nullable();
            $table->string('status')->default('draft');
            $table->string('modality')->nullable();
            $table->unsignedInteger('total_numbers')->nullable();
            $table->unsignedInteger('number_price_cents')->nullable();
            $table->string('tier')->nullable();
            $table->unsignedTinyInteger('reservation_expiry_hours')->default(1);
            $table->unsignedInteger('max_simultaneous_reservations')->default(10);
            $table->date('expected_draw_date')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('raffles');
    }
};
