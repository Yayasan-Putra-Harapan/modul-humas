<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_sessions', function (Blueprint $table) {
            $table->string('external_wali_ref', 64)->nullable()->index()->after('master_stakeholder_id');
            $table->string('external_anak_ref', 64)->nullable()->after('external_wali_ref');
            $table->string('kategori', 50)->nullable()->after('topik');
        });

        Schema::table('chat_messages', function (Blueprint $table) {
            $table->string('client_msg_id', 64)->nullable()->unique()->after('chat_session_id');
            $table->string('external_msg_id', 64)->nullable()->unique()->after('client_msg_id');
            $table->json('lampiran')->nullable()->after('pesan');
        });
    }

    public function down(): void
    {
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->dropUnique(['client_msg_id']);
            $table->dropUnique(['external_msg_id']);
            $table->dropColumn(['client_msg_id', 'external_msg_id', 'lampiran']);
        });

        Schema::table('chat_sessions', function (Blueprint $table) {
            $table->dropIndex(['external_wali_ref']);
            $table->dropColumn(['external_wali_ref', 'external_anak_ref', 'kategori']);
        });
    }
};
