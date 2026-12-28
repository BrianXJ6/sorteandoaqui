<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. The charge of the activation fee of a raffle: one row per PIX that was asked from the gateway, with the
     * amount that was asked, so a later change of the raffle cannot change what was charged.
     */
    public function up(): void
    {
        Schema::create('activation_charges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('raffle_id')->constrained()->cascadeOnDelete();
            $table->uuid('reference')->unique();
            $table->unsignedInteger('amount_cents');
            $table->string('status')->default('pending');
            $table->string('gateway_payment_id')->nullable()->unique();
            $table->text('qr_code')->nullable();
            $table->string('ticket_url')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['raffle_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('activation_charges');
    }
};
