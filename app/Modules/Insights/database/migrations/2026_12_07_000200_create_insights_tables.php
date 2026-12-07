<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Métricas diárias da conta (uma linha por conta, dia e métrica).
        Schema::create('ig_account_metrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('instagram_account_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('metric', 64);
            $table->bigInteger('value');
            $table->timestamps();
            $table->unique(['instagram_account_id', 'date', 'metric']);
        });

        // Posts, reels, carrosséis e stories da conta.
        Schema::create('ig_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('instagram_account_id')->constrained()->cascadeOnDelete();
            $table->string('ig_media_id')->unique();
            $table->string('media_type', 32)->nullable();          // IMAGE, VIDEO, CAROUSEL_ALBUM
            $table->string('media_product_type', 32)->nullable();  // FEED, REELS, STORY
            $table->text('caption')->nullable();
            $table->text('permalink')->nullable();
            $table->text('thumbnail_url')->nullable();
            $table->text('media_url')->nullable();
            $table->timestamp('posted_at')->nullable()->index();
            $table->unsignedBigInteger('like_count')->nullable();
            $table->unsignedBigInteger('comments_count')->nullable();
            $table->timestamp('insights_synced_at')->nullable();
            $table->timestamps();
        });

        // Último valor conhecido de cada métrica de cada mídia.
        Schema::create('ig_media_metrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ig_media_id')->constrained('ig_media')->cascadeOnDelete();
            $table->string('metric', 64);
            $table->double('value');
            $table->timestamps();
            $table->unique(['ig_media_id', 'metric']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ig_media_metrics');
        Schema::dropIfExists('ig_media');
        Schema::dropIfExists('ig_account_metrics');
    }
};
