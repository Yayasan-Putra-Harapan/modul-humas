<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_sessions', function (Blueprint $table) {
            $table->foreignId('masukan_id')
                ->nullable()
                ->after('interaksi_id')
                ->constrained('masukan')
                ->nullOnDelete();
        });

        // Backfill relasi chat_sessions.masukan_id dari interaksi_id atau tiket_wali_murid_id yang sudah ada
        $sessions = DB::table('chat_sessions')->select('id', 'kode_sesi', 'interaksi_id')->get();
        foreach ($sessions as $session) {
            $masukanId = null;

            if ($session->interaksi_id) {
                $masukanId = DB::table('masukan')
                    ->where('interaksi_id', $session->interaksi_id)
                    ->value('id');
            }

            if (!$masukanId && $session->kode_sesi) {
                $masukanId = DB::table('masukan')
                    ->where('tiket_wali_murid_id', $session->kode_sesi)
                    ->value('id');
            }

            if ($masukanId) {
                DB::table('chat_sessions')
                    ->where('id', $session->id)
                    ->update(['masukan_id' => $masukanId]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('chat_sessions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('masukan_id');
        });
    }
};
