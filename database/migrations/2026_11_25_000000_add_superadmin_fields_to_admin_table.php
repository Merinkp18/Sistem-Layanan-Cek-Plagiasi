<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('admin')) {
            throw new RuntimeException('Tabel admin tidak tersedia. Migration Superadmin dihentikan tanpa membuat tabel baru.');
        }

        $this->assertAdminSchema([
            'id_admin',
            'nama',
            'username',
            'password',
        ], [
            ['columns' => ['id_admin'], 'unique' => true, 'primary' => true],
            ['columns' => ['username'], 'unique' => true, 'primary' => false],
        ], 'baseline');
        if (Schema::hasIndex('admin', 'admin_email_unique')) {
            throw new RuntimeException('Nama indeks admin_email_unique sudah dipakai. Migration dihentikan tanpa perubahan.');
        }

        Schema::table('admin', function (Blueprint $table): void {
            $table->string('role', 20)->default('admin');
            $table->boolean('is_active')->default(true);
            $table->string('email', 100)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->unique('email', 'admin_email_unique');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('admin')) {
            throw new RuntimeException('Tabel admin tidak tersedia. Rollback migration Superadmin dihentikan.');
        }

        $this->assertAdminSchema([
            'id_admin',
            'nama',
            'username',
            'password',
            'role',
            'is_active',
            'email',
            'created_at',
            'updated_at',
        ], [
            ['columns' => ['id_admin'], 'unique' => true, 'primary' => true],
            ['columns' => ['username'], 'unique' => true, 'primary' => false],
            ['columns' => ['email'], 'unique' => true, 'primary' => false],
        ], 'hasil migration');
        if (! Schema::hasIndex('admin', 'admin_email_unique', 'unique')) {
            throw new RuntimeException('Indeks admin_email_unique tidak sesuai. Rollback dihentikan tanpa perubahan.');
        }

        Schema::table('admin', function (Blueprint $table): void {
            $table->dropUnique('admin_email_unique');
            $table->dropColumn(['role', 'is_active', 'email', 'created_at', 'updated_at']);
        });
    }

    private function assertAdminSchema(array $expectedColumns, array $expectedIndexes, string $stage): void
    {
        $actualColumns = Schema::getColumnListing('admin');
        sort($actualColumns);
        sort($expectedColumns);

        if ($actualColumns !== $expectedColumns) {
            throw new RuntimeException(
                'Struktur kolom tabel admin tidak sesuai '.$stage.' yang diharapkan. Tidak ada perubahan dilakukan.'
            );
        }

        $actualIndexes = array_map(
            fn (array $index): array => [
                'columns' => $index['columns'],
                'unique' => $index['unique'],
                'primary' => $index['primary'],
            ],
            Schema::getIndexes('admin')
        );
        $sortIndexes = static function (array $indexes): array {
            foreach ($indexes as &$index) {
                sort($index['columns']);
            }
            unset($index);

            usort($indexes, static fn (array $left, array $right): int => json_encode($left) <=> json_encode($right));

            return $indexes;
        };

        if ($sortIndexes($actualIndexes) !== $sortIndexes($expectedIndexes)) {
            throw new RuntimeException(
                'Struktur indeks tabel admin tidak sesuai '.$stage.' yang diharapkan. Tidak ada perubahan dilakukan.'
            );
        }
    }
};
