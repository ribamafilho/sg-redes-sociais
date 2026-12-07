<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Perfil do nicho: o que a IA precisa saber para adaptar as ideias à marca.
        Schema::create('content_profiles', function (Blueprint $table) {
            $table->id();
            $table->text('business');
            $table->text('audience')->nullable();
            $table->string('region')->nullable();
            $table->text('tone')->nullable();
            $table->text('offer')->nullable();
            $table->text('avoid')->nullable();
            $table->unsignedTinyInteger('ideas_per_batch')->default(5);
            $table->boolean('weekly_auto')->default(true);
            $table->timestamps();
        });

        Schema::create('idea_batches', function (Blueprint $table) {
            $table->id();
            $table->string('status', 20)->default('pending');
            $table->string('focus')->nullable();
            $table->unsignedTinyInteger('count')->default(5);
            $table->boolean('automatic')->default(false);
            $table->text('error')->nullable();
            $table->string('model')->nullable();
            $table->unsignedInteger('input_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('ideas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('idea_batch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('format', 20);
            $table->text('hook');
            $table->json('script');
            $table->text('caption')->nullable();
            $table->text('hashtags')->nullable();
            $table->text('cta')->nullable();
            $table->text('why')->nullable();
            $table->json('inspirations')->nullable();
            $table->string('status', 20)->default('new');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ideas');
        Schema::dropIfExists('idea_batches');
        Schema::dropIfExists('content_profiles');
    }
};
