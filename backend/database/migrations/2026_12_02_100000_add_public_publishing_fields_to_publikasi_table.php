<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('publikasi', function (Blueprint $table) {
            $table->string('slug')->nullable()->unique()->after('judul_publikasi');
            $table->boolean('auto_publish')->default(false)->after('status_publikasi');
            $table->dateTime('published_at')->nullable()->after('tautan_dokumentasi');
        });
    }

    public function down(): void
    {
        Schema::table('publikasi', function (Blueprint $table) {
            $table->dropColumn(['slug', 'auto_publish', 'published_at']);
        });
    }
};
