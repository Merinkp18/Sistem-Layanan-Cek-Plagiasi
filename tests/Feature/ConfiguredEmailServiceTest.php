<?php

namespace Tests\Feature;

use App\Services\ConfiguredEmailService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ConfiguredEmailServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('email_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('smtp_host')->nullable();
            $table->unsignedSmallInteger('smtp_port')->nullable();
            $table->string('smtp_encryption', 10)->nullable();
            $table->string('smtp_username')->nullable();
            $table->text('smtp_password')->nullable();
            $table->string('from_address')->nullable();
            $table->string('from_name')->nullable();
            $table->timestamps();
        });
        Schema::create('email_outbox', function (Blueprint $table): void {
            $table->id();
            $table->string('dedupe_key')->unique();
            $table->string('template_key', 50);
            $table->string('recipient');
            $table->longText('variables');
            $table->string('status', 20)->index();
            $table->timestamp('sent_at')->nullable();
            $table->text('failure_message')->nullable();
            $table->timestamps();
        });
        Schema::create('email_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('template_key', 50)->unique();
            $table->string('subject');
            $table->longText('body');
            $table->timestamps();
        });
        Schema::create('form_pengajuan', function (Blueprint $table): void {
            $table->increments('id_pengajuan');
            $table->string('status');
            $table->string('file_hasil_cek')->nullable();
            $table->string('jenis_pengaju')->nullable();
            $table->timestamp('hasil_email_sent_at')->nullable();
        });
        Schema::create('registrasi', function (Blueprint $table): void {
            $table->increments('id_registrasi');
            $table->string('status');
        });
    }

    public function test_smtp_password_is_encrypted_and_blank_updates_preserve_it(): void
    {
        $emails = app(ConfiguredEmailService::class);
        $emails->saveSettings($this->smtpSettings('secret-password'));

        $storedPassword = DB::table('email_settings')->value('smtp_password');
        $this->assertNotSame('secret-password', $storedPassword);
        $this->assertSame('secret-password', Crypt::decryptString($storedPassword));

        $emails->saveSettings($this->smtpSettings(''));

        $this->assertSame($storedPassword, DB::table('email_settings')->value('smtp_password'));
    }

    public function test_smtp_settings_do_not_fall_back_to_laravel_mail_configuration(): void
    {
        config([
            'mail.mailers.smtp.host' => 'stale-env-host',
            'mail.mailers.smtp.port' => 2525,
            'mail.mailers.smtp.username' => 'stale-env-user',
            'mail.mailers.smtp.password' => 'stale-env-password',
            'mail.from.address' => 'stale@example.test',
            'mail.from.name' => 'Stale Sender',
        ]);
        $settings = app(ConfiguredEmailService::class)->settings();

        $this->assertSame('', $settings['host']);
        $this->assertSame('', $settings['port']);
        $this->assertSame('', $settings['username']);
        $this->assertSame('', $settings['from_address']);
        $this->assertSame('', $settings['from_name']);
        $this->assertFalse($settings['has_password']);
    }

    public function test_admin_smtp_form_shows_only_a_mask_and_blank_save_preserves_the_password(): void
    {
        $emails = app(ConfiguredEmailService::class);
        $emails->saveSettings($this->smtpSettings('secret-password'));
        $storedPassword = DB::table('email_settings')->value('smtp_password');

        $session = [
            'actor_role' => 'admin',
            'actor_id' => 1,
            'actor_name' => 'Admin SILACEK',
        ];
        $this->withSession($session)->get(route('admin.email.index'))
            ->assertOk()
            ->assertSee('placeholder="••••••••••"', false)
            ->assertSee('name="smtp_password" type="password" value=""', false)
            ->assertSee('data-password-toggle="smtp_password" aria-label="Tampilkan password" hidden', false)
            ->assertDontSee('secret-password');

        $this->withSession($session)->post(route('admin.email.smtp'), $this->smtpSettings(''))
            ->assertRedirect();

        $this->assertSame($storedPassword, DB::table('email_settings')->value('smtp_password'));
        $this->assertSame('secret-password', Crypt::decryptString($storedPassword));

        $this->withSession($session)->post(route('admin.email.smtp'), $this->smtpSettings('replacement-password'))
            ->assertRedirect();

        $replacement = DB::table('email_settings')->value('smtp_password');
        $this->assertNotSame($storedPassword, $replacement);
        $this->assertSame('replacement-password', Crypt::decryptString($replacement));
    }

    public function test_none_encryption_disables_auto_tls_for_the_runtime_mailer(): void
    {
        $emails = app(ConfiguredEmailService::class);
        config([
            'mail.mailers.smtp.host' => 'stale-env-host',
            'mail.mailers.smtp.username' => 'stale-env-user',
            'mail.mailers.smtp.password' => 'stale-env-password',
        ]);
        $settings = $this->smtpSettings('secret-password', 'none');
        $settings['smtp_username'] = '';
        $emails->saveSettings($settings);

        $this->assertSame('smtp', config('mail.mailers.smtp.scheme'));
        $this->assertSame('smtp.example.test', config('mail.mailers.smtp.host'));
        $this->assertFalse(config('mail.mailers.smtp.auto_tls'));
        $this->assertNull(config('mail.mailers.smtp.username'));
        $this->assertSame('secret-password', config('mail.mailers.smtp.password'));
        $this->assertSame('silacek@example.test', config('mail.from.address'));
        $this->assertSame('SILACEK', config('mail.from.name'));
    }

    public function test_queue_worker_reloads_smtp_settings_from_database_before_each_job(): void
    {
        $emails = app(ConfiguredEmailService::class);
        $emails->saveSettings($this->smtpSettings('old-password'));
        $emails->saveSettings($this->smtpSettings('latest-password'));
        config([
            'mail.mailers.smtp.host' => 'stale-worker-host',
            'mail.mailers.smtp.password' => 'stale-worker-password',
        ]);

        $job = \Mockery::mock(\Illuminate\Contracts\Queue\Job::class);
        $job->shouldReceive('payload')->andReturn([]);
        Event::dispatch(new \Illuminate\Queue\Events\JobProcessing('sync', $job));

        $this->assertSame('smtp.example.test', config('mail.mailers.smtp.host'));
        $this->assertSame('latest-password', config('mail.mailers.smtp.password'));
        $this->assertSame('silacek@example.test', config('mail.from.address'));
    }

    public function test_test_email_uses_configured_smtp_and_sender_identity(): void
    {
        $emails = app(ConfiguredEmailService::class);
        $emails->saveSettings($this->smtpSettings('secret-password', 'tls'));

        $message = \Mockery::mock();
        $message->shouldReceive('to')->once()->with('admin@example.test')->andReturnSelf();
        $message->shouldReceive('subject')->once()->with('Tes SILACEK')->andReturnSelf();
        $message->shouldReceive('from')->once()->with('silacek@example.test', 'SILACEK');

        $mailer = \Mockery::mock();
        $mailer->shouldReceive('raw')->once()->withArgs(function (string $body, callable $callback) use ($message): bool {
            $this->assertSame('Tes email', $body);
            $callback($message);

            return true;
        });

        Mail::shouldReceive('build')
            ->once()
            ->withArgs(function (array $config): bool {
                $this->assertSame('smtp', $config['scheme']);
                $this->assertSame('smtp.example.test', $config['host']);
                $this->assertSame(587, (int) $config['port']);
                $this->assertSame('smtp-user@example.test', $config['username']);
                $this->assertSame('secret-password', $config['password']);
                $this->assertTrue($config['auto_tls']);
                $this->assertArrayNotHasKey('from', $config);

                return true;
            })
            ->andReturn($mailer);

        $emails->sendImmediately('admin@example.test', 'Tes SILACEK', 'Tes email');
    }

    public function test_final_queue_failure_is_persisted_without_exposing_smtp_credentials(): void
    {
        $emails = app(ConfiguredEmailService::class);
        $emails->saveSettings($this->smtpSettings('secret-password'));
        $deliveryId = DB::table('email_outbox')->insertGetId([
            'dedupe_key' => 'test:failure',
            'template_key' => 'submission',
            'recipient' => 'applicant@example.test',
            'variables' => '{}',
            'status' => 'queued',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Log::shouldReceive('error')->once()->withArgs(function (string $message, array $context): bool {
            $this->assertSame('Email SILACEK gagal setelah percobaan ulang queue.', $message);
            $this->assertStringNotContainsString('secret-password', $context['exception']);
            $this->assertStringNotContainsString('smtp-user@example.test', $context['exception']);
            $this->assertStringContainsString('[redacted]', $context['exception']);

            return true;
        });

        $emails->markFailed(
            $deliveryId,
            new \RuntimeException('SMTP authentication failed for smtp-user@example.test using secret-password.')
        );

        $this->assertDatabaseHas('email_outbox', [
            'id' => $deliveryId,
            'status' => 'failed',
        ]);
        $failureMessage = DB::table('email_outbox')->where('id', $deliveryId)->value('failure_message');
        $this->assertStringNotContainsString('secret-password', $failureMessage);
        $this->assertStringNotContainsString('smtp-user@example.test', $failureMessage);
    }

    public function test_admin_email_page_displays_persisted_queue_failures(): void
    {
        DB::table('email_outbox')->insert([
            'dedupe_key' => 'test:visible-failure',
            'template_key' => 'submission',
            'recipient' => 'applicant@example.test',
            'variables' => '{}',
            'status' => 'failed',
            'failure_message' => 'SMTP server rejected the connection.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withSession([
            'actor_role' => 'admin',
            'actor_id' => 1,
            'actor_name' => 'Admin SILACEK',
        ])->get(route('admin.email.index'))
            ->assertOk()
            ->assertSee('Email Gagal')
            ->assertSee('applicant@example.test')
            ->assertSee('SMTP server rejected the connection.')
            ->assertSeeInOrder([
                'href="'.route('dashboard').'"',
                'href="'.route('admin.submissions.index').'"',
                'href="'.route('admin.results.index').'"',
                'href="'.route('admin.reports.index').'"',
                'href="'.route('admin.users.index').'"',
                'href="'.route('admin.email.index').'"',
            ], false)
            ->assertDontSee('<span>Pengecekan</span>', false)
            ->assertDontSee('<span>Pengaturan</span>', false)
            ->assertSeeInOrder([
                'class="admin-email-heading-icon"',
                '<h1>Konfigurasi Email</h1>',
                '<p>Atur pengiriman email dan template pesan otomatis SILACEK.</p>',
            ], false)
            ->assertDontSee('Variabel yang tersedia')
            ->assertDontSee('{{', false)
            ->assertSee('[Nama Pengaju]');
    }

    public function test_admin_can_save_template_with_readable_variable_labels(): void
    {
        $emails = app(ConfiguredEmailService::class);
        $body = $emails->templateDefinitions()['submission']['editor_body'];
        $body = str_replace('telah kami terima.', 'sudah kami terima.', $body);

        $this->withSession([
            'actor_role' => 'admin',
            'actor_id' => 1,
            'actor_name' => 'Admin SILACEK',
        ])->post(route('admin.email.template', 'submission'), [
            'subject' => 'Pengajuan Diterima',
            'body' => $body,
        ])->assertRedirect()
            ->assertSessionHas('status', 'Template Notifikasi Pengajuan berhasil diperbarui.');

        $savedBody = DB::table('email_templates')->where('template_key', 'submission')->value('body');
        $this->assertStringContainsString('{{nama_pengaju}}', $savedBody);
        $this->assertStringContainsString('{{nomor_pengajuan}}', $savedBody);
        $this->assertStringContainsString('sudah kami terima.', $savedBody);
        $this->assertStringNotContainsString('[Nama Pengaju]', $savedBody);
    }

    public function test_queued_delivery_renders_current_template_and_marks_result_sent(): void
    {
        Storage::fake('local');
        config([
            'app.env' => 'local',
            'app.url' => 'http://127.0.0.1:8000/some/path',
        ]);
        $emails = app(ConfiguredEmailService::class);
        $emails->saveSettings($this->smtpSettings('secret-password'));
        $template = $emails->templateDefinitions()['result'];
        $editorBody = str_replace('Halo [Nama Pengaju],', 'Yth. [Nama Pengaju],', $template['editor_body']);
        $emails->saveTemplate('result', $template['subject'], $emails->bodyFromEditor($editorBody));

        $savedBody = DB::table('email_templates')->where('template_key', 'result')->value('body');
        $this->assertStringContainsString('{{nama_pengaju}}', $savedBody);
        $this->assertStringNotContainsString('[Nama Pengaju]', $savedBody);

        $resultPath = 'hasil-pengecekan/1/hasil.pdf';
        Storage::disk('local')->put($resultPath, "%PDF-1.4\nhasil terbaru");
        $submissionId = DB::table('form_pengajuan')->insertGetId([
            'status' => 'selesai',
            'file_hasil_cek' => $resultPath,
            'jenis_pengaju' => 'mahasiswa',
        ]);
        $deliveryId = DB::table('email_outbox')->insertGetId([
            'dedupe_key' => 'result:'.$submissionId,
            'template_key' => 'result',
            'recipient' => 'applicant@example.test',
            'variables' => json_encode([
                'nama_pengaju' => 'Nabila',
                'nomor_pengajuan' => '#SC-001',
                'jenis_pengajuan' => 'Skripsi',
                'judul_karya' => 'Judul Contoh',
            ], JSON_THROW_ON_ERROR),
            'status' => 'queued',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $message = \Mockery::mock();
        $message->shouldReceive('to')->once()->with('applicant@example.test')->andReturnSelf();
        $message->shouldReceive('subject')->once()->with('Hasil Pengecekan Pengajuan SILACEK')->andReturnSelf();
        $message->shouldReceive('from')->once()->with('silacek@example.test', 'SILACEK');
        $message->shouldReceive('attach')->once()->with(
            Storage::disk('local')->path($resultPath),
            ['as' => 'Hasil_Pengecekan_1.pdf', 'mime' => 'application/pdf']
        )->andReturnSelf();
        $mailer = \Mockery::mock();
        $mailer->shouldReceive('raw')->once()->withArgs(function (string $body, callable $callback) use ($message): bool {
            $this->assertStringContainsString('Yth. Nabila,', $body);
            $this->assertStringContainsString('Nomor pengajuan: #SC-001', $body);
            $this->assertStringContainsString('Judul karya: Judul Contoh', $body);
            $this->assertStringContainsString(
                'Anda juga dapat mengakses website SILACEK untuk melihat layanan dan informasi terkait pengecekan karya ilmiah melalui tautan berikut:',
                $body
            );
            $this->assertStringContainsString('http://127.0.0.1:8000/', $body);
            $this->assertStringNotContainsString('some/path', $body);
            $this->assertStringNotContainsString('/pengecekan-saya', $body);
            $this->assertStringNotContainsString('{{', $body);
            $this->assertSame(1, substr_count($body, 'http://127.0.0.1:8000/'));
            $callback($message);

            return true;
        });
        Mail::shouldReceive('build')->once()->andReturn($mailer);

        $emails->deliver($deliveryId, $submissionId);

        $this->assertDatabaseHas('email_outbox', [
            'id' => $deliveryId,
            'status' => 'sent',
        ]);
        $this->assertNotNull(DB::table('form_pengajuan')->where('id_pengajuan', $submissionId)->value('hasil_email_sent_at'));
    }

    public function test_legacy_result_template_is_migrated_to_the_website_homepage_variable(): void
    {
        DB::table('email_templates')->insert([
            'template_key' => 'result',
            'subject' => 'Hasil Pengecekan',
            'body' => "Halo {{nama_pengaju}},\n\nLihat hasil: {{tautan_hasil}}\nhttps://old.silacek.test/hasil",
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $template = app(ConfiguredEmailService::class)->templateDefinitions()['result'];

        $this->assertStringContainsString('[Website SILACEK]', $template['editor_body']);
        $this->assertStringNotContainsString('[Tautan Hasil]', $template['editor_body']);
        $this->assertStringNotContainsString('old.silacek.test', $template['editor_body']);
        $this->assertSame(1, substr_count($template['body'], '{{tautan_website}}'));
    }

    public function test_result_replacement_delivery_attaches_the_latest_persisted_pdf(): void
    {
        Storage::fake('local');
        config(['app.url' => 'https://silacek.uinssc.ac.id']);
        $emails = app(ConfiguredEmailService::class);
        $emails->saveSettings($this->smtpSettings('secret-password'));
        $oldPath = 'hasil-pengecekan/1/hasil-lama.pdf';
        $latestPath = 'hasil-pengecekan/1/hasil-terbaru.pdf';
        Storage::disk('local')->put($oldPath, '%PDF-1.4 lama');
        Storage::disk('local')->put($latestPath, '%PDF-1.4 terbaru');
        $submissionId = DB::table('form_pengajuan')->insertGetId([
            'status' => 'selesai',
            'file_hasil_cek' => $latestPath,
            'jenis_pengaju' => 'mahasiswa',
        ]);
        $deliveryId = DB::table('email_outbox')->insertGetId([
            'dedupe_key' => 'result-replacement:'.$submissionId.':1',
            'template_key' => 'result_replacement',
            'recipient' => 'applicant@example.test',
            'variables' => json_encode([
                'nama_pengaju' => 'Nabila',
                'nomor_pengajuan' => '#SC-001',
                'jenis_pengajuan' => 'Skripsi',
                'judul_karya' => 'Judul Contoh',
            ], JSON_THROW_ON_ERROR),
            'status' => 'queued',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $message = \Mockery::mock();
        $message->shouldReceive('to')->once()->with('applicant@example.test')->andReturnSelf();
        $message->shouldReceive('subject')->once()->with('Dokumen Hasil Pengecekan SILACEK Diperbarui')->andReturnSelf();
        $message->shouldReceive('from')->once()->with('silacek@example.test', 'SILACEK');
        $message->shouldReceive('attach')->once()->with(
            Storage::disk('local')->path($latestPath),
            ['as' => 'Hasil_Pengecekan_'.$submissionId.'.pdf', 'mime' => 'application/pdf']
        )->andReturnUsing(function (string $path) use ($message): object {
            $this->assertSame('%PDF-1.4 terbaru', file_get_contents($path));

            return $message;
        });
        $mailer = \Mockery::mock();
        $mailer->shouldReceive('raw')->once()->withArgs(function (string $body, callable $callback) use ($message): bool {
            $this->assertStringContainsString('file terbaru dilampirkan', $body);
            $this->assertStringContainsString('https://silacek.uinssc.ac.id/', $body);
            $this->assertStringNotContainsString('/pengecekan-saya', $body);
            $callback($message);

            return true;
        });
        Mail::shouldReceive('build')->once()->andReturn($mailer);

        $emails->deliver($deliveryId, $submissionId);

        $this->assertDatabaseHas('email_outbox', ['id' => $deliveryId, 'status' => 'sent']);
        Storage::disk('local')->assertExists($oldPath);
        Storage::disk('local')->assertExists($latestPath);
    }

    public function test_failed_result_delivery_keeps_the_completed_submission_and_pdf(): void
    {
        Storage::fake('local');
        config(['app.url' => 'https://silacek.uinssc.ac.id']);
        $emails = app(ConfiguredEmailService::class);
        $emails->saveSettings($this->smtpSettings('secret-password'));
        $resultPath = 'hasil-pengecekan/1/hasil.pdf';
        Storage::disk('local')->put($resultPath, '%PDF-1.4 hasil');
        $submissionId = DB::table('form_pengajuan')->insertGetId([
            'status' => 'selesai',
            'file_hasil_cek' => $resultPath,
            'jenis_pengaju' => 'mahasiswa',
        ]);
        $deliveryId = DB::table('email_outbox')->insertGetId([
            'dedupe_key' => 'result:'.$submissionId,
            'template_key' => 'result',
            'recipient' => 'applicant@example.test',
            'variables' => json_encode(['nama_pengaju' => 'Nabila', 'tautan_website' => ''], JSON_THROW_ON_ERROR),
            'status' => 'queued',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $message = \Mockery::mock();
        $message->shouldReceive('to')->once()->andReturnSelf();
        $message->shouldReceive('subject')->once()->andReturnSelf();
        $message->shouldReceive('from')->once()->andReturnSelf();
        $message->shouldReceive('attach')->once()->andReturnSelf();
        $mailer = \Mockery::mock();
        $mailer->shouldReceive('raw')->once()
            ->withArgs(fn (string $body, callable $callback): bool => true)
            ->andReturnUsing(function (string $body, callable $callback) use ($message): void {
                $callback($message);
                throw new \RuntimeException('SMTP unavailable');
            });
        Mail::shouldReceive('build')->once()->andReturn($mailer);

        try {
            $emails->deliver($deliveryId, $submissionId);
            $this->fail('Expected the SMTP failure to bubble up for Queue retry.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('SMTP unavailable', $exception->getMessage());
        }

        $this->assertDatabaseHas('form_pengajuan', [
            'id_pengajuan' => $submissionId,
            'status' => 'selesai',
            'file_hasil_cek' => $resultPath,
            'hasil_email_sent_at' => null,
        ]);
        Storage::disk('local')->assertExists($resultPath);
        $this->assertDatabaseHas('email_outbox', ['id' => $deliveryId, 'status' => 'queued']);
    }

    private function smtpSettings(string $password, string $encryption = 'tls'): array
    {
        return [
            'smtp_host' => 'smtp.example.test',
            'smtp_port' => 587,
            'smtp_encryption' => $encryption,
            'smtp_username' => 'smtp-user@example.test',
            'smtp_password' => $password,
            'from_address' => 'silacek@example.test',
            'from_name' => 'SILACEK',
        ];
    }
}
