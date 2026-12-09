<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * NGCDF Board Directors known to the system (8 Dec 2026). They are not staff, so they were added as external
 * participants by typed name, which let one Director sit on two activities on the same days. A registered
 * Director is picked from this list, so the same availability rules as for staff apply.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('board_directors', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('activity_participants', function (Blueprint $table) {
            $table->foreignId('board_director_id')->nullable()->after('staff_id')->constrained('board_directors')->nullOnDelete();
            $table->index(['board_director_id', 'activity_id']);
        });
    }

    public function down(): void
    {
        // Left as is: dropping would lose which Director each participant is.
    }
};
