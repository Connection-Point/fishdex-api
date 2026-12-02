<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Journal details: structured gear, time of day and a user-written place name. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fish_encounters', function (Blueprint $table) {
            $table->string('gear_rod', 120)->nullable()->after('tackle_notes');
            $table->string('gear_reel', 120)->nullable()->after('gear_rod');
            $table->string('gear_lure', 120)->nullable()->after('gear_reel');
            $table->enum('time_of_day', ['dawn', 'morning', 'afternoon', 'evening', 'night'])->nullable()->after('caught_at');
            $table->string('location_name', 120)->nullable()->after('location_precise');
        });
    }

    public function down(): void
    {
        Schema::table('fish_encounters', function (Blueprint $table) {
            $table->dropColumn(['gear_rod', 'gear_reel', 'gear_lure', 'time_of_day', 'location_name']);
        });
    }
};
