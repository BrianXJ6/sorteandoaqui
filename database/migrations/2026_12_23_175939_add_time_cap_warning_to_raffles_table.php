<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. When the organizer was warned that the raffle was about to reach the time limit, so the warning goes out only once.
     */
    public function up(): void
    {
        Schema::table('raffles', function (Blueprint $table) {
            $table->timestamp('time_cap_warned_at')->nullable()->after('cancelled_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('raffles', function (Blueprint $table) {
            $table->dropColumn('time_cap_warned_at');
        });
    }
};
