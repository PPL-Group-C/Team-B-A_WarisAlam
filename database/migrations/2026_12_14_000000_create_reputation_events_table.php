<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per report per source, so a changed decision replaces the old points
        // instead of stacking on top of them.
        Schema::create('reputation_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('damage_report_id')->constrained()->cascadeOnDelete();
            $t->string('source', 20);     // moderation | community
            $t->string('outcome', 30);    // approved | rejected | duplicate | verified | disputed
            $t->integer('points');
            $t->string('reason');
            $t->timestamps();

            $t->unique(['damage_report_id', 'source']);
        });

        Schema::table('users', function (Blueprint $t) {
            $t->integer('reputation_points')->default(0);   // running total, kept in sync by ReputationService
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn('reputation_points');
        });

        Schema::dropIfExists('reputation_events');
    }
};
