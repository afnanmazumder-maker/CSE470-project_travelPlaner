<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * R10: stays a traveler is considering, with the dates and party to price them for.
 * An item can belong to a trip (an R7 budget), where group-trip members (R16) see it too.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stay_shortlist_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('accommodation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('budget_id')->nullable()->constrained()->cascadeOnDelete();
            $table->date('check_in');
            $table->date('check_out');
            $table->unsignedTinyInteger('guests')->default(2);
            $table->unsignedTinyInteger('rooms')->default(1);
            $table->string('note', 500)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'budget_id']);
            $table->index('budget_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stay_shortlist_items');
    }
};
