<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Team chat inside the panel: one office group, one-to-one chats between panel users,
 * and one thread per ticket (office <-> the technician on it). See App\Services\TeamChat.
 */
class CreateChatTables extends Migration
{
    public function up(): void
    {
        Schema::create('chat_conversations', function (Blueprint $table) {
            $table->id();
            $table->string('type', 10);                               // team | direct | ticket
            $table->string('key', 40)->unique();                      // "team", "d:3:7" (lower id first), "t:123"
            $table->unsignedBigInteger('user_one_id')->nullable()->index();   // direct chats
            $table->unsignedBigInteger('user_two_id')->nullable()->index();
            $table->unsignedBigInteger('ticket_id')->nullable()->index();     // ticket chats
            $table->timestamp('last_message_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('chat_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('conversation_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->text('body')->nullable();
            $table->string('file_path')->nullable();                  // on the local (private) disk
            $table->string('file_name', 150)->nullable();
            $table->unsignedInteger('file_size')->nullable();
            $table->timestamp('deleted_at')->nullable();              // the row stays, the text and picture go
            $table->timestamps();
            $table->index(['conversation_id', 'id']);
        });

        // how far each person has read; also "follows" a ticket chat they once opened
        Schema::create('chat_reads', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('conversation_id');
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedBigInteger('last_read_id')->default(0);
            $table->timestamps();
            $table->unique(['conversation_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_reads');
        Schema::dropIfExists('chat_messages');
        Schema::dropIfExists('chat_conversations');
    }
}
