<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Listas prontas de perfis para mencionar (ex.: "Parceiros", "Equipe").
        Schema::create('mention_lists', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->json('usernames');
            $table->timestamps();
        });

        Schema::create('publications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('instagram_account_id')->constrained()->cascadeOnDelete();
            $table->string('type', 16);                 // post | carousel | reel | story
            $table->text('caption')->nullable();
            $table->json('mentions')->nullable();       // usernames marcados (user_tags)
            $table->boolean('share_to_feed')->default(true); // reels: também aparece no feed
            $table->timestamp('scheduled_at')->index();
            $table->string('status', 16)->default('scheduled')->index();
            $table->string('container_id')->nullable();
            $table->string('ig_media_id')->nullable();
            $table->text('permalink')->nullable();
            $table->text('error')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('processing_started_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('publication_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('publication_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('position')->default(0);
            $table->string('kind', 8);                  // image | video
            $table->string('path');                     // relativo à pasta pública de mídias
            $table->string('container_id')->nullable(); // usado nos itens de carrossel
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('publication_items');
        Schema::dropIfExists('publications');
        Schema::dropIfExists('mention_lists');
    }
};
