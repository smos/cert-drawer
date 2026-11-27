<?php

namespace Tests\Feature;

use App\Models\Certificate;
use App\Models\Domain;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CertificateDownloadTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Domain $domain;
    protected Certificate $cert;
    protected string $certPem;
    protected string $keyPem;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['guid' => null]);

        $this->domain = Domain::create([
            'name' => 'download-test.example.com',
            'is_enabled' => true,
        ]);

        $privkey = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $csr = openssl_csr_new(['commonName' => 'download-test.example.com'], $privkey);
        $sscert = openssl_csr_sign($csr, null, $privkey, 365);
        $certPem = '';
        $keyPem = '';
        openssl_x509_export($sscert, $certPem);
        openssl_pkey_export($privkey, $keyPem);
        $this->certPem = $certPem;
        $this->keyPem = $keyPem;

        $this->cert = $this->domain->certificates()->create([
            'request_type' => 'manual',
            'status' => 'issued',
            'certificate' => $this->certPem,
            'private_key' => encrypt($this->keyPem),
        ]);
    }

    public function test_pfx_download_requires_post(): void
    {
        $response = $this->actingAs($this->user)->get("/certificates/{$this->cert->id}/pfx");
        $response->assertStatus(405);
    }

    public function test_pfx_download_requires_password(): void
    {
        $response = $this->actingAs($this->user)->post("/certificates/{$this->cert->id}/pfx", []);
        $response->assertStatus(400);
        $response->assertJson(['error' => 'Password required']);
    }

    public function test_initial_pfx_generation_succeeds_and_sets_password(): void
    {
        $this->assertNull($this->cert->pfx_password);

        $response = $this->actingAs($this->user)->post("/certificates/{$this->cert->id}/pfx", [
            'password' => 'secret123',
        ]);

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/x-pkcs12');
        $this->cert->refresh();
        $this->assertNotNull($this->cert->pfx_password);
        $this->assertSame('secret123', decrypt($this->cert->pfx_password));
    }

    public function test_pfx_download_with_wrong_password_returns_403_error(): void
    {
        // Set existing PFX password
        $this->cert->update(['pfx_password' => encrypt('secret123')]);

        $response = $this->actingAs($this->user)->post("/certificates/{$this->cert->id}/pfx", [
            'password' => 'wrong-password',
        ]);

        $response->assertStatus(403);
        $response->assertJson(['error' => 'Invalid PFX password.']);
    }

    public function test_pfx_download_with_correct_password_returns_pfx(): void
    {
        $this->cert->update(['pfx_password' => encrypt('secret123')]);

        $response = $this->actingAs($this->user)->post("/certificates/{$this->cert->id}/pfx", [
            'password' => 'secret123',
        ]);

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/x-pkcs12');
    }

    public function test_legacy_pfx_download_with_wrong_password_returns_403_error(): void
    {
        $this->cert->update(['pfx_password' => encrypt('secret123')]);

        $response = $this->actingAs($this->user)->post("/certificates/{$this->cert->id}/legacy-pfx", [
            'password' => 'wrong-password',
        ]);

        $response->assertStatus(403);
        $response->assertJson(['error' => 'Invalid PFX password.']);
    }

    public function test_key_download_with_wrong_password_returns_403_error(): void
    {
        $this->cert->update(['pfx_password' => encrypt('secret123')]);

        $response = $this->actingAs($this->user)->post("/certificates/{$this->cert->id}/download/key", [
            'password' => 'wrong-password',
        ]);

        $response->assertStatus(403);
        $response->assertJson(['error' => 'Invalid PFX password.']);
    }

    public function test_key_download_with_correct_password_returns_key(): void
    {
        $this->cert->update(['pfx_password' => encrypt('secret123')]);

        $response = $this->actingAs($this->user)->post("/certificates/{$this->cert->id}/download/key", [
            'password' => 'secret123',
        ]);

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/x-pem-file');
        $this->assertStringContainsString('BEGIN PRIVATE KEY', $response->getContent());
    }

    public function test_pfx_download_without_private_key_returns_400(): void
    {
        $this->cert->update([
            'private_key' => null,
            'pfx_password' => null,
        ]);

        $response = $this->actingAs($this->user)->post("/certificates/{$this->cert->id}/pfx", [
            'password' => 'secret123',
        ]);

        $response->assertStatus(400);
        $response->assertJson(['error' => 'No private key available for this certificate.']);
    }

    public function test_wildcard_downloads_use_wildcard_prefix_in_filename(): void
    {
        $wildcardDomain = Domain::create([
            'name' => '*.wildcard-domain.com',
            'is_enabled' => true,
        ]);

        $wildcardCert = $wildcardDomain->certificates()->create([
            'request_type' => 'manual',
            'status' => 'issued',
            'certificate' => $this->certPem,
            'private_key' => encrypt($this->keyPem),
            'csr' => '-----BEGIN CERTIFICATE REQUEST-----...',
            'pfx_password' => encrypt('secret123'),
        ]);

        // PFX
        $res = $this->actingAs($this->user)->post("/certificates/{$wildcardCert->id}/pfx", ['password' => 'secret123']);
        $res->assertStatus(200);
        $res->assertHeader('Content-Disposition', 'attachment; filename="wildcard.wildcard-domain.com_' . $wildcardCert->id . '.pfx"');

        // Legacy PFX
        $res = $this->actingAs($this->user)->post("/certificates/{$wildcardCert->id}/legacy-pfx", ['password' => 'secret123']);
        $res->assertStatus(200);
        $res->assertHeader('Content-Disposition', 'attachment; filename="wildcard.wildcard-domain.com_' . $wildcardCert->id . '-legacy.pfx"');

        // Cert
        $res = $this->actingAs($this->user)->get("/certificates/{$wildcardCert->id}/download/cert");
        $res->assertStatus(200);
        $res->assertHeader('Content-Disposition', 'attachment; filename="wildcard.wildcard-domain.com_' . $wildcardCert->id . '.cer"');

        // Chain
        $res = $this->actingAs($this->user)->get("/certificates/{$wildcardCert->id}/download/chain");
        $res->assertStatus(200);
        $res->assertHeader('Content-Disposition', 'attachment; filename="wildcard.wildcard-domain.com_' . $wildcardCert->id . '-chain.pem"');

        // CSR
        $res = $this->actingAs($this->user)->get("/certificates/{$wildcardCert->id}/download/csr");
        $res->assertStatus(200);
        $res->assertHeader('Content-Disposition', 'attachment; filename="wildcard.wildcard-domain.com_' . $wildcardCert->id . '.csr"');

        // Key
        $res = $this->actingAs($this->user)->post("/certificates/{$wildcardCert->id}/download/key", ['password' => 'secret123']);
        $res->assertStatus(200);
        $res->assertHeader('Content-Disposition', 'attachment; filename="wildcard.wildcard-domain.com_' . $wildcardCert->id . '.key"');
    }
}
