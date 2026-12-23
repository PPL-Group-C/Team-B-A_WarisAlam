<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** PBI-43 (donations) and PBI-44 (how the money was used). Amounts are whole rupiah. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('donations', function (Blueprint $t) {
            $t->id();
            // A site with donations cannot be deleted, and the total stays when a donor's account is deleted.
            $t->foreignId('heritage_site_id')->constrained()->restrictOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('order_id', 50)->unique();
            $t->unsignedBigInteger('amount');
            $t->string('status', 10)->default('pending'); // pending | paid | failed
            $t->text('qr_url');
            $t->timestamp('paid_at')->nullable();
            $t->timestamps();

            $t->index(['heritage_site_id', 'status']);
        });

        Schema::create('transparency_reports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('heritage_site_id')->constrained()->restrictOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedBigInteger('amount_used');
            $t->text('description');
            $t->string('evidence_path');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transparency_reports');
        Schema::dropIfExists('donations');
    }
};
