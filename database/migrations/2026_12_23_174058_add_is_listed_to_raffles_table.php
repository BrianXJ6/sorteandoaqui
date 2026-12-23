<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. A raffle is listed in the public showcase unless the organizer asks for it to be reached only by its
     * link, which is the default that the business rules suggest, to help a new organizer be found.
     */
    public function up(): void
    {
        Schema::table('raffles', function (Blueprint $table) {
            $table->boolean('is_listed')->default(true)->after('status');
            $table->index(['status', 'is_listed', 'published_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('raffles', function (Blueprint $table) {
            $table->dropIndex(['status', 'is_listed', 'published_at']);
            $table->dropColumn('is_listed');
        });
    }
};
