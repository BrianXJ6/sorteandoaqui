<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. The purchase that won an extra prize, written when the raffle closes, so the result never changes
     * afterwards. It stays empty for a prize nobody won, such as a bonus number that was not sold.
     */
    public function up(): void
    {
        Schema::table('raffle_prizes', function (Blueprint $table) {
            $table->foreignId('winner_purchase_id')->nullable()->after('position')->constrained('purchases')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('raffle_prizes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('winner_purchase_id');
        });
    }
};
