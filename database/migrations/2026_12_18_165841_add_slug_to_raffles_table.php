<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations. The slug is added empty, filled for the raffles that already exist and only
     * then made required and unique, so the migration also works on a database that has raffles.
     */
    public function up(): void
    {
        Schema::table('raffles', function (Blueprint $table) {
            $table->string('slug', 120)->nullable()->after('company_id');
        });

        DB::table('raffles')->whereNull('slug')->orderBy('id')->each(function (object $raffle): void {
            DB::table('raffles')->where('id', $raffle->id)->update([
                'slug' => (Str::slug($raffle->prize_name) ?: 'sorteio').'-'.Str::lower(Str::random(6)).$raffle->id,
            ]);
        });

        Schema::table('raffles', function (Blueprint $table) {
            $table->string('slug', 120)->nullable(false)->unique()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('raffles', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->dropColumn('slug');
        });
    }
};
