<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Certificate;
use App\Models\Domain;
use App\Services\CertificateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CertificateApiTest extends TestCase
{
    use RefreshDatabase;

    protected Domain $domain;
    protected Domain $wildcardDomain;
    protected Certificate $leafCert;
    protected Certificate $wildcardCert;
    protected string $rootPem;
    protected string $interPem;
    protected string $leafPem;
    protected string $leafKeyPem;
    protected string $wildcardPem;
    protected string $wildcardKeyPem;

    protected function setUp(): void
    {
        parent::setUp();

        $service = app(CertificateService::class);

        // Build a synthetic 3-tier chain: Root CA -> Intermediate CA -> Leaf & Wildcard certs
        $root = $service->generateSelfSignedCert([
            'countryName' => 'NL',
            'organizationName' => 'Test Root Org',
            'commonName' => 'Test Root CA',
        ], 365);
        $this->rootPem = $root['certificate'];

        $interCsr = $service->generateCsr([
            'countryName' => 'NL',
            'organizationName' => 'Test Inter Org',
            'commonName' => 'Test Intermediate CA',
        ], []);
        $this->interPem = $service->signCsr($interCsr['csr'], $root['certificate'], $root['private_key'], 180, true);

        $leafCsr = $service->generateCsr([
            'countryName' => 'NL',
            'organizationName' => 'Test Leaf Org',
            'commonName' => 'mail.example.test',
        ], ['mail.example.test', 'autodiscover.example.test']);
        $this->leafPem = $service->signCsr(
            $leafCsr['csr'],
            $this->interPem,
            $interCsr['private_key'],
            90,
            false,
            ['mail.example.test', 'autodiscover.example.test']
        );
        $this->leafKeyPem = $leafCsr['private_key'];

        $wcCsr = $service->generateCsr([
            'countryName' => 'NL',
            'organizationName' => 'Test Wildcard Org',
            'commonName' => '*.example.test',
        ], ['*.example.test', 'example.test']);
        $this->wildcardPem = $service->signCsr(
            $wcCsr['csr'],
            $this->interPem,
            $interCsr['private_key'],
            90,
            false,
            ['*.example.test', 'example.test']
        );
        $this->wildcardKeyPem = $wcCsr['private_key'];

        $rootDomain = Domain::create(['name' => 'Test Root CA', 'is_enabled' => true]);
        $rootCert = $rootDomain->certificates()->create([
            'request_type' => 'manual',
            'status' => 'issued',
            'is_ca' => true,
            'certificate' => $this->rootPem,
            'thumbprint_sha1' => $service->extractThumbprint($this->rootPem, 'sha1'),
            'thumbprint_sha256' => $service->extractThumbprint($this->rootPem, 'sha256'),
        ]);

        $interDomain = Domain::create(['name' => 'Test Intermediate CA', 'is_enabled' => true]);
        $interCert = $interDomain->certificates()->create([
            'request_type' => 'manual',
            'status' => 'issued',
            'is_ca' => true,
            'issuer_certificate_id' => $rootCert->id,
            'certificate' => $this->interPem,
            'thumbprint_sha1' => $service->extractThumbprint($this->interPem, 'sha1'),
            'thumbprint_sha256' => $service->extractThumbprint($this->interPem, 'sha256'),
        ]);

        $this->domain = Domain::create(['name' => 'mail.example.test', 'is_enabled' => true]);
        $this->leafCert = $this->domain->certificates()->create([
            'request_type' => 'manual',
            'status' => 'issued',
            'issuer_certificate_id' => $interCert->id,
            'certificate' => $this->leafPem,
            'private_key' => encrypt($this->leafKeyPem),
            'pfx_password' => encrypt('original-ui-password'),
            'thumbprint_sha1' => $service->extractThumbprint($this->leafPem, 'sha1'),
            'thumbprint_sha256' => $service->extractThumbprint($this->leafPem, 'sha256'),
        ]);

        $this->wildcardDomain = Domain::create(['name' => '*.example.test', 'is_enabled' => true]);
        $this->wildcardCert = $this->wildcardDomain->certificates()->create([
            'request_type' => 'manual',
            'status' => 'issued',
            'issuer_certificate_id' => $interCert->id,
            'certificate' => $this->wildcardPem,
            'private_key' => encrypt($this->wildcardKeyPem),
            'thumbprint_sha1' => $service->extractThumbprint($this->wildcardPem, 'sha1'),
            'thumbprint_sha256' => $service->extractThumbprint($this->wildcardPem, 'sha256'),
        ]);
    }

    protected function createToken(array $domains, array $overrides = []): array
    {
        $secret = ApiToken::generateSecret();
        $token = ApiToken::create(array_merge([
            'name' => 'test-host',
            'token_prefix' => $secret['prefix'],
            'token_hash' => $secret['hash'],
            'allowed_domains' => $domains,
            'is_active' => true,
        ], $overrides));

        return [$token, $secret['plain']];
    }

    public function test_missing_or_invalid_bearer_token_returns_401(): void
    {
        $this->getJson('/api/v1/certs/mail.example.test/metadata')->assertStatus(401);

        $this->withHeader('Authorization', 'Bearer cd_invalidtoken')
            ->getJson('/api/v1/certs/mail.example.test/metadata')
            ->assertStatus(401);
    }

    public function test_revoked_and_expired_tokens_return_401(): void
    {
        [, $revokedPlain] = $this->createToken(['mail.example.test'], ['is_active' => false]);
        $this->withHeader('Authorization', "Bearer {$revokedPlain}")
            ->getJson('/api/v1/certs/mail.example.test/metadata')
            ->assertStatus(401);

        [, $expiredPlain] = $this->createToken(['mail.example.test'], ['expires_at' => now()->subMinute()]);
        $this->withHeader('Authorization', "Bearer {$expiredPlain}")
            ->getJson('/api/v1/certs/mail.example.test/metadata')
            ->assertStatus(401);
    }

    public function test_token_is_strictly_scoped_to_exact_domain_even_for_wildcards(): void
    {
        [, $wcPlain] = $this->createToken(['*.example.test']);

        // Allowed on wildcard.example.test (maps to *.example.test)
        $this->withHeader('Authorization', "Bearer {$wcPlain}")
            ->getJson('/api/v1/certs/wildcard.example.test/metadata')
            ->assertStatus(200)
            ->assertJsonPath('domain', '*.example.test');

        // Denied on exact subdomain mail.example.test
        $this->withHeader('Authorization', "Bearer {$wcPlain}")
            ->getJson('/api/v1/certs/mail.example.test/metadata')
            ->assertStatus(403);
    }

    public function test_metadata_endpoint_returns_expected_fields_and_supports_etag_304(): void
    {
        [$token, $plain] = $this->createToken(['mail.example.test']);

        $res = $this->withHeader('Authorization', "Bearer {$plain}")
            ->getJson('/api/v1/certs/mail.example.test/metadata');

        $res->assertStatus(200);
        $etag = $res->headers->get('ETag');
        $this->assertNotEmpty($etag);

        $data = $res->json();
        $this->assertSame('mail.example.test', $data['domain']);
        $this->assertMatchesRegularExpression('/^[A-F0-9]{40}$/', $data['thumbprint']);
        $this->assertSame(strtoupper($this->leafCert->thumbprint_sha1), $data['thumbprint']);
        $this->assertStringContainsString('CN=mail.example.test', $data['subject']);
        $this->assertStringContainsString('CN=Test Intermediate CA', $data['issuer']);
        $this->assertContains('mail.example.test', $data['sans']);
        $this->assertContains('autodiscover.example.test', $data['sans']);
        $this->assertSame('RSA', $data['key_algorithm']);
        $this->assertSame(4096, $data['key_size']);
        $this->assertArrayNotHasKey('pfx_base64', $data);
        $this->assertArrayNotHasKey('pfx_password', $data);

        // Conditional request returns 304 Not Modified
        $notMod = $this->withHeaders([
            'Authorization' => "Bearer {$plain}",
            'If-None-Match' => $etag,
        ])->getJson('/api/v1/certs/mail.example.test/metadata');

        $notMod->assertStatus(304);
        $this->assertSame($etag, $notMod->headers->get('ETag'));

        $token->refresh();
        $this->assertNotNull($token->last_used_at);
        $this->assertSame('metadata_304', $token->last_action);
    }

    public function test_bundle_endpoint_returns_valid_compatible_pfx_without_root_and_preserves_db_password(): void
    {
        [, $plain] = $this->createToken(['mail.example.test']);

        $res = $this->withHeader('Authorization', "Bearer {$plain}")
            ->getJson('/api/v1/certs/mail.example.test/bundle?format=pfx');

        $res->assertStatus(200);
        $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));

        $data = $res->json();
        $rawPfx = base64_decode($data['pfx_base64'], true);
        $this->assertNotFalse($rawPfx);
        $this->assertSame(hash('sha256', $rawPfx), $data['sha256_pfx']);
        $this->assertNotSame('original-ui-password', $data['pfx_password']);

        // DB pfx_password MUST remain unchanged
        $this->leafCert->refresh();
        $this->assertSame('original-ui-password', decrypt($this->leafCert->pfx_password));

        // Verify OpenSSL can read PFX, confirms 3DES/SHA-1 PBE, contains intermediate, excludes root
        $tmpPfx = tempnam(sys_get_temp_dir(), 'test_pfx_');
        $tmpPass = tempnam(sys_get_temp_dir(), 'test_pw_');
        try {
            file_put_contents($tmpPfx, $rawPfx);
            file_put_contents($tmpPass, $data['pfx_password']);
            chmod($tmpPass, 0600);

            $infoOut = (string) shell_exec('openssl pkcs12 -info -in ' . escapeshellarg($tmpPfx) . ' -passin file:' . escapeshellarg($tmpPass) . ' -noout 2>&1');
            $this->assertStringContainsString('MAC: sha1', $infoOut);
            $this->assertStringContainsString('pbeWithSHA1And3-KeyTripleDES-CBC', $infoOut);

            $parsed = [];
            $this->assertTrue(openssl_pkcs12_read($rawPfx, $parsed, $data['pfx_password']));
            $this->assertCount(1, $parsed['extracerts']);
            $interInfo = openssl_x509_parse($parsed['extracerts'][0]);
            $this->assertSame('Test Intermediate CA', $interInfo['subject']['CN']);
        } finally {
            @unlink($tmpPfx);
            @unlink($tmpPass);
        }

        // Unsupported format returns 400
        $this->withHeader('Authorization', "Bearer {$plain}")
            ->getJson('/api/v1/certs/mail.example.test/bundle?format=pem')
            ->assertStatus(400);
    }

    public function test_disabled_domain_returns_404(): void
    {
        $this->domain->update(['is_enabled' => false]);
        [, $plain] = $this->createToken(['mail.example.test']);

        $this->withHeader('Authorization', "Bearer {$plain}")
            ->getJson('/api/v1/certs/mail.example.test/metadata')
            ->assertStatus(404);
    }

    public function test_cli_token_lifecycle(): void
    {
        $this->artisan('api-token:create', [
            'name' => 'cli-test-host',
            '--domains' => ['mail.example.test'],
            '--expires-days' => 30,
        ])->assertExitCode(0);

        $token = ApiToken::where('name', 'cli-test-host')->first();
        $this->assertNotNull($token);
        $this->assertTrue($token->is_active);
        $this->assertSame(['mail.example.test'], $token->allowed_domains);

        $this->artisan('api-token:list')->assertExitCode(0);

        $this->artisan('api-token:revoke', ['identifier' => 'cli-test-host'])->assertExitCode(0);
        $token->refresh();
        $this->assertFalse($token->is_active);

        $this->artisan('api-token:revoke', ['identifier' => (string) $token->id, '--delete' => true])->assertExitCode(0);
        $this->assertDatabaseMissing('api_tokens', ['id' => $token->id]);
    }
}
