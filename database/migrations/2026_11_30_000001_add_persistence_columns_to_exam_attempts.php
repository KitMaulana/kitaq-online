<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Persistensi ujian (docs/PERSISTENSI.md):
 * - last_no          : nomor soal terakhir yang dibuka → lanjut di soal yang sama setelah HP restart / ganti perangkat.
 * - pending_answers  : jumlah jawaban yang masih tertahan di HP (dilaporkan heartbeat) → tampil di monitoring pengawas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exam_attempts', function (Blueprint $table) {
            $table->unsignedSmallInteger('last_no')->nullable()->after('last_event_seq');
            $table->unsignedSmallInteger('pending_answers')->default(0)->after('last_no');
        });
    }

    public function down(): void
    {
        Schema::table('exam_attempts', function (Blueprint $table) {
            $table->dropColumn(['last_no', 'pending_answers']);
        });
    }
};
