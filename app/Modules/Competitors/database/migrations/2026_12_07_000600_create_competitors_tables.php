<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('competitors', function (Blueprint $table) {
            $table->id();
            $table->string('username')->unique();
            // Preenchido quando o perfil é a própria conta conectada (entra no comparativo).
            $table->foreignId('instagram_account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ig_id')->nullable();
            $table->string('name')->nullable();
            $table->text('biography')->nullable();
            $table->text('profile_picture_url')->nullable();
            $table->string('website')->nullable();
            $table->unsignedBigInteger('followers_count')->nullable();
            $table->unsignedBigInteger('follows_count')->nullable();
            $table->unsignedBigInteger('media_count')->nullable();
            $table->string('status', 20)->default('pending');
            $table->text('last_error')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('competitor_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('competitor_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->unsignedBigInteger('followers_count')->nullable();
            $table->unsignedBigInteger('follows_count')->nullable();
            $table->unsignedBigInteger('media_count')->nullable();
            $table->timestamps();
            $table->unique(['competitor_id', 'date']);
        });

        Schema::create('competitor_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('competitor_id')->constrained()->cascadeOnDelete();
            $table->string('ig_media_id')->unique();
            $table->string('media_type', 30)->nullable();
            $table->string('media_product_type', 30)->nullable();
            $table->text('caption')->nullable();
            $table->text('permalink')->nullable();
            $table->text('media_url')->nullable();
            $table->text('thumbnail_url')->nullable();
            $table->timestamp('posted_at')->nullable()->index();
            $table->unsignedBigInteger('like_count')->nullable();
            $table->unsignedBigInteger('comments_count')->nullable();
            $table->unsignedBigInteger('view_count')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('competitor_media');
        Schema::dropIfExists('competitor_snapshots');
        Schema::dropIfExists('competitors');
    }
};
