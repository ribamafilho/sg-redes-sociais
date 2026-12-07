<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('publications', function (Blueprint $table) {
            $table->string('cover_path')->nullable()->after('share_to_feed');
            $table->json('collaborators')->nullable()->after('cover_path');
            $table->string('location_id', 40)->nullable()->after('collaborators');
            $table->string('location_name')->nullable()->after('location_id');
        });
    }

    public function down(): void
    {
        Schema::table('publications', function (Blueprint $table) {
            $table->dropColumn(['cover_path', 'collaborators', 'location_id', 'location_name']);
        });
    }
};
