<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * R10: the Travel Agent actor. An agent's profile (users.role = travel_agent) and the
 * stays they list: accommodations.agent_id (empty for the platform's demo stays) and
 * stay_policies.total_rooms, the rooms or beds a stay can sell per night.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('travel_agents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('agency_name');
            $table->string('license_no', 60);
            $table->string('phone', 30)->nullable();
            $table->timestamps();
        });

        Schema::table('accommodations', function (Blueprint $table) {
            $table->foreignId('agent_id')->nullable()->after('destination_id')->constrained('users')->nullOnDelete();
        });

        Schema::table('stay_policies', function (Blueprint $table) {
            $table->unsignedSmallInteger('total_rooms')->default(10)->after('accommodation_id');
        });
    }

    public function down(): void
    {
        Schema::table('stay_policies', function (Blueprint $table) {
            $table->dropColumn('total_rooms');
        });

        Schema::table('accommodations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('agent_id');
        });

        Schema::dropIfExists('travel_agents');
    }
};
