<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('destinations', function (Blueprint $table) {
            $table->string('country_code', 2)->nullable()->after('country');
        });

        // Fill in the destinations that are already seeded, so no re-seed is needed.
        foreach (['France' => 'FR', 'Italy' => 'IT', 'Japan' => 'JP', 'Turkey' => 'TR', 'Thailand' => 'TH', 'Indonesia' => 'ID'] as $country => $code) {
            DB::table('destinations')->where('country', $country)->update(['country_code' => $code]);
        }
    }

    public function down(): void
    {
        Schema::table('destinations', function (Blueprint $table) {
            $table->dropColumn('country_code');
        });
    }
};
