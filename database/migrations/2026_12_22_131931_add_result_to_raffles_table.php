<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. The result of the draw is kept as structured data: the number that was drawn, the
     * purchase that holds it, when the organizer declared it and how the draw was done.
     */
    public function up(): void
    {
        Schema::table('raffles', function (Blueprint $table) {
            $table->unsignedInteger('winning_number')->nullable()->after('published_at');
            $table->foreignId('winner_purchase_id')->nullable()->after('winning_number')->constrained('purchases')->nullOnDelete();
            $table->timestamp('drawn_at')->nullable()->after('winner_purchase_id');
            $table->string('draw_note', 500)->nullable()->after('drawn_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('raffles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('winner_purchase_id');
            $table->dropColumn(['winning_number', 'drawn_at', 'draw_note']);
        });
    }
};
