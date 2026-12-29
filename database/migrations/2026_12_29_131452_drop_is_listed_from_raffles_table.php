<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. The public showcase was removed, since the platform does not advertise raffles, so the choice of appearing in it
     * has no meaning left and goes away with its index.
     */
    public function up(): void
    {
        Schema::table('raffles', function (Blueprint $table) {
            $table->dropIndex(['status', 'is_listed', 'published_at']);
            $table->dropColumn('is_listed');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('raffles', function (Blueprint $table) {
            $table->boolean('is_listed')->default(true)->after('status');
            $table->index(['status', 'is_listed', 'published_at']);
        });
    }
};
