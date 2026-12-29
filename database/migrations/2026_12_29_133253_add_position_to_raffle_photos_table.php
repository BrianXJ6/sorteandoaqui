<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. The place of each photo in its raffle, so the organizer can reorder them and choose the cover, which is the first.
     * The photos that already exist get their places in the order they were sent.
     */
    public function up(): void
    {
        Schema::table('raffle_photos', function (Blueprint $table) {
            $table->unsignedSmallInteger('position')->default(0)->after('path');
        });

        DB::table('raffle_photos')->orderBy('raffle_id')->orderBy('id')->get()
            ->groupBy('raffle_id')
            ->each(fn ($photos) => $photos->values()->each(fn ($photo, int $index) => DB::table('raffle_photos')->where('id', $photo->id)->update(['position' => $index + 1])));
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('raffle_photos', function (Blueprint $table) {
            $table->dropColumn('position');
        });
    }
};
