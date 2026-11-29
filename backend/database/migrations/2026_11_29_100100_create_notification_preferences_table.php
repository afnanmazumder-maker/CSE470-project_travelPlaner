<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * R18: each traveler's notification settings. "types" holds per-type switches,
 * e.g. {"payment_due": {"in_app": true, "email": false}}; a missing entry means on.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('email_enabled')->default(true);
            $table->boolean('in_app_enabled')->default(true);
            $table->boolean('daily_digest')->default(true);
            $table->string('digest_time', 5)->default('07:00');
            $table->unsignedTinyInteger('checkin_lead_hours')->default(48);
            $table->unsignedTinyInteger('deadline_lead_days')->default(3);
            $table->jsonb('types')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_preferences');
    }
};
