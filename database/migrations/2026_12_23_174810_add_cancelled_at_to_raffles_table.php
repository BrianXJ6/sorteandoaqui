<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. When the organizer cancelled the raffle, which stops its sales for good.
     */
    public function up(): void
    {
        Schema::table('raffles', function (Blueprint $table) {
            $table->timestamp('cancelled_at')->nullable()->after('draw_note');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('raffles', function (Blueprint $table) {
            $table->dropColumn('cancelled_at');
        });
    }
};
