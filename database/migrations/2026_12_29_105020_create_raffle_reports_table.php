<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. The reports that a visitor makes about a raffle, which the Support analyzes: either it files the report away
     * or it escalates it to the Admin, who decides about the account. The analysis keeps who did it, when and why.
     */
    public function up(): void
    {
        Schema::create('raffle_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('raffle_id')->constrained()->cascadeOnDelete();
            $table->string('reason');
            $table->text('message');
            $table->string('reporter_email')->nullable();
            $table->string('status')->default('open');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();

            $table->index(['status', 'id']);
            $table->index(['raffle_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('raffle_reports');
    }
};
