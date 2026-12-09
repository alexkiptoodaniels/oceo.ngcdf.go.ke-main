<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "NGCDF Board Headquarters" is a venue choice of its own (8 Dec 2026), so a memo can say so without picking
 * a Nairobi constituency. It is stored under Nairobi City county, so DSA and the reports treat it as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_locations', function (Blueprint $table) {
            $table->boolean('is_headquarters')->default(false)->after('country');
        });
    }

    public function down(): void
    {
        // Left as is: dropping the column would lose which venues are the Board's headquarters.
    }
};
