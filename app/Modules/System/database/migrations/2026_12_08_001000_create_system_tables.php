<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Histórico do que o sistema fez sozinho (publicou, respondeu, enviou DM...).
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->string('module', 30)->index();
            $table->string('action', 40);
            $table->text('description');
            $table->json('context')->nullable();
            $table->timestamp('created_at')->index();
        });

        // Alertas abertos (um por problema, agrupando repetições).
        Schema::create('system_alerts', function (Blueprint $table) {
            $table->id();
            $table->string('key', 120)->unique();
            $table->string('level', 10);
            $table->string('title');
            $table->text('message');
            $table->unsignedInteger('occurrences')->default(1);
            $table->timestamp('last_seen_at');
            $table->timestamp('emailed_at')->nullable();
            $table->timestamp('resolved_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_alerts');
        Schema::dropIfExists('activity_logs');
    }
};
