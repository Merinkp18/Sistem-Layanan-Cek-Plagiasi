<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('applicant_profiles', function (Blueprint $table): void {
            $table->id();
            $table->string('actor_role', 20);
            $table->string('actor_identity', 100);
            $table->string('email', 100);
            $table->string('no_hp', 20);
            $table->string('jurusan', 100);
            $table->string('ss_ig_perpus');
            $table->string('ss_ig_cinta_pustaka');
            $table->string('ss_tiktok_cinta_pustaka');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['actor_role', 'actor_identity']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('applicant_profiles');
    }
};
