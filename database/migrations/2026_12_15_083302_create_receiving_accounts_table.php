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
        Schema::create('receiving_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->string('name', 60);
            $table->string('pix_key_type');
            $table->string('pix_key', 77);
            $table->string('holder_name', 25);
            $table->string('city', 15);
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->unique(['company_id', 'pix_key']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('receiving_accounts');
    }
};
