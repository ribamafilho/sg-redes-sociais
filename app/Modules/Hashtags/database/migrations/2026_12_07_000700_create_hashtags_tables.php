<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hashtags', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('ig_hashtag_id')->nullable();
            $table->string('status', 20)->default('pending');
            $table->text('last_error')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('hashtag_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hashtag_id')->constrained()->cascadeOnDelete();
            $table->string('ig_media_id');
            $table->string('source', 10); // top ou recent
            $table->string('media_type', 30)->nullable();
            $table->text('caption')->nullable();
            $table->text('permalink')->nullable();
            $table->text('media_url')->nullable();
            $table->timestamp('posted_at')->nullable()->index();
            $table->unsignedBigInteger('like_count')->nullable();
            $table->unsignedBigInteger('comments_count')->nullable();
            $table->timestamps();
            $table->unique(['hashtag_id', 'ig_media_id']);
        });

        // Cada consulta a uma hashtag conta no limite da Meta (30 diferentes a cada 7 dias).
        Schema::create('hashtag_queries', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->index();
            $table->timestamp('queried_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hashtag_queries');
        Schema::dropIfExists('hashtag_media');
        Schema::dropIfExists('hashtags');
    }
};
