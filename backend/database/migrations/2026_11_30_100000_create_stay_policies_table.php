<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * R10: the booking rules of one stay: room capacity, fees and taxes, check-in times,
 * free-cancellation window and when to pay. Kept beside the R9 accommodations table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stay_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('accommodation_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('max_guests_per_room');
            $table->unsignedTinyInteger('free_cancellation_days')->nullable();
            $table->decimal('tax_percent', 4, 1)->default(0);
            $table->decimal('cleaning_fee', 8, 2)->default(0);
            $table->string('check_in_time', 5)->default('14:00');
            $table->string('check_out_time', 5)->default('11:00');
            $table->boolean('pay_at_property')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stay_policies');
    }
};
