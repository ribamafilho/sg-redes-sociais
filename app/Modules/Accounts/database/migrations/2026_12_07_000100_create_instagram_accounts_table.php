<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('instagram_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('ig_user_id')->unique();
            $table->string('username');
            $table->string('name')->nullable();
            $table->text('profile_picture_url')->nullable();
            $table->unsignedBigInteger('followers_count')->nullable();
            $table->unsignedInteger('media_count')->nullable();
            $table->string('page_id');
            $table->string('page_name')->nullable();
            $table->text('access_token'); // criptografado pelo model
            $table->timestamp('token_expires_at')->nullable();
            $table->string('status')->default('active'); // active | needs_reconnect
            $table->text('last_error')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->foreignId('connected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('instagram_accounts');
    }
};
