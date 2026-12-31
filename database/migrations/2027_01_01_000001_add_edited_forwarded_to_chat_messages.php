<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Team chat: "edited" on a corrected message, and who first wrote a forwarded one. Only adds empty columns. */
class AddEditedForwardedToChatMessages extends Migration
{
    public function up(): void
    {
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->timestamp('edited_at')->nullable();
            $table->unsignedBigInteger('forwarded_from_id')->nullable();      // user who first wrote it
        });
    }

    public function down(): void
    {
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->dropColumn(['edited_at', 'forwarded_from_id']);
        });
    }
}
