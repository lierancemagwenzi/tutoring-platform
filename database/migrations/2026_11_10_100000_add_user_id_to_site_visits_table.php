<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_visits', function (Blueprint $table) {
            // Set when the visit was signed in — either the page loaded with
            // a session, or the visitor logged in / registered during it.
            $table->foreignId('user_id')->nullable()->after('visitor_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('site_visits', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
        });
    }
};
