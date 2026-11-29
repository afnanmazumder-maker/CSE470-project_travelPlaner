<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * R18: one row per reminder sent to a traveler. dedupe_key makes each reminder
 * happen once per user, however often the reminder scan runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trip_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('budget_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 30);
            $table->string('title');
            $table->text('message');
            $table->string('url')->nullable();
            $table->dateTime('scheduled_at')->nullable();
            $table->string('dedupe_key', 120);
            $table->boolean('in_app')->default(true);
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'dedupe_key']);
            $table->index(['user_id', 'in_app', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trip_notifications');
    }
};
