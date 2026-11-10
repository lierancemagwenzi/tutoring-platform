<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_visits', function (Blueprint $table) {
            $table->id();
            // Random ID the browser keeps in localStorage — anonymous, used
            // only to count unique visitors.
            $table->uuid('visitor_id');
            // The ?ref= the visitor arrived with (e.g. "instagram"); null = direct.
            $table->string('ref', 50)->nullable();
            $table->string('path', 255);
            // Calendar day in South African time, so daily totals line up
            // with the ad platforms' reporting days.
            $table->date('visited_on');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['visited_on', 'ref']);
            $table->index(['visited_on', 'visitor_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_visits');
    }
};
