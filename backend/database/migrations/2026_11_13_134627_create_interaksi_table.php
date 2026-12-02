
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('interaksi', function (Blueprint $table) {
            $table->id();

            // Referensi ke Master Data
            $table->unsignedBigInteger('master_stakeholder_id')->nullable();
            $table->unsignedBigInteger('master_user_id');

            // Informasi interaksi
            $table->dateTime('tanggal_interaksi');
            $table->string('jenis_interaksi', 100);
            $table->string('topik_interaksi');
            $table->text('deskripsi')->nullable();
            $table->string('sumber_interaksi', 100);

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('interaksi');
    }
};
