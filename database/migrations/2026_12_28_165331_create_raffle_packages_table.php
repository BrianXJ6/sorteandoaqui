<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. The packages of quotas of a raffle: a quantity that becomes a button on the public page and, when it has a
     * total value, a promotion. Without a total value the package is only a shortcut and costs the quantity times the price.
     */
    public function up(): void
    {
        Schema::create('raffle_packages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('raffle_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('total_cents')->nullable();
            $table->timestamps();

            $table->unique(['raffle_id', 'quantity']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('raffle_packages');
    }
};
