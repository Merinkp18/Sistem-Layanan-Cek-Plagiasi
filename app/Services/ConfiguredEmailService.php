<?php

namespace App\Services;

use App\Jobs\SendConfiguredEmail;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class ConfiguredEmailService
{
    private const VARIABLE_LABELS = [
        'nama_pengaju' => 'Nama Pengaju',
        'nama_penerima' => 'Nama Penerima',
        'nomor_pengajuan' => 'Nomor Pengajuan',
        'jenis_pengajuan' => 'Jenis Pengajuan',
        'judul_karya' => 'Judul Karya',
        'tautan_login' => 'Tautan Login',
        'alasan_penolakan' => 'Alasan Penolakan',
        'alasan_perbaikan' => 'Alasan Permintaan Perbaikan',
        'status_perbaikan' => 'Status Permintaan Perbaikan',
        'tautan_hasil' => 'Tautan Hasil',
        'tautan_website' => 'Website SILACEK',
        'nip' => 'NIP',
    ];

    private const TEMPLATE_DEFAULTS = [
        'submission' => [
            'name' => 'Notifikasi Pengajuan',
            'description' => 'Email saat ada pengajuan baru.',
            'subject' => 'Pengajuan Pengecekan Karya Ilmiah',
            'body' => "Halo {{nama_pengaju}},\n\nPengajuan pengecekan karya ilmiah Anda telah kami terima.\nNomor pengajuan: {{nomor_pengajuan}}\nJenis pengajuan: {{jenis_pengajuan}}\nJudul karya: {{judul_karya}}\n\nSilakan pantau status pengajuan melalui akun SILACEK.\n\nSalam,\nSILACEK",
            'variables' => ['nama_pengaju', 'nomor_pengajuan', 'jenis_pengajuan', 'judul_karya'],
            'required' => ['nama_pengaju', 'nomor_pengajuan'],
        ],
        'staff_approval' => [
            'name' => 'Persetujuan Akun Staf',
            'description' => 'Email saat akun staf disetujui.',
            'subject' => 'Akun SILACEK Anda Telah Disetujui',
            'body' => "Halo {{nama_penerima}},\n\nAkun staf SILACEK Anda telah disetujui dan sekarang aktif. Anda dapat masuk menggunakan email atau NIP serta kata sandi yang didaftarkan.\n\nHalaman login: {{tautan_login}}\n\nSalam,\nAdministrator SILACEK",
            'variables' => ['nama_penerima', 'nip', 'tautan_login'],
            'required' => ['nama_penerima', 'tautan_login'],
        ],
        'staff_rejection' => [
            'name' => 'Penolakan Akun Staf',
            'description' => 'Email saat pendaftaran akun staf ditolak.',
            'subject' => 'Informasi Pendaftaran Akun Staf SILACEK',
            'body' => "Halo {{nama_penerima}},\n\nPendaftaran akun staf SILACEK Anda belum dapat disetujui.\n\nAlasan: {{alasan_penolakan}}\n\nJika memerlukan informasi lebih lanjut, silakan hubungi administrator.\n\nSalam,\nAdministrator SILACEK",
            'variables' => ['nama_penerima', 'alasan_penolakan'],
            'required' => ['nama_penerima', 'alasan_penolakan'],
        ],
        'result' => [
            'name' => 'Hasil Pengecekan',
            'description' => 'Email saat hasil pengecekan tersedia.',
            'subject' => 'Hasil Pengecekan Pengajuan SILACEK',
            'body' => "Halo {{nama_pengaju}},\n\nHasil pengecekan karya ilmiah Anda telah tersedia dan dilampirkan pada email ini.\nNomor pengajuan: {{nomor_pengajuan}}\nJenis pengajuan: {{jenis_pengajuan}}\nJudul karya: {{judul_karya}}\n\nAnda juga dapat mengakses website SILACEK untuk melihat layanan dan informasi terkait pengecekan karya ilmiah melalui tautan berikut:\n{{tautan_website}}\n\nSalam,\nSILACEK",
            'variables' => ['nama_pengaju', 'nomor_pengajuan', 'jenis_pengajuan', 'judul_karya', 'tautan_website'],
            'required' => ['nama_pengaju', 'tautan_website'],
        ],
        'result_replacement' => [
            'name' => 'Penggantian Hasil Pengecekan',
            'description' => 'Email saat dokumen hasil diperbarui.',
            'subject' => 'Dokumen Hasil Pengecekan SILACEK Diperbarui',
            'body' => "Halo {{nama_pengaju}},\n\nDokumen hasil pengecekan untuk pengajuan {{nomor_pengajuan}} telah diperbarui dan file terbaru dilampirkan pada email ini.\nJenis pengajuan: {{jenis_pengajuan}}\nJudul karya: {{judul_karya}}\n\nAnda juga dapat mengakses website SILACEK untuk melihat layanan dan informasi terkait pengecekan karya ilmiah melalui tautan berikut:\n{{tautan_website}}\n\nSalam,\nSILACEK",
            'variables' => ['nama_pengaju', 'nomor_pengajuan', 'jenis_pengajuan', 'judul_karya', 'tautan_website'],
            'required' => ['nama_pengaju', 'tautan_website'],
        ],
        'result_repair_status' => [
            'name' => 'Status Permintaan Perbaikan Hasil',
            'description' => 'Email saat status permintaan perbaikan hasil berubah.',
            'subject' => 'Pembaruan Permintaan Perbaikan Hasil SILACEK',
            'body' => "Halo {{nama_pengaju}},\n\nStatus permintaan perbaikan hasil Anda untuk pengajuan {{nomor_pengajuan}} telah berubah menjadi: {{status_perbaikan}}.\nJudul karya: {{judul_karya}}\n\nAlasan permintaan: {{alasan_perbaikan}}\nAlasan penolakan (jika ada): {{alasan_penolakan}}\n\nSilakan buka SILACEK untuk melihat perkembangan dan hasil terbaru:\n{{tautan_website}}\n\nSalam,\nSILACEK",
            'variables' => ['nama_pengaju', 'nomor_pengajuan', 'judul_karya', 'status_perbaikan', 'alasan_perbaikan', 'alasan_penolakan', 'tautan_website'],
            'required' => ['nama_pengaju', 'status_perbaikan', 'tautan_website'],
        ],
    ];

    public function settings(): array
    {
        $stored = DB::table('email_settings')->orderBy('id')->first();

        return [
            'host' => $stored->smtp_host ?? '',
            'port' => $stored->smtp_port ?? '',
            'encryption' => $stored->smtp_encryption ?? '',
            'username' => $stored->smtp_username ?? '',
            'from_address' => $stored->from_address ?? '',
            'from_name' => $stored->from_name ?? '',
            'has_password' => is_string($stored->smtp_password ?? null) && $stored->smtp_password !== '',
        ];
    }

    public function saveSettings(array $values): void
    {
        $current = DB::table('email_settings')->orderBy('id')->first();
        $password = $current->smtp_password ?? null;

        if (($values['smtp_password'] ?? '') !== '') {
            $password = Crypt::encryptString($values['smtp_password']);
        }

        $record = [
            'smtp_host' => $values['smtp_host'],
            'smtp_port' => $values['smtp_port'],
            'smtp_encryption' => $values['smtp_encryption'],
            'smtp_username' => $values['smtp_username'] ?: null,
            'smtp_password' => $password,
            'from_address' => $values['from_address'],
            'from_name' => $values['from_name'],
            'updated_at' => now(),
        ];

        if ($current) {
            DB::table('email_settings')->where('id', $current->id)->update($record);
        } else {
            $record['created_at'] = now();
            DB::table('email_settings')->insert($record);
        }

        $this->applyRuntimeConfiguration();
    }

    public function templateDefinitions(): array
    {
        $saved = DB::table('email_templates')->get()->keyBy('template_key');

        return collect(self::TEMPLATE_DEFAULTS)->map(function (array $definition, string $key) use ($saved): array {
            $record = $saved->get($key);
            $body = $this->normalizeResultTemplateBody($key, $record->body ?? $definition['body']);

            return [
                ...$definition,
                'key' => $key,
                'subject' => $record->subject ?? $definition['subject'],
                'body' => $body,
                'editor_body' => $this->bodyForEditor($body),
            ];
        })->all();
    }

    public function bodyForEditor(string $body): string
    {
        return preg_replace_callback('/\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/', function (array $match): string {
            $label = self::VARIABLE_LABELS[$match[1]] ?? ucwords(str_replace('_', ' ', $match[1]));

            return '['.$label.']';
        }, $body) ?? $body;
    }

    public function bodyFromEditor(string $body): string
    {
        foreach (self::VARIABLE_LABELS as $variable => $label) {
            $body = preg_replace(
                '/\['.preg_quote($label, '/').'\]/iu',
                '{{'.$variable.'}}',
                $body
            ) ?? $body;
        }

        return $body;
    }

    public function saveTemplate(string $key, string $subject, string $body): void
    {
        if (! isset(self::TEMPLATE_DEFAULTS[$key])) {
            throw new RuntimeException('Template email tidak dikenal.');
        }

        $body = $this->normalizeResultTemplateBody($key, $body);
        $required = self::TEMPLATE_DEFAULTS[$key]['required'];
        foreach ($required as $variable) {
            if (! Str::contains($body, '{{'.$variable.'}}')) {
                throw new RuntimeException('Isi pesan masih harus memuat informasi dinamis yang diperlukan oleh template.');
            }
        }
        if (in_array($key, ['result', 'result_replacement', 'result_repair_status'], true)
            && (substr_count($body, '{{tautan_website}}') !== 1
                || preg_match('/(?:(?:https?|ftp|mailto|tel):|www\.)/i', $body) === 1)) {
            throw new RuntimeException('Template hasil hanya boleh memuat satu tautan website SILACEK.');
        }

        $existing = DB::table('email_templates')->where('template_key', $key)->exists();
        $values = ['subject' => $subject, 'body' => $body, 'updated_at' => now()];
        if (! $existing) {
            $values['created_at'] = now();
        }
        DB::table('email_templates')->updateOrInsert(['template_key' => $key], $values);
    }

    public function queue(
        string $templateKey,
        string $recipient,
        array $variables,
        string $dedupeKey,
        ?int $submissionId = null
    ): string {
        $now = now();
        $row = [
            'template_key' => $templateKey,
            'recipient' => $recipient,
            'variables' => json_encode($variables, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'status' => 'queued',
            'sent_at' => null,
            'failure_message' => null,
            'updated_at' => $now,
        ];

        $inserted = DB::table('email_outbox')->insertOrIgnore([
            ...$row,
            'dedupe_key' => $dedupeKey,
            'created_at' => $now,
        ]);

        $delivery = DB::table('email_outbox')->where('dedupe_key', $dedupeKey)->first();
        if ($delivery === null) {
            throw new RuntimeException('Email tidak dapat dimasukkan ke antrean.');
        }

        if ($inserted === 0) {
            if ($delivery->status === 'sent' || $delivery->status === 'queued') {
                return $delivery->status;
            }

            DB::table('email_outbox')->where('id', $delivery->id)->update($row);
        }

        try {
            SendConfiguredEmail::dispatch((int) $delivery->id, $submissionId)
                ->onConnection('database')
                ->afterCommit();
        } catch (\Throwable $exception) {
            DB::table('email_outbox')->where('id', $delivery->id)->update([
                'status' => 'failed',
                'failure_message' => Str::limit($this->redactCredentials($exception->getMessage()), 1000),
                'updated_at' => now(),
            ]);
            throw $exception;
        }

        return 'queued';
    }

    public function sendImmediately(
        string $recipient,
        string $subject,
        string $body,
        ?array $attachment = null
    ): void
    {
        $config = $this->mailerConfiguration();
        $from = $config['from'];
        unset($config['from']);
        Mail::build($config)->raw($body, function ($message) use ($recipient, $subject, $from, $attachment): void {
            $message->to($recipient)->subject($subject)->from($from['address'], $from['name']);
            if ($attachment !== null) {
                $message->attach($attachment['path'], [
                    'as' => $attachment['name'],
                    'mime' => 'application/pdf',
                ]);
            }
        });
    }

    public function deliver(int $deliveryId, ?int $submissionId): void
    {
        $delivery = DB::table('email_outbox')->where('id', $deliveryId)->first();
        if ($delivery === null || $delivery->status !== 'queued') {
            return;
        }

        $template = $this->templateDefinitions()[$delivery->template_key] ?? null;
        if ($template === null) {
            throw new RuntimeException('Template email untuk antrean tidak ditemukan.');
        }
        $variables = json_decode($delivery->variables, true, 512, JSON_THROW_ON_ERROR);
        $attachment = $this->resultAttachment($delivery->template_key, $submissionId);
        if (in_array($delivery->template_key, ['result', 'result_replacement', 'result_repair_status'], true)) {
            $variables['tautan_website'] = $this->websiteUrl();
        }
        $body = $this->render($template['body'], $variables);
        $subject = $this->render($template['subject'], $variables);
        $this->sendImmediately($delivery->recipient, $subject, $body, $attachment);

        DB::transaction(function () use ($deliveryId, $submissionId): void {
            DB::table('email_outbox')->where('id', $deliveryId)->update([
                'status' => 'sent',
                'sent_at' => now(),
                'failure_message' => null,
                'updated_at' => now(),
            ]);

            if ($submissionId !== null) {
                DB::table('form_pengajuan')->where('id_pengajuan', $submissionId)
                    ->whereNull('hasil_email_sent_at')
                    ->update(['hasil_email_sent_at' => now()]);
            }
        });
    }

    public function markFailed(int $deliveryId, \Throwable $exception): void
    {
        $delivery = DB::table('email_outbox')->where('id', $deliveryId)->first();
        if ($delivery === null) {
            return;
        }

        $message = $this->redactCredentials($exception->getMessage());
        DB::table('email_outbox')->where('id', $deliveryId)->update([
            'status' => 'failed',
            'failure_message' => Str::limit($message, 1000),
            'updated_at' => now(),
        ]);
        Log::error('Email SILACEK gagal setelah percobaan ulang queue.', [
            'delivery_id' => $deliveryId,
            'template_key' => $delivery->template_key,
            'recipient' => $delivery->recipient,
            'exception' => $message,
        ]);
    }

    public function applyRuntimeConfiguration(): void
    {
        $config = $this->mailerConfiguration();
        $from = $config['from'];
        unset($config['from']);
        Config::set('mail.default', 'smtp');
        Config::set('mail.mailers.smtp', $config);
        Config::set('mail.from', $from);
        Mail::purge('smtp');
        Mail::purge();
    }

    public function render(string $text, array $variables): string
    {
        return preg_replace_callback('/\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/', function (array $match) use ($variables): string {
            $value = $variables[$match[1]] ?? '';
            return is_scalar($value) ? (string) $value : '';
        }, $text) ?? $text;
    }

    private function normalizeResultTemplateBody(string $key, string $body): string
    {
        if (! in_array($key, ['result', 'result_replacement'], true)) {
            return $body;
        }

        $websiteInstruction = "Anda juga dapat mengakses website SILACEK untuk melihat layanan dan informasi terkait pengecekan karya ilmiah melalui tautan berikut:\n{{tautan_website}}";
        $body = preg_replace(
            '/(?:Lihat hasil|Unduh hasil terbaru):\s*\{\{\s*tautan_hasil\s*\}\}/iu',
            $websiteInstruction,
            $body
        ) ?? $body;

        $body = preg_replace('/\{\{\s*tautan_hasil\s*\}\}/', '{{tautan_website}}', $body) ?? $body;
        $websiteLinkUsed = false;
        $body = preg_replace_callback(
            '/(?:(?:https?|ftp|mailto|tel):|www\.)[^\s<>"\']+/iu',
            function (array $match) use (&$websiteLinkUsed): string {
                if ($websiteLinkUsed) {
                    return '';
                }

                $websiteLinkUsed = true;

                return '{{tautan_website}}';
            },
            $body
        ) ?? $body;

        $websiteLinkCount = 0;

        return preg_replace_callback(
            '/\{\{\s*tautan_website\s*\}\}/',
            function () use (&$websiteLinkCount): string {
                return ++$websiteLinkCount === 1 ? '{{tautan_website}}' : '';
            },
            $body
        ) ?? $body;
    }

    private function resultAttachment(string $templateKey, ?int $submissionId): ?array
    {
        if (! in_array($templateKey, ['result', 'result_replacement'], true)) {
            return null;
        }
        if ($submissionId === null) {
            throw new RuntimeException('Email hasil pengecekan tidak terhubung dengan pengajuan.');
        }

        $submission = DB::table('form_pengajuan')
            ->where('id_pengajuan', $submissionId)
            ->first(['status', 'file_hasil_cek', 'jenis_pengaju']);
        if ($submission === null
            || $submission->status !== 'selesai'
            || ! is_string($submission->file_hasil_cek)
            || $submission->file_hasil_cek === ''
            || strtolower(pathinfo($submission->file_hasil_cek, PATHINFO_EXTENSION)) !== 'pdf') {
            throw new RuntimeException('File PDF hasil pengecekan yang akan dilampirkan tidak tersedia.');
        }

        $disk = Storage::disk('local');
        if (! $disk->exists($submission->file_hasil_cek)) {
            throw new RuntimeException('File PDF hasil pengecekan tidak ditemukan di penyimpanan.');
        }

        $path = $disk->path($submission->file_hasil_cek);
        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException('File PDF hasil pengecekan tidak dapat diakses oleh Queue Worker.');
        }

        return [
            'path' => $path,
            'name' => 'Hasil_Pengecekan_'.$submissionId.'.pdf',
        ];
    }

    private function websiteUrl(): string
    {
        $appUrl = config('app.url');
        $parts = is_string($appUrl) ? parse_url($appUrl) : false;
        $scheme = is_array($parts) ? strtolower($parts['scheme'] ?? '') : '';
        $host = is_array($parts) ? strtolower($parts['host'] ?? '') : '';
        $invalidHost = $host === ''
            || $host === 'localhost'
            || str_ends_with($host, '.localhost')
            || preg_match('/\.(?:test|invalid|example|local|internal)$/', $host) === 1;
        $isPrivateIp = $host !== '' && filter_var(
            trim($host, '[]'),
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) === false && filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false;
        $isLocalEnvironment = config('app.env') === 'local';

        if (! in_array($scheme, ['http', 'https'], true)
            || (($invalidHost || $isPrivateIp) && ! $isLocalEnvironment)) {
            throw new RuntimeException('APP_URL harus dikonfigurasi ke domain website SILACEK yang dapat diakses publik.');
        }

        $port = isset($parts['port']) ? ':'.$parts['port'] : '';

        return $scheme.'://'.$host.$port.'/';
    }

    public function redactCredentials(string $message): string
    {
        $settings = DB::table('email_settings')->orderBy('id')->first();
        $encryptedPassword = $settings->smtp_password ?? null;
        $password = is_string($encryptedPassword) && $encryptedPassword !== ''
            ? Crypt::decryptString($encryptedPassword)
            : null;
        $secrets = array_filter([$settings->smtp_username ?? null, $password]);

        return str_replace($secrets, '[redacted]', $message);
    }

    private function mailerConfiguration(): array
    {
        $settings = DB::table('email_settings')->orderBy('id')->first();
        if ($settings === null) {
            throw new RuntimeException('SMTP belum dikonfigurasi melalui menu Konfigurasi Email.');
        }

        foreach (['smtp_host', 'smtp_port', 'smtp_encryption', 'from_address', 'from_name'] as $required) {
            if (! is_string($settings->{$required} ?? null) && ! is_int($settings->{$required} ?? null)) {
                throw new RuntimeException('Konfigurasi SMTP belum lengkap. Perbarui melalui menu Konfigurasi Email.');
            }
            if (trim((string) $settings->{$required}) === '') {
                throw new RuntimeException('Konfigurasi SMTP belum lengkap. Perbarui melalui menu Konfigurasi Email.');
            }
        }

        if (! in_array($settings->smtp_encryption, ['tls', 'ssl', 'none'], true)) {
            throw new RuntimeException('Enkripsi SMTP tidak valid. Perbarui melalui menu Konfigurasi Email.');
        }

        $encryptedPassword = $settings->smtp_password ?? null;
        $password = is_string($encryptedPassword) && $encryptedPassword !== ''
            ? Crypt::decryptString($encryptedPassword)
            : null;
        $encryption = $settings->smtp_encryption ?? null;

        return [
            'transport' => 'smtp',
            'scheme' => match ($encryption) {
                'ssl' => 'smtps',
                'tls' => 'smtp',
                'none' => 'smtp',
                default => null,
            },
            'auto_tls' => $encryption !== 'none',
            'url' => null,
            'host' => $settings->smtp_host,
            'port' => (int) $settings->smtp_port,
            'username' => $settings->smtp_username ?: null,
            'password' => $password,
            'timeout' => 30,
            'local_domain' => parse_url((string) config('app.url'), PHP_URL_HOST),
            'from' => [
                'address' => $settings->from_address,
                'name' => $settings->from_name,
            ],
        ];
    }
}
