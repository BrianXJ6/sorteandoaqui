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
        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('raffle_id')->constrained()->cascadeOnDelete();
            $table->string('token', 64)->unique();
            $table->string('buyer_name', 100);
            $table->string('buyer_email');
            $table->string('buyer_phone', 20)->nullable();
            $table->string('status');
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('amount_cents');
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['raffle_id', 'status']);
            $table->index(['raffle_id', 'buyer_email']);
            $table->index(['status', 'expires_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('purchases');
    }
};
