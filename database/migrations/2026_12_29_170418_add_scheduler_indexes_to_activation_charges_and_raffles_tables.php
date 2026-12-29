<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. Two indexes for what the scheduler asks all the time: the reconciliation of the activation fees, which runs every minute and looks
     * for the charges that are still open and recent, and the six-month cap of a raffle, which looks every day for the raffles on sale that were published long ago.
     * Without them both read the whole table, which only grows.
     */
    public function up(): void
    {
        Schema::table('activation_charges', function (Blueprint $table) {
            $table->index(['status', 'created_at']);
        });

        Schema::table('raffles', function (Blueprint $table) {
            $table->index(['status', 'published_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('activation_charges', function (Blueprint $table) {
            $table->dropIndex(['status', 'created_at']);
        });

        Schema::table('raffles', function (Blueprint $table) {
            $table->dropIndex(['status', 'published_at']);
        });
    }
};
