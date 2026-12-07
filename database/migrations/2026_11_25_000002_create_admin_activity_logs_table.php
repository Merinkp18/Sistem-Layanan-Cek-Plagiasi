<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('admin_activity_logs')) {
            throw new RuntimeException('Tabel admin_activity_logs sudah tersedia; migration dihentikan tanpa mengubahnya.');
        }

        Schema::create('admin_activity_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('admin_id')->nullable()->index();
            $table->string('admin_name', 150);
            $table->string('actor_role', 20);
            $table->string('action', 80)->index();
            $table->unsignedInteger('submission_id')->nullable()->index();
            $table->string('before_status', 20)->nullable();
            $table->string('after_status', 20)->nullable();
            $table->text('before_result_file')->nullable();
            $table->text('after_result_file')->nullable();
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
            $table->engine = 'InnoDB';
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('admin_activity_logs')) {
            throw new RuntimeException('Tabel admin_activity_logs tidak tersedia. Rollback dihentikan.');
        }

        $columns = Schema::getColumnListing('admin_activity_logs');
        sort($columns);
        $expectedColumns = [
            'id',
            'admin_id',
            'admin_name',
            'actor_role',
            'action',
            'submission_id',
            'before_status',
            'after_status',
            'before_result_file',
            'after_result_file',
            'metadata',
            'ip_address',
            'user_agent',
            'created_at',
        ];
        sort($expectedColumns);

        if ($columns !== $expectedColumns) {
            throw new RuntimeException('Struktur admin_activity_logs berubah. Rollback dihentikan tanpa menghapus tabel.');
        }

        $actualIndexes = array_map(
            fn (array $index): array => [
                'columns' => $index['columns'],
                'unique' => $index['unique'],
                'primary' => $index['primary'],
            ],
            Schema::getIndexes('admin_activity_logs')
        );
        $expectedIndexes = [
            ['columns' => ['id'], 'unique' => true, 'primary' => true],
            ['columns' => ['admin_id'], 'unique' => false, 'primary' => false],
            ['columns' => ['action'], 'unique' => false, 'primary' => false],
            ['columns' => ['submission_id'], 'unique' => false, 'primary' => false],
            ['columns' => ['created_at'], 'unique' => false, 'primary' => false],
        ];
        $sortIndexes = static function (array $indexes): array {
            foreach ($indexes as &$index) {
                sort($index['columns']);
            }
            unset($index);

            usort($indexes, static fn (array $left, array $right): int => json_encode($left) <=> json_encode($right));

            return $indexes;
        };

        if ($sortIndexes($actualIndexes) !== $sortIndexes($expectedIndexes)) {
            throw new RuntimeException('Indeks admin_activity_logs berubah. Rollback dihentikan tanpa menghapus tabel.');
        }

        Schema::drop('admin_activity_logs');
    }
};
