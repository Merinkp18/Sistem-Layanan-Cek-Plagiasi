<?php

namespace Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

abstract class TestCase extends BaseTestCase
{
    public function withSession(array $data)
    {
        $role = $data['actor_role'] ?? null;
        $id = filter_var($data['actor_id'] ?? null, FILTER_VALIDATE_INT);

        if (in_array($role, ['admin', 'superadmin'], true) && $id !== false && $id > 0) {
            if (! Schema::hasTable('admin')) {
                Schema::create('admin', function (Blueprint $table): void {
                    $table->increments('id_admin');
                    $table->string('nama', 100);
                    $table->string('username', 50)->unique();
                    $table->string('password');
                    $table->string('role', 20)->default('admin');
                    $table->boolean('is_active')->default(true);
                    $table->string('email')->nullable()->unique();
                    $table->timestamps();
                });
            }

            if (! DB::table('admin')->where('id_admin', $id)->exists()) {
                DB::table('admin')->insert([
                    'id_admin' => $id,
                    'nama' => $data['actor_name'] ?? 'Test Admin',
                    'username' => 'test-admin-'.$id,
                    'password' => Hash::make('test-admin-password'),
                    'role' => $role,
                    'is_active' => true,
                    'email' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        return parent::withSession($data);
    }
}
