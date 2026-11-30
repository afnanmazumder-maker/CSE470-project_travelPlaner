<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * R10: what a stay booking reserved and the rules it was booked under (a snapshot, so a
 * later change to the stay's policy does not change an existing booking). Used for room
 * availability and for cancelling or changing the booking.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stay_booking_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('accommodation_id')->constrained()->cascadeOnDelete();
            $table->date('check_in');
            $table->date('check_out');
            $table->unsignedTinyInteger('guests');
            $table->unsignedTinyInteger('rooms');
            $table->decimal('price_per_night', 10, 2);
            $table->decimal('room_cost', 12, 2);
            $table->decimal('cleaning_fee', 10, 2)->default(0);
            $table->decimal('tax_percent', 4, 1)->default(0);
            $table->decimal('taxes', 10, 2)->default(0);
            $table->decimal('total', 12, 2);
            $table->unsignedTinyInteger('free_cancellation_days')->nullable();
            $table->boolean('pay_at_property')->default(false);
            $table->decimal('cancellation_fee', 12, 2)->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['accommodation_id', 'check_in', 'check_out']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stay_booking_details');
    }
};
