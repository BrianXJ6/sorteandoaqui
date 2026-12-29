<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. The photos of the prize of a raffle: where the file is kept, in the order they were sent, the first one being the cover.
     */
    public function up(): void
    {
        Schema::create('raffle_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('raffle_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->timestamps();

            $table->index('raffle_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('raffle_photos');
    }
};
