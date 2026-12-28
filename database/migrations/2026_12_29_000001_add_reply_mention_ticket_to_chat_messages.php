<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Team chat: answering a message, @mentions, and the ticket made from a message. Only adds empty columns. */
class AddReplyMentionTicketToChatMessages extends Migration
{
    public function up(): void
    {
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->unsignedBigInteger('reply_to_id')->nullable()->after('body');
            $table->string('mentions')->nullable()->after('reply_to_id');      // user ids as ",3,7,"
            $table->unsignedBigInteger('ticket_id')->nullable()->after('mentions');
        });
    }

    public function down(): void
    {
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->dropColumn(['reply_to_id', 'mentions', 'ticket_id']);
        });
    }
}
