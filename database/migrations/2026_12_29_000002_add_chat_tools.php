<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Team chat: reactions, pinned messages, voice messages as text, tasks. Adds only; nothing existing changes. */
class AddChatTools extends Migration
{
    public function up(): void
    {
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->text('transcript')->nullable();                   // what a voice message says; '' = nothing understood
            $table->timestamp('pinned_at')->nullable();
            $table->unsignedBigInteger('pinned_by')->nullable();
        });

        Schema::create('chat_reactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('message_id');
            $table->unsignedBigInteger('user_id');
            $table->string('emoji', 16);
            $table->timestamps();
            $table->unique(['message_id', 'user_id']);                // one each, like most chat apps
        });

        Schema::create('chat_tasks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('conversation_id');
            $table->unsignedBigInteger('message_id')->unique();
            $table->string('title', 300);
            $table->unsignedBigInteger('assigned_to')->index();
            $table->unsignedBigInteger('created_by')->index();
            $table->timestamp('due_at')->nullable()->index();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->unsignedBigInteger('done_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_tasks');
        Schema::dropIfExists('chat_reactions');
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->dropColumn(['transcript', 'pinned_at', 'pinned_by']);
        });
    }
}
