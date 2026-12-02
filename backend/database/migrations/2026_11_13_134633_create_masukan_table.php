
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('masukan', function (Blueprint $table) {
            $table->id();

            // Relasi ke tabel Interaksi
            $table->foreignId('interaksi_id')
                ->unique()
                ->constrained('interaksi')
                ->cascadeOnDelete();

            // Informasi masukan
            $table->string('jenis_masukan', 50);
            $table->string('judul_masukan');
            $table->text('isi_masukan');
            $table->string('sumber_masukan', 100);
            $table->string('prioritas', 20)->default('normal');
            $table->string('status_masukan', 30)->default('baru');

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('masukan');
    }
};
