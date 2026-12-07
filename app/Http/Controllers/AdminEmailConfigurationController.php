<?php

namespace App\Http\Controllers;

use App\Services\ConfiguredEmailService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminEmailConfigurationController extends Controller
{
    public function index(Request $request, ConfiguredEmailService $emails): View
    {
        abort_unless($request->session()->get('actor_role') === 'admin', 403);

        return view('admin.email-configuration', [
            'adminName' => $request->session()->get('actor_name', 'Admin'),
            'pendingSubmissions' => DB::table('form_pengajuan')->where('status', 'menunggu')->count(),
            'settings' => $emails->settings(),
            'templates' => $emails->templateDefinitions(),
            'failedEmails' => DB::table('email_outbox')
                ->where('status', 'failed')
                ->orderByDesc('updated_at')
                ->limit(10)
                ->get(['template_key', 'recipient', 'failure_message', 'updated_at']),
        ]);
    }

    public function saveSettings(Request $request, ConfiguredEmailService $emails): RedirectResponse
    {
        abort_unless($request->session()->get('actor_role') === 'admin', 403);

        $validated = $request->validate([
            'smtp_host' => ['required', 'string', 'max:255'],
            'smtp_port' => ['required', 'integer', 'between:1,65535'],
            'smtp_encryption' => ['required', Rule::in(['tls', 'ssl', 'none'])],
            'smtp_username' => ['nullable', 'string', 'max:255'],
            'smtp_password' => ['nullable', 'string', 'max:1000'],
            'from_address' => ['required', 'email', 'max:255'],
            'from_name' => ['required', 'string', 'max:255'],
        ]);
        $emails->saveSettings($validated);

        try {
            Artisan::call('queue:restart');
        } catch (\Throwable $exception) {
            Log::warning('Konfigurasi SMTP tersimpan, tetapi sinyal restart queue worker gagal dikirim.', [
                'exception' => $emails->redactCredentials($exception->getMessage()),
            ]);

            return back()->with('email_warning', 'Pengaturan tersimpan dan worker akan membaca konfigurasi terbaru pada email berikutnya. Restart worker manual jika masih memakai konfigurasi lama.');
        }

        return back()->with('status', 'Pengaturan SMTP berhasil disimpan. Worker queue telah diminta untuk restart dengan aman.');
    }

    public function sendTest(Request $request, ConfiguredEmailService $emails): RedirectResponse
    {
        abort_unless($request->session()->get('actor_role') === 'admin', 403);
        $validated = $request->validate([
            'recipient' => ['required', 'email', 'max:255'],
        ]);

        try {
            $emails->sendImmediately(
                $validated['recipient'],
                'Tes Pengiriman Email SILACEK',
                "Ini adalah email pengujian konfigurasi SMTP SILACEK.\n\nJika Anda menerima pesan ini, pengiriman email berhasil.\n\nSalam,\n".($emails->settings()['from_name'] ?: 'SILACEK')
            );
        } catch (\Throwable $exception) {
            $safeMessage = $emails->redactCredentials($exception->getMessage());
            Log::warning('Tes pengiriman email SILACEK gagal.', [
                'recipient' => $validated['recipient'],
                'exception' => $safeMessage,
            ]);

            return back()->withInput()->with('email_test_error', 'Email tes gagal dikirim. Periksa host, port, enkripsi, dan kredensial SMTP; detail teknis telah dicatat di log.');
        }

        return back()->with('email_test_status', 'Email tes berhasil dikirim ke '.$validated['recipient'].'.');
    }

    public function saveTemplate(Request $request, ConfiguredEmailService $emails, string $template): RedirectResponse
    {
        abort_unless($request->session()->get('actor_role') === 'admin', 403);
        $definitions = $emails->templateDefinitions();
        abort_unless(isset($definitions[$template]), 404);

        $validated = $request->validate([
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:10000'],
        ]);

        $body = $emails->bodyFromEditor($validated['body']);
        foreach ($definitions[$template]['required'] as $variable) {
            if (! str_contains($body, '{{'.$variable.'}}')) {
                return back()->withErrors([
                    'template_body' => 'Isi pesan masih harus memuat informasi dinamis yang diperlukan oleh template.',
                ])->withInput()->with('editing_template', $template);
            }
        }
        if (in_array($template, ['result', 'result_replacement', 'result_repair_status'], true)
            && (substr_count($body, '{{tautan_website}}') !== 1
                || preg_match('/(?:(?:https?|ftp|mailto|tel):|www\.)/i', $body) === 1)) {
            return back()->withErrors([
                'template_body' => 'Template hasil hanya boleh memuat satu tautan website SILACEK.',
            ])->withInput()->with('editing_template', $template);
        }

        $emails->saveTemplate($template, $validated['subject'], $body);

        return back()->with('status', 'Template '.$definitions[$template]['name'].' berhasil diperbarui.');
    }
}
