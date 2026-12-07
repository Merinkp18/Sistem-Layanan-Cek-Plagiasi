<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class SiakadService
{
    private ?string $loginTokenPath = null;

    public function login(string $username, string $password): array
    {
        try {
            $response = $this->request()
                ->asForm()
                ->post($this->url('/api/v2/portal/login'), [
                    'username' => $username,
                    'password' => $password,
                ]);
        } catch (ConnectionException $exception) {
            throw new SiakadUnavailableException($this->connectionFailureMessage($exception));
        }

        if (in_array($response->status(), [401, 403, 422], true)) {
            throw new SiakadInvalidCredentialsException('Kredensial Portal tidak valid.');
        }

        $payload = $this->successfulPayload($response);
        $token = data_get($payload, 'data.token');
        $this->loginTokenPath = 'data.token';

        if (! is_string($token) || $token === '') {
            $token = data_get($payload, 'token');
            $this->loginTokenPath = 'token';
        }

        if (! is_string($token) || $token === '') {
            throw new SiakadInvalidResponseException('Respons login Portal tidak memuat token yang valid.');
        }

        return [
            'token' => $token,
            'token_path' => $this->loginTokenPath,
            'response' => $payload,
            'response_shape' => $this->responseShape($payload),
        ];
    }

    public function profil(string $token): array
    {
        try {
            $response = $this->request()
                ->withToken($token)
                ->get($this->url('/api/v2/profil'));
        } catch (ConnectionException $exception) {
            throw new SiakadUnavailableException($this->connectionFailureMessage($exception));
        }

        return $this->successfulPayload($response);
    }

    public function logout(string $token): void
    {
        try {
            $response = $this->request()
                ->withToken($token)
                ->post($this->url('/api/v2/logout'));
        } catch (ConnectionException $exception) {
            throw new SiakadUnavailableException($this->connectionFailureMessage($exception));
        }

        if (! $response->successful()) {
            $this->throwForServerFailure($response);

            throw new SiakadInvalidResponseException('Portal menolak permintaan logout.');
        }
    }

    private function request(): PendingRequest
    {
        return Http::acceptJson()->timeout((int) config('services.siakad.timeout', 10));
    }

    private function url(string $path): string
    {
        $baseUrl = rtrim((string) config('services.siakad.base_url'), '/');

        if ($baseUrl === '' || filter_var($baseUrl, FILTER_VALIDATE_URL) === false) {
            throw new SiakadUnavailableException('Alamat Portal belum dikonfigurasi.');
        }

        return $baseUrl.$path;
    }

    private function successfulPayload(Response $response): array
    {
        if (! $response->successful()) {
            $this->throwForServerFailure($response);

            throw new SiakadInvalidResponseException('Respons Portal tidak sesuai format.');
        }

        $payload = $response->json();
        if (! is_array($payload)) {
            throw new SiakadInvalidResponseException('Respons Portal tidak sesuai format.');
        }

        return $payload;
    }

    private function throwForServerFailure(Response $response): void
    {
        if ($response->serverError() || $response->status() === 429) {
            throw new SiakadUnavailableException('Bridge API sedang tidak tersedia (HTTP '.$response->status().').');
        }
    }

    private function connectionFailureMessage(ConnectionException $exception): string
    {
        $message = strtolower($exception->getMessage());

        if (str_contains($message, 'ssl certificate') || str_contains($message, 'certificate verify failed') || str_contains($message, 'curl error 60')) {
            return 'Koneksi HTTPS gagal memverifikasi sertifikat SSL. Periksa CA bundle pada konfigurasi PHP/XAMPP.';
        }

        if (str_contains($message, 'connection timed out') || str_contains($message, 'failed to connect')) {
            return 'Koneksi ke server Bridge API tidak berhasil dibuat sebelum batas waktu. Periksa firewall, VPN, proxy, atau jaringan lokal.';
        }

        if (str_contains($message, 'operation timed out') || str_contains($message, 'curl error 28') || str_contains($message, 'timeout was reached') || str_contains($message, 'timed out')) {
            return 'Server Bridge API tidak memberi respons sebelum batas waktu. Coba lagi nanti atau hubungi pengelola Bridge API.';
        }

        if (str_contains($message, 'could not resolve') || str_contains($message, 'name or service not known') || str_contains($message, 'curl error 6')) {
            return 'Nama host Bridge API tidak dapat ditemukan. Periksa DNS dan PORTAL_BASE_URL.';
        }

        if (str_contains($message, 'connection refused') || str_contains($message, 'curl error 7')) {
            return 'Koneksi ke Bridge API ditolak. Periksa jaringan, firewall, atau layanan Portal.';
        }

        return 'Koneksi ke Bridge API gagal. Periksa jaringan dan konfigurasi PHP/XAMPP.';
    }

    private function responseShape(mixed $payload, ?string $key = null): mixed
    {
        if ($key !== null && preg_match('/password|token|secret|authorization/i', $key) === 1) {
            return '[nilai rahasia disembunyikan]';
        }

        if (! is_array($payload)) {
            return get_debug_type($payload);
        }

        if (array_is_list($payload)) {
            return $payload === [] ? [] : [$this->responseShape($payload[0])];
        }

        $shape = [];
        foreach ($payload as $childKey => $childValue) {
            $shape[(string) $childKey] = $this->responseShape($childValue, (string) $childKey);
        }

        return $shape;
    }
}
