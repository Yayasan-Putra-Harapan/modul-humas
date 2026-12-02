<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_sessions', function (Blueprint $table) {
            $table->id();
            $table->string('kode_sesi', 50)->unique();
            $table->unsignedBigInteger('unit_id')->nullable()->index();
            $table->unsignedBigInteger('master_stakeholder_id')->nullable();
            $table->string('nama_pengirim');
            $table->string('tipe_pengirim', 50)->default('wali_murid'); // wali_murid, calon_siswa, masyarakat
            $table->string('kontak_pengirim', 100)->nullable();
            $table->string('topik');
            $table->foreignId('assigned_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->string('status', 30)->default('terbuka'); // terbuka, berlangsung, selesai
            $table->dateTime('last_message_at')->nullable();
            $table->timestamps();
        });

        Schema::create('chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chat_session_id')
                ->constrained('chat_sessions')
                ->cascadeOnDelete();
            $table->string('sender_type', 20); // stakeholder, humas, sistem
            $table->unsignedBigInteger('sender_user_id')->nullable();
            $table->string('sender_name');
            $table->text('pesan');
            $table->boolean('is_read')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_messages');
        Schema::dropIfExists('chat_sessions');
    }
};
