<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. When the people of the company were told about a report of one of its raffles, so a raffle that is reported many times
     * does not fill their inbox: they are told at most once a day for each raffle.
     */
    public function up(): void
    {
        Schema::table('raffle_reports', function (Blueprint $table) {
            $table->timestamp('organizer_notified_at')->nullable()->after('review_note');
            $table->index(['raffle_id', 'organizer_notified_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('raffle_reports', function (Blueprint $table) {
            $table->dropIndex(['raffle_id', 'organizer_notified_at']);
            $table->dropColumn('organizer_notified_at');
        });
    }
};
