<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('form_pengajuan')) {
            throw new RuntimeException('Tabel form_pengajuan harus tersedia sebelum status notifikasi hasil ditambahkan.');
        }

        if (Schema::hasColumn('form_pengajuan', 'result_notification_read_at')) {
            return;
        }

        Schema::table('form_pengajuan', function (Blueprint $table): void {
            $table->timestamp('result_notification_read_at')->nullable();
        });

        DB::table('form_pengajuan')
            ->where('status', 'selesai')
            ->whereNotNull('file_hasil_cek')
            ->where('file_hasil_cek', '<>', '')
            ->update(['result_notification_read_at' => now()]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('form_pengajuan')) {
            throw new RuntimeException('Tabel form_pengajuan tidak tersedia untuk membatalkan status notifikasi hasil.');
        }

        if (! Schema::hasColumn('form_pengajuan', 'result_notification_read_at')) {
            return;
        }

        Schema::table('form_pengajuan', function (Blueprint $table): void {
            $table->dropColumn('result_notification_read_at');
        });
    }
};
