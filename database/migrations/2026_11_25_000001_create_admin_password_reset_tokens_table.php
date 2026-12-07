<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('admin_password_reset_tokens')) {
            throw new RuntimeException('Tabel admin_password_reset_tokens sudah tersedia; migration dihentikan tanpa mengubahnya.');
        }

        Schema::create('admin_password_reset_tokens', function (Blueprint $table): void {
            $table->string('email', 100)->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
            $table->engine = 'InnoDB';
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('admin_password_reset_tokens')) {
            throw new RuntimeException('Tabel admin_password_reset_tokens tidak tersedia. Rollback dihentikan.');
        }

        $columns = Schema::getColumnListing('admin_password_reset_tokens');
        sort($columns);
        $expectedColumns = ['created_at', 'email', 'token'];

        if ($columns !== $expectedColumns) {
            throw new RuntimeException('Struktur admin_password_reset_tokens berubah. Rollback dihentikan tanpa menghapus tabel.');
        }

        $indexes = Schema::getIndexes('admin_password_reset_tokens');
        if (count($indexes) !== 1
            || $indexes[0]['columns'] !== ['email']
            || ! $indexes[0]['unique']
            || ! $indexes[0]['primary']) {
            throw new RuntimeException('Indeks admin_password_reset_tokens berubah. Rollback dihentikan tanpa menghapus tabel.');
        }

        Schema::drop('admin_password_reset_tokens');
    }
};
