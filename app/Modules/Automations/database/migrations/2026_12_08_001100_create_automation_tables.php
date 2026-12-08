<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('automation_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('comments_enabled')->default(false);
            $table->timestamp('comments_enabled_at')->nullable();
            $table->boolean('dm_enabled')->default(false);
            $table->timestamp('dm_enabled_at')->nullable();
            $table->unsignedSmallInteger('reply_min_minutes')->default(4);
            $table->unsignedSmallInteger('reply_max_minutes')->default(30);
            $table->unsignedSmallInteger('dm_min_seconds')->default(45);
            $table->unsignedSmallInteger('dm_max_seconds')->default(240);
            $table->unsignedSmallInteger('hourly_limit')->default(12);
            $table->unsignedSmallInteger('daily_limit')->default(60);
            $table->unsignedTinyInteger('quiet_start')->nullable()->default(23);
            $table->unsignedTinyInteger('quiet_end')->nullable()->default(7);
            $table->unsignedTinyInteger('lookback_days')->default(7);
            $table->boolean('once_per_user')->default(true);
            $table->timestamps();
        });

        Schema::create('comment_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('position')->default(0);
            $table->json('keywords')->nullable();
            $table->json('replies')->nullable();
            $table->text('private_reply')->nullable();
            $table->boolean('hide')->default(false);
            $table->unsignedInteger('uses')->default(0);
            $table->timestamps();
        });

        Schema::create('comment_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('instagram_account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('comment_rule_id')->nullable()->constrained()->nullOnDelete();
            $table->string('comment_id')->unique();
            $table->string('media_id')->index();
            $table->string('media_permalink')->nullable();
            $table->string('username')->nullable();
            $table->text('text')->nullable();
            $table->timestamp('commented_at')->nullable();
            $table->string('status', 20)->index();
            $table->text('reply_text')->nullable();
            $table->text('private_text')->nullable();
            $table->boolean('hide')->default(false);
            $table->timestamp('due_at')->nullable()->index();
            $table->timestamp('done_at')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
        });

        Schema::create('dm_flows', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('active')->default(true);
            $table->json('keywords')->nullable();
            $table->json('steps');
            $table->unsignedInteger('uses')->default(0);
            $table->timestamps();
        });

        Schema::create('dm_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('instagram_account_id')->constrained()->cascadeOnDelete();
            $table->string('igsid');
            $table->string('username')->nullable();
            $table->foreignId('dm_flow_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('step')->nullable();
            $table->timestamp('last_user_message_at')->nullable();
            $table->string('last_handled_message_id')->nullable();
            $table->timestamps();
            $table->unique(['instagram_account_id', 'igsid']);
        });

        Schema::create('dm_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dm_conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('dm_flow_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('step');
            $table->string('trigger_message_id')->unique();
            $table->text('incoming_text')->nullable();
            $table->string('status', 20)->index();
            $table->timestamp('due_at')->nullable()->index();
            $table->timestamp('done_at')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dm_actions');
        Schema::dropIfExists('dm_conversations');
        Schema::dropIfExists('dm_flows');
        Schema::dropIfExists('comment_actions');
        Schema::dropIfExists('comment_rules');
        Schema::dropIfExists('automation_settings');
    }
};
