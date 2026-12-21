<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. The moment the buyer said that the payment was made starts the wait for the organizer,
     * and the last reminder tells when the organizer was reminded. The purchases that are already under review
     * get the moment of their last change as the moment they were reported.
     */
    public function up(): void
    {
        Schema::table('purchases', function (Blueprint $table) {
            $table->timestamp('reported_at')->nullable()->after('expires_at');
            $table->timestamp('last_reminder_at')->nullable()->after('reported_at');

            $table->index(['status', 'reported_at']);
        });

        DB::table('purchases')->where('status', 'under_review')->update(['reported_at' => DB::raw('updated_at')]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('purchases', function (Blueprint $table) {
            $table->dropIndex(['status', 'reported_at']);
            $table->dropColumn(['reported_at', 'last_reminder_at']);
        });
    }
};
