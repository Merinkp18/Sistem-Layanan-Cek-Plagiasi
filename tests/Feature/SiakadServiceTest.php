<?php

namespace Tests\Feature;

use App\Services\SiakadInvalidCredentialsException;
use App\Services\SiakadInvalidResponseException;
use App\Services\SiakadService;
use App\Services\SiakadUnavailableException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SiakadServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('services.siakad.base_url', 'https://portal.example.test');
        Config::set('services.siakad.timeout', 10);
    }

    public function test_login_posts_urlencoded_credentials_and_accepts_the_documented_token_path(): void
    {
        Http::fake([
            'portal.example.test/api/v2/portal/login' => Http::response([
                'data' => [
                    'username' => 'nim-test',
                    'nama' => 'Pengguna Portal',
                    'role' => 'dosen',
                    'token' => 'portal-token-test',
                ],
            ]),
        ]);

        $login = app(SiakadService::class)->login('nim-test', 'password-test');

        $this->assertSame('portal-token-test', $login['token']);
        $this->assertSame('data.token', $login['token_path']);
        $this->assertSame([
            'data' => [
                'username' => 'string',
                'nama' => 'string',
                'role' => 'string',
                'token' => '[nilai rahasia disembunyikan]',
            ],
        ], $login['response_shape']);
        Http::assertSent(fn ($request): bool => $request->method() === 'POST'
            && $request->url() === 'https://portal.example.test/api/v2/portal/login'
            && $request->header('Accept') === ['application/json']
            && $request->data() === [
                'username' => 'nim-test',
                'password' => 'password-test',
            ]);
    }

    public function test_login_also_accepts_token_at_the_top_level(): void
    {
        Http::fake([
            'portal.example.test/api/v2/portal/login' => Http::response(['token' => 'top-level-token']),
        ]);

        $login = app(SiakadService::class)->login('nim-test', 'password-test');

        $this->assertSame('top-level-token', $login['token']);
        $this->assertSame('token', $login['token_path']);
    }

    public function test_invalid_credentials_and_unexpected_login_payload_are_distinguished(): void
    {
        Http::fake([
            'portal.example.test/api/v2/portal/login' => Http::sequence()
                ->push(['message' => 'Tidak cocok'], 401)
                ->push(['data' => ['access_token' => 'unrecognized']], 200),
        ]);

        try {
            app(SiakadService::class)->login('nim-test', 'password-test');
            $this->fail('Login ditolak seharusnya menghasilkan exception kredensial.');
        } catch (SiakadInvalidCredentialsException) {
            $this->assertTrue(true);
        }

        try {
            app(SiakadService::class)->login('nim-test', 'password-test');
            $this->fail('Payload tanpa token seharusnya menghasilkan exception format.');
        } catch (SiakadInvalidResponseException) {
            $this->assertTrue(true);
        }
    }

    public function test_profile_request_uses_the_bearer_token_and_logout_uses_portal_endpoint(): void
    {
        Http::fake([
            'portal.example.test/api/v2/profil' => Http::response(['profile' => ['nama' => 'Pengguna']]),
            'portal.example.test/api/v2/logout' => Http::response(['message' => 'Berhasil']),
        ]);

        $service = app(SiakadService::class);
        $this->assertSame(['profile' => ['nama' => 'Pengguna']], $service->profil('private-token'));
        $service->logout('private-token');

        Http::assertSent(fn ($request): bool => $request->method() === 'GET'
            && $request->url() === 'https://portal.example.test/api/v2/profil'
            && $request->hasHeader('Authorization', 'Bearer private-token')
            && $request->hasHeader('Accept', 'application/json'));
        Http::assertSent(fn ($request): bool => $request->method() === 'POST'
            && $request->url() === 'https://portal.example.test/api/v2/logout'
            && $request->hasHeader('Authorization', 'Bearer private-token'));
    }

    public function test_connection_error_is_converted_to_a_safe_portal_exception(): void
    {
        Http::fake(fn () => throw new ConnectionException('secret network detail'));

        try {
            app(SiakadService::class)->login('nim-test', 'password-test');
            $this->fail('Gangguan koneksi seharusnya menghasilkan exception layanan.');
        } catch (SiakadUnavailableException $exception) {
            $this->assertSame('Portal tidak dapat dihubungi.', $exception->getMessage());
            $this->assertStringNotContainsString('secret network detail', $exception->getMessage());
        }
    }

    public function test_ssl_connection_error_is_reported_without_exposing_raw_details(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 60: SSL certificate problem: private path'));

        try {
            app(SiakadService::class)->login('nim-test', 'password-test');
            $this->fail('Gangguan sertifikat seharusnya menghasilkan exception layanan.');
        } catch (SiakadUnavailableException $exception) {
            $this->assertStringContainsString('sertifikat SSL', $exception->getMessage());
            $this->assertStringNotContainsString('private path', $exception->getMessage());
        }
    }

    public function test_connection_timeout_identifies_network_connection_failure(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 28: Connection timed out after 10000 milliseconds'));

        try {
            app(SiakadService::class)->login('nim-test', 'password-test');
            $this->fail('Timeout koneksi seharusnya menghasilkan exception layanan.');
        } catch (SiakadUnavailableException $exception) {
            $this->assertStringContainsString('tidak berhasil dibuat', $exception->getMessage());
        }
    }

    public function test_response_timeout_identifies_unresponsive_bridge_api(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out after 30000 milliseconds'));

        try {
            app(SiakadService::class)->login('nim-test', 'password-test');
            $this->fail('Timeout respons seharusnya menghasilkan exception layanan.');
        } catch (SiakadUnavailableException $exception) {
            $this->assertStringContainsString('tidak memberi respons', $exception->getMessage());
        }
    }

    public function test_server_error_includes_the_http_status_for_diagnostics(): void
    {
        Http::fake([
            'portal.example.test/api/v2/portal/login' => Http::response([], 503),
        ]);

        try {
            app(SiakadService::class)->login('nim-test', 'password-test');
            $this->fail('Gangguan server seharusnya menghasilkan exception layanan.');
        } catch (SiakadUnavailableException $exception) {
            $this->assertSame('Bridge API sedang tidak tersedia (HTTP 503).', $exception->getMessage());
        }
    }
}
