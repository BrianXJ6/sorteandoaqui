<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. The extra prizes of a raffle: a bonus number, which rewards whoever buys that number, and the places
     * of the ranking of buyers, which reward who bought the most. A bonus number has its number and a place of the ranking
     * has its position, and neither can repeat inside a raffle.
     */
    public function up(): void
    {
        Schema::create('raffle_prizes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('raffle_id')->constrained()->cascadeOnDelete();
            $table->string('kind');
            $table->string('name', 120);
            $table->unsignedInteger('number')->nullable();
            $table->unsignedTinyInteger('position')->nullable();
            $table->timestamps();

            $table->unique(['raffle_id', 'kind', 'number']);
            $table->unique(['raffle_id', 'kind', 'position']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('raffle_prizes');
    }
};
