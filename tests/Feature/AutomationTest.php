<?php

namespace Tests\Feature;

use App\Models\Automation;
use App\Models\Domain;
use App\Models\User;
use App\Models\Certificate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithoutMiddleware;
use Tests\TestCase;
use Mockery;
use App\Services\KempService;

class AutomationTest extends TestCase
{
    use RefreshDatabase, WithoutMiddleware;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    public function test_check_certificate_returns_success_even_with_missing_chain()
    {
        $this->withoutExceptionHandling();
        $domain = Domain::create(['name' => 'test.com']);
        
        $validCert = "-----BEGIN CERTIFICATE-----
MIIHczCCBlugAwIBAgIQCK0zMMsdseutzFHFrR9PeTANBgkqhkiG9w0BAQsFADB2
MQswCQYDVQQGEwJOTDEcMBoGA1UEChMTVHJ1c3QgUHJvdmlkZXIgQi5WLjEdMBsG
A1UECxMURG9tYWluIFZhbGlkYXRlZCBTU0wxKjAoBgNVBAMTIVRydXN0IFByb3Zp
ZGVyIEIuVi4gVExTIFJTQSBDQSBHMTAeFw0yNTA1MTIwMDAwMDBaFw0yNjA2MDYy
MzU5NTlaMBwxGjAYBgNVBAMTEWFwcHMuZGVuaGVsZGVyLm5sMIICIjANBgkqhkiG
9w0BAQEFAAOCAg8AMIICCgKCAgEA3hhvkj9CxmtCdlztSlPLuQviXE30dD1cIycN
huwXmEJroqZ2fpNf871PmyoHMFY49pyOUfeaOhiJrqr/f2fWaEz418/JxzuxCS3M
z5Ifqf/9/jYcFzM0RxMZvOCtWXlQNV/7nueGKqHmkVkuvORQiVfKSOk3d9LiBV6G
fXhN9XOgXCi/nQEnbSmvxTT5OOe+WqvlCG4PKl5XpFqzfwAgiySjGzwXpBt2Buqg
FDXhvdGU8yBaqW9e1EgiXiDnppSjUuNYZnud0LjnxR5hfLYYa/+x9EMzUY3496zY
WS6TJ/3+KYA31YS1jq4a27xgaSTUvuL+9pk9Ik4FLQbzhdwvMMpeTgqI89jyFNes
CMQXOurQz7+z/3y0+PM2/KQJQaK6NqPq4paH0FeOUCcxaYbWjTt5y+EkKKyABPzQ
JnyMySjoOefdE77U0SSRQQzOOUmghtLzkJC/gVJWqUeOBARJibb23QZ5IvpsO3aY
AGK4bH0WKodpr/2M6MAa6fFLttaYsnqAvL49E68A6ccgFZc+soFFoUZ5PDhqvwNY
WKumzOWvePT6XzunTXSA5id0R07KndzHJMC/zy3M2wniWEGu+IkSSmTqN6eQeilR
8yPQdTvixEhq4Vxbx8fXNrs77AuPAVztr62NgtkVZ0DvWUIavLOMFE6LaVzBTcBZ
OdlQLt0CAwEAAaOCA1UwggNRMB8GA1UdIwQYMBaAFPVWIh/Zv2tZJFKw4WrNwOFX
Z+noMB0GA1UdDgQWBBQeAAXK3LN6MZMgcgp07nVQQHcjjjAcBgNVHREEFTATghFh
cHBzLmRlbmhlbGRlci5ubDA+BgNVHSAENzA1MDMGBmeBDAECATApMCcGCCsGAQUF
BwIBFhtodHRwOi8vd3d3LmRpZ2ljZXJ0LmNvbS9DUFMwDgYDVR0PAQH/BAQDAgWg
MB0GA1UdJQQWMBQGCCsGAQUFBwMBBggrBgEFBQcDAjBUBgNVHR8ETTBLMEmgR6BF
hkNodHRwOi8vY2RwZC5kaWdpdGFsY2VydHZhbGlkYXRpb24uY29tL1RydXN0UHJv
dmlkZXJCVlRMU1JTQUNBRzEuY3JsMIGaBggrBgEFBQcBAQSBjTCBijA0BggrBgEF
BQcwAYYoaHR0cDovL3N0YXR1c2QuZGlnaXRhbGNlcnR2YWxpZGF0aW9uLmNvbTBS
BggrBgEFBQcwAoZGaHR0cDovL2NhY2VydHMuZGlnaXRhbGNlcnR2YWxpZGF0aW9u
LmNvbS9UcnVzdFByb3ZpZGVyQlZUTFNSU0FDQUcxLmNydDAMBgNVHRMBAf8EAjAA
MIIBfwYKKwYBBAHWeQIEAgSCAW8EggFrAWkAdgAOV5S8866pPjMbLJkHs/eQ35vC
PXEyJd0hqSWsYcVOIQAAAZbDduNiAAAEAwBHMEUCIQCgO7qCRzEhYnn5Q353y2A1
BvWLAphKQXToaGPRZZo9HwIgWuWzRUubEvn94qeEKCRD2gRVcHL6ZpI24CQ+dpiT
ghAAdgBkEcRspBLsp4kcogIuALyrTygH1B41J6vq/tUDyX3N8AAAAZbDduOeAAAE
AwBHMEUCIQC4wYxiCGqp0SVY8NdS39l7Pz7IDobVghhPEDZRGFytxQIgC4fvaZXG
HvZHnrzo2sIV+/mWnW4i4Xnqr4d2/9XqCkUAdwBJnJtp3h187Pw23s2HZKa4W68K
h4AZ0VVS++nrKd34wwAAAZbDduOyAAAEAwBIMEYCIQCi2Nm83lyIF0BjaSOaxMYY
0eq8nn7iU7R3GisJ5jzWrwIhALuJpSRDdNQvraC4jMFozREI5pFwfGecXoxHQ1HO
PM9CMA0GCSqGSIb3DQEBCwUAA4IBAQCoIX17lnYu38goCoEAyKvK/ZeX6Xw5w7sd
L/ulzKcU43ctrDW96NOoLDMJz6XP84mmOGSy1FrPp67lrsSN/xaksFZRuP8AV6KA
cjXXyF4dYuHnK4yHa7T5UZ3kzacPv+KWASSA9yR2lzJSP3aQ5hEJ0nR+exl8R32F
MN/9pE4YtvLWRTcapvmDElIWuuJGypM13x3zh1YFl1R+RTEuAc0cV8BG7qjlGDaP
JY+TkhGutKZux3loX28l/t9FeFTT2WiUz8qm933OuNAkx6eZx+JllDU5XBo2IWgB
LH6wYZxlExtMsrnyDq/FOpGCtOjCnCHxwJY8AY8P/IRAFkBqiEk7
-----END CERTIFICATE-----";

        // Create a certificate with no issuer (incomplete chain)
        $cert = Certificate::create([
            'domain_id' => $domain->id,
            'status' => 'issued',
            'certificate' => $validCert,
            'issuer' => 'Test Issuer',
            'is_ca' => false,
            'request_type' => 'manual',
        ]);

        // Mock KempService to return empty list of certs
        $this->mock(KempService::class, function ($mock) {
            $mock->shouldReceive('listCerts')->andReturn([]);
        });

        $response = $this->postJson(route('automations.check-cert'), [
            'domain_id' => $domain->id,
            'type' => 'kemp',
            'hostname' => 'kemp.test.local',
            'password' => 'secret-key'
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('success', true);
        $response->assertJsonFragment(['cert_name' => "auto_test_com_{$cert->id}"]);
        // Verify it contains the warning about incomplete chain
        $this->assertStringContainsString('incomplete chain', $response->json('message'));
    }

    public function test_test_connection_requires_password()
    {
        $response = $this->postJson(route('automations.test'), [
            'type' => 'kemp',
            'hostname' => 'kemp.test.local',
            // password missing
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['password']);
    }

    public function test_store_paloalto_successfully_without_profiles()
    {
        $domain = Domain::create(['name' => 'palo-test.com']);
        
        $response = $this->post(route('automations.store'), [
            'domain_id' => $domain->id,
            'type' => 'paloalto',
            'hostname' => 'palo.test.local',
            'password' => 'palo-api-key',
            'config' => [
                'profiles_string' => '' // Optional field
            ]
        ]);

        $response->assertRedirect(route('automations.index'));
        $this->assertDatabaseHas('automations', [
            'domain_id' => $domain->id,
            'type' => 'paloalto',
            'hostname' => 'palo.test.local',
        ]);
        
        $automation = Automation::where('domain_id', $domain->id)->where('type', 'paloalto')->first();
        $this->assertEquals('', $automation->config['profiles_string']);
    }

    public function test_kemp_service_deploy_uploads_versioned_cert_and_updates_referring_virtual_services()
    {
        $domain = Domain::create(['name' => 'kemptest.nl']);
        
        // Generate an RSA private key
        $res = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($res, $pkey);

        // Old cert (expired)
        $oldCert = Certificate::create([
            'domain_id' => $domain->id,
            'status' => 'issued',
            'request_type' => 'manual',
            'certificate' => 'dummy-old-cert',
            'private_key' => encrypt($pkey),
            'expiry_date' => now()->subDays(5), // expired
        ]);

        // New cert
        $newCert = Certificate::create([
            'domain_id' => $domain->id,
            'status' => 'issued',
            'request_type' => 'manual',
            'certificate' => 'dummy-new-cert',
            'private_key' => encrypt($pkey),
            'expiry_date' => now()->addDays(90),
        ]);

        $oldCertName = "auto_kemptest_nl_{$oldCert->id}";
        $newCertName = "auto_kemptest_nl_{$newCert->id}";

        \Illuminate\Support\Facades\Http::fake(function ($request) use ($oldCertName, $newCertName) {
            $data = $request->data();
            $cmd = $data['cmd'] ?? '';

            if ($cmd === 'listcert') {
                return \Illuminate\Support\Facades\Http::response([
                    'status' => 'ok',
                    'cert' => [
                        ['name' => $oldCertName],
                    ]
                ], 200);
            }

            if ($cmd === 'addcert') {
                return \Illuminate\Support\Facades\Http::response([
                    'status' => 'ok',
                    'message' => 'Certificate uploaded',
                ], 200);
            }

            if ($cmd === 'listvs') {
                return \Illuminate\Support\Facades\Http::response([
                    'status' => 'ok',
                    'VS' => [
                        [
                            'Index' => 101,
                            'NickName' => 'App Web VS',
                            'CertFile' => $oldCertName, // Referring to old version!
                        ],
                        [
                            'Index' => 102,
                            'NickName' => 'Unrelated VS',
                            'CertFile' => 'other_cert',
                        ]
                    ]
                ], 200);
            }

            if ($cmd === 'modvs') {
                return \Illuminate\Support\Facades\Http::response([
                    'status' => 'ok',
                    'message' => 'VS modified',
                ], 200);
            }

            if ($cmd === 'delcert') {
                return \Illuminate\Support\Facades\Http::response([
                    'status' => 'ok',
                    'message' => 'Cert deleted',
                ], 200);
            }

            return \Illuminate\Support\Facades\Http::response(['status' => 'ok'], 200);
        });

        $automation = Automation::create([
            'domain_id' => $domain->id,
            'type' => 'kemp',
            'hostname' => 'kemp.test.local',
            'password' => 'test-key',
            'config' => ['mode' => 'auto_discovery'],
        ]);

        $service = app(KempService::class);
        $result = $service->deploy($automation, $newCert);

        $this->assertIsArray($result);
        $this->assertEquals($newCertName, $result['cert_name']);
        $this->assertEquals($newCert->id, $result['certificate_id']);
        $this->assertFalse($result['replaced']);
        $this->assertEmpty($result['warnings']);
        $this->assertCount(1, $result['details']['virtual_services']);
        $this->assertEquals(101, $result['details']['virtual_services'][0]['index']);
        $this->assertEquals($newCertName, $result['details']['virtual_services'][0]['new_cert']);

        // Verify addcert was called with new versioned name
        \Illuminate\Support\Facades\Http::assertSent(function ($request) use ($newCertName) {
            return ($request->data()['cmd'] ?? '') === 'addcert' &&
                   ($request->data()['cert'] ?? '') === $newCertName;
        });

        // Verify modvs was called for VS 101 with CertFile = new versioned name
        \Illuminate\Support\Facades\Http::assertSent(function ($request) use ($newCertName) {
            return ($request->data()['cmd'] ?? '') === 'modvs' &&
                   ($request->data()['vs'] ?? null) == 101 &&
                   ($request->data()['CertFile'] ?? '') === $newCertName;
        });

        // Verify modvs was NOT called for unrelated VS 102
        \Illuminate\Support\Facades\Http::assertNotSent(function ($request) {
            return ($request->data()['cmd'] ?? '') === 'modvs' &&
                   ($request->data()['vs'] ?? null) == 102;
        });
    }

    public function test_kemp_service_check_status_identifies_outdated_virtual_services()
    {
        $domain = Domain::create(['name' => 'statuskemp.nl']);
        $res = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($res, $pkey);

        $cert = Certificate::create([
            'domain_id' => $domain->id,
            'status' => 'issued',
            'request_type' => 'manual',
            'certificate' => 'dummy-cert',
            'private_key' => encrypt($pkey),
            'expiry_date' => now()->addDays(90),
            'thumbprint_sha256' => 'thumb123',
        ]);

        $expectedCertName = "auto_statuskemp_nl_{$cert->id}";

        $automation = Automation::create([
            'domain_id' => $domain->id,
            'type' => 'kemp',
            'hostname' => 'kemp.test.local',
            'password' => 'test-key',
            'config' => ['mode' => 'auto_discovery'],
        ]);

        \Illuminate\Support\Facades\Http::fake(function ($request) use ($expectedCertName) {
            $cmd = $request->data()['cmd'] ?? '';
            if ($cmd === 'readcert') {
                return \Illuminate\Support\Facades\Http::response([
                    'status' => 'ok',
                    'certificate' => 'dummy-cert'
                ], 200);
            }
            if ($cmd === 'listvs') {
                return \Illuminate\Support\Facades\Http::response([
                    'status' => 'ok',
                    'VS' => [
                        [
                            'Index' => 201,
                            'NickName' => 'Outdated VS',
                            'CertFile' => 'auto_statuskemp_nl_old', // Older version
                        ],
                        [
                            'Index' => 202,
                            'NickName' => 'Updated VS',
                            'CertFile' => $expectedCertName, // Matches new cert
                        ]
                    ]
                ], 200);
            }
            return \Illuminate\Support\Facades\Http::response(['status' => 'ok'], 200);
        });

        $service = app(KempService::class);
        $status = $service->checkStatus($automation, $cert);

        $this->assertTrue($status['exists_on_device']);
        $this->assertTrue($status['needs_update']); // Because VS 201 is outdated
        $this->assertCount(2, $status['details']['virtual_services']);
        $this->assertFalse($status['details']['virtual_services'][0]['up_to_date']);
        $this->assertTrue($status['details']['virtual_services'][1]['up_to_date']);
    }

    public function test_kemp_service_cleanup_does_not_delete_currently_deploying_or_latest_cert_even_if_expired()
    {
        $domain = Domain::create(['name' => 'expiredtest.nl']);
        $res = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($res, $pkey);

        // Certificate is expired in local DB
        $cert = Certificate::create([
            'domain_id' => $domain->id,
            'status' => 'issued',
            'request_type' => 'manual',
            'certificate' => 'dummy-cert',
            'private_key' => encrypt($pkey),
            'expiry_date' => now()->subDays(10), // expired!
            'thumbprint_sha256' => 'thumb123',
        ]);

        $certName = "auto_expiredtest_nl_{$cert->id}";

        $automation = Automation::create([
            'domain_id' => $domain->id,
            'type' => 'kemp',
            'hostname' => 'kemp.test.local',
            'password' => 'test-key',
            'config' => ['mode' => 'auto_discovery'],
        ]);

        \Illuminate\Support\Facades\Http::fake(function ($request) use ($certName) {
            $cmd = $request->data()['cmd'] ?? '';
            if ($cmd === 'listcert') {
                return \Illuminate\Support\Facades\Http::response([
                    'status' => 'ok',
                    'cert' => [
                        ['name' => $certName],
                    ]
                ], 200);
            }
            if ($cmd === 'addcert') {
                return \Illuminate\Support\Facades\Http::response(['status' => 'ok'], 200);
            }
            if ($cmd === 'listvs') {
                // No virtual services bound
                return \Illuminate\Support\Facades\Http::response(['status' => 'ok', 'VS' => []], 200);
            }
            if ($cmd === 'delcert') {
                return \Illuminate\Support\Facades\Http::response(['status' => 'ok'], 200);
            }
            return \Illuminate\Support\Facades\Http::response(['status' => 'ok'], 200);
        });

        $service = app(KempService::class);
        $service->deploy($automation, $cert);

        // Ensure delcert was NOT called for this cert
        \Illuminate\Support\Facades\Http::assertNotSent(function ($request) use ($certName) {
            return ($request->data()['cmd'] ?? '') === 'delcert' &&
                   ($request->data()['cert'] ?? '') === $certName;
        });
    }

    public function test_palo_alto_lazy_removal_retains_unexpired_certificates_in_inbound_inspection_rules()
    {
        $domain = Domain::create(['name' => 'palotest.nl']);

        $res = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($res, $pkey);

        // Expired older certificate
        $certExpired = Certificate::create([
            'domain_id' => $domain->id,
            'status' => 'issued',
            'request_type' => 'manual',
            'certificate' => 'cert-expired',
            'private_key' => encrypt($pkey),
            'expiry_date' => now()->subDays(5),
            'thumbprint_sha256' => 'thumb_expired',
        ]);
        $expiredCertName = "auto_palotest_nl_{$certExpired->id}";

        // Valid, unexpired older certificate (e.g. from previous cycle, valid for 20 more days)
        $certValid = Certificate::create([
            'domain_id' => $domain->id,
            'status' => 'issued',
            'request_type' => 'manual',
            'certificate' => 'cert-valid',
            'private_key' => encrypt($pkey),
            'expiry_date' => now()->addDays(20),
            'thumbprint_sha256' => 'thumb_valid',
        ]);
        $validCertName = "auto_palotest_nl_{$certValid->id}";

        // New certificate being deployed
        $certNew = Certificate::create([
            'domain_id' => $domain->id,
            'status' => 'issued',
            'request_type' => 'manual',
            'certificate' => 'cert-new',
            'private_key' => encrypt($pkey),
            'expiry_date' => now()->addDays(90),
            'thumbprint_sha256' => 'thumb_new',
        ]);
        $newCertName = "auto_palotest_nl_{$certNew->id}";

        $automation = Automation::create([
            'domain_id' => $domain->id,
            'type' => 'paloalto',
            'hostname' => 'pa.test.local',
            'password' => 'test-pan-key',
            'config' => [
                'profiles_string' => '',
            ],
        ]);

        \Illuminate\Support\Facades\Http::fake(function ($request) use ($expiredCertName, $validCertName, $newCertName) {
            $url = urldecode($request->url());

            // 1. Keypair import
            if (str_contains($url, 'type=import') && str_contains($url, 'category=keypair')) {
                return \Illuminate\Support\Facades\Http::response('<response status="success"><result><msg>Uploaded</msg></result></response>', 200);
            }

            // 2. Fetch decryption rules
            if (str_contains($url, 'action=get') && str_contains($url, 'rulebase/decryption/rules')) {
                $xml = <<<XML
<response status="success">
    <result>
        <rules>
            <entry name="Inbound-Rule-1">
                <type>
                    <ssl-inbound-inspection>
                        <certificates>
                            <member>{$expiredCertName}</member>
                            <member>{$validCertName}</member>
                        </certificates>
                    </ssl-inbound-inspection>
                </type>
            </entry>
        </rules>
    </result>
</response>
XML;
                return \Illuminate\Support\Facades\Http::response($xml, 200);
            }

            // 3. Get specific certificate info
            if (str_contains($url, 'action=get') && str_contains($url, 'shared/certificate/entry')) {
                return \Illuminate\Support\Facades\Http::response('<response status="success"><result><entry><not_valid_after>unknown</not_valid_after></entry></result></response>', 200);
            }

            // 4. List shared certificates
            if (str_contains($url, 'action=get') && str_contains($url, 'shared/certificate')) {
                $xml = <<<XML
<response status="success">
    <result>
        <certificate>
            <entry name="{$expiredCertName}"><common_name>palotest.nl</common_name><not_valid_after>Jan 01 2026</not_valid_after></entry>
            <entry name="{$validCertName}"><common_name>palotest.nl</common_name><not_valid_after>Dec 31 2026</not_valid_after></entry>
            <entry name="{$newCertName}"><common_name>palotest.nl</common_name><not_valid_after>Dec 31 2027</not_valid_after></entry>
        </certificate>
    </result>
</response>
XML;
                return \Illuminate\Support\Facades\Http::response($xml, 200);
            }

            // 5. Rule updates / member sets
            if (str_contains($url, 'action=set')) {
                return \Illuminate\Support\Facades\Http::response('<response status="success"/>', 200);
            }

            // 6. Delete member or cert
            if (str_contains($url, 'action=delete')) {
                return \Illuminate\Support\Facades\Http::response('<response status="success"/>', 200);
            }

            // 7. Commit
            if (str_contains($url, 'type=commit')) {
                return \Illuminate\Support\Facades\Http::response('<response status="success"><result><msg>Commit succeeded</msg></result></response>', 200);
            }

            return \Illuminate\Support\Facades\Http::response('<response status="success"/>', 200);
        });

        $service = app(\App\Services\PaloAltoService::class);
        $service->deploy($automation, $certNew);

        // Assert that the NEW cert was added to the rule
        \Illuminate\Support\Facades\Http::assertSent(function ($request) use ($newCertName) {
            $decodedUrl = urldecode($request->url());
            return str_contains($decodedUrl, 'action=set') &&
                   str_contains($decodedUrl, 'ssl-inbound-inspection/certificates') &&
                   str_contains($decodedUrl, "<member>{$newCertName}</member>");
        });

        // Assert that the EXPIRED cert was deleted from the rule
        \Illuminate\Support\Facades\Http::assertSent(function ($request) use ($expiredCertName) {
            $decodedUrl = urldecode($request->url());
            return str_contains($decodedUrl, 'action=delete') &&
                   str_contains($decodedUrl, "member[text()='{$expiredCertName}']");
        });

        // Assert that the VALID unexpired cert was NOT deleted from the rule (lazy removal allows overlap)
        \Illuminate\Support\Facades\Http::assertNotSent(function ($request) use ($validCertName) {
            $decodedUrl = urldecode($request->url());
            return str_contains($decodedUrl, 'action=delete') &&
                   str_contains($decodedUrl, "member[text()='{$validCertName}']");
        });

        // Assert that the EXPIRED cert was deleted from shared certs
        \Illuminate\Support\Facades\Http::assertSent(function ($request) use ($expiredCertName) {
            $decodedUrl = urldecode($request->url());
            return str_contains($decodedUrl, 'action=delete') &&
                   str_contains($decodedUrl, "entry[@name='{$expiredCertName}']");
        });

        // Assert that the VALID unexpired cert was NOT deleted from shared certs
        \Illuminate\Support\Facades\Http::assertNotSent(function ($request) use ($validCertName) {
            $decodedUrl = urldecode($request->url());
            return str_contains($decodedUrl, 'action=delete') &&
                   str_contains($decodedUrl, "entry[@name='{$validCertName}']");
        });

        // Assert that the NEW cert was NOT deleted from shared certs
        \Illuminate\Support\Facades\Http::assertNotSent(function ($request) use ($newCertName) {
            $decodedUrl = urldecode($request->url());
            return str_contains($decodedUrl, 'action=delete') &&
                   str_contains($decodedUrl, "entry[@name='{$newCertName}']");
        });

        // Assert that commit was called twice (Piece 1 after cert import, Piece 2 after profile & rule updates)
        $commitCount = collect(\Illuminate\Support\Facades\Http::recorded())
            ->filter(fn($pair) => str_contains(urldecode($pair[0]->url()), 'type=commit'))
            ->count();
        $this->assertEquals(2, $commitCount);
    }

    public function test_palo_alto_auto_detects_and_updates_ssl_tls_service_profiles()
    {
        $domain = Domain::create(['name' => 'paloprofile.nl']);

        $res = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($res, $pkey);

        $oldCert = Certificate::create([
            'domain_id' => $domain->id,
            'status' => 'issued',
            'request_type' => 'manual',
            'certificate' => 'cert-old',
            'private_key' => encrypt($pkey),
            'expiry_date' => now()->subDays(10), // expired
            'thumbprint_sha256' => 'thumb_old',
        ]);
        $oldCertName = "auto_paloprofile_nl_{$oldCert->id}";

        $newCert = Certificate::create([
            'domain_id' => $domain->id,
            'status' => 'issued',
            'request_type' => 'manual',
            'certificate' => 'cert-new',
            'private_key' => encrypt($pkey),
            'expiry_date' => now()->addDays(90),
            'thumbprint_sha256' => 'thumb_new',
        ]);
        $newCertName = "auto_paloprofile_nl_{$newCert->id}";

        // Automation has NO profiles_string configured - relying entirely on auto-discovery!
        $automation = Automation::create([
            'domain_id' => $domain->id,
            'type' => 'paloalto',
            'hostname' => 'pa.test.local',
            'password' => 'test-pan-key',
            'config' => [
                'profiles_string' => '',
            ],
        ]);

        \Illuminate\Support\Facades\Http::fake(function ($request) use ($oldCertName, $newCertName) {
            $url = urldecode($request->url());

            // 1. Keypair import
            if (str_contains($url, 'type=import') && str_contains($url, 'category=keypair')) {
                return \Illuminate\Support\Facades\Http::response('<response status="success"><result><msg>Uploaded</msg></result></response>', 200);
            }

            // 2. Commit
            if (str_contains($url, 'type=commit')) {
                return \Illuminate\Support\Facades\Http::response('<response status="success"><result><msg>Commit succeeded</msg></result></response>', 200);
            }

            // 3. Shared SSL/TLS Service Profiles
            if (str_contains($url, 'action=get') && str_contains($url, '/config/shared/ssl-tls-service-profile')) {
                $xml = <<<XML
<response status="success">
    <result>
        <ssl-tls-service-profile>
            <entry name="Shared-VPN-Profile">
                <certificate>{$oldCertName}</certificate>
            </entry>
        </ssl-tls-service-profile>
    </result>
</response>
XML;
                return \Illuminate\Support\Facades\Http::response($xml, 200);
            }

            // 4. VSYS1 SSL/TLS Service Profiles
            if (str_contains($url, 'action=get') && str_contains($url, '/vsys/entry[@name=\'vsys1\']/ssl-tls-service-profile')) {
                $xml = <<<XML
<response status="success">
    <result>
        <ssl-tls-service-profile>
            <entry name="VSYS1-Portal-Profile">
                <certificate>{$oldCertName}</certificate>
            </entry>
            <entry name="Unrelated-Profile">
                <certificate>other_domain_cert</certificate>
            </entry>
        </ssl-tls-service-profile>
    </result>
</response>
XML;
                return \Illuminate\Support\Facades\Http::response($xml, 200);
            }

            // 5. Decryption rules
            if (str_contains($url, 'action=get') && str_contains($url, 'rulebase/decryption/rules')) {
                return \Illuminate\Support\Facades\Http::response('<response status="success"><result><rules/></result></response>', 200);
            }

            // 6. List shared certs
            if (str_contains($url, 'action=get') && str_contains($url, '/config/shared/certificate')) {
                $xml = <<<XML
<response status="success">
    <result>
        <certificate>
            <entry name="{$oldCertName}"><common_name>paloprofile.nl</common_name><not_valid_after>Jan 01 2026</not_valid_after></entry>
            <entry name="{$newCertName}"><common_name>paloprofile.nl</common_name><not_valid_after>Dec 31 2027</not_valid_after></entry>
        </certificate>
    </result>
</response>
XML;
                return \Illuminate\Support\Facades\Http::response($xml, 200);
            }

            // 7. Profile sets & deletes
            if (str_contains($url, 'action=set') || str_contains($url, 'action=delete')) {
                return \Illuminate\Support\Facades\Http::response('<response status="success"/>', 200);
            }

            return \Illuminate\Support\Facades\Http::response('<response status="success"/>', 200);
        });

        $service = app(\App\Services\PaloAltoService::class);

        // 1. Verify checkStatus auto-discovers profiles
        $status = $service->checkStatus($automation, $newCert);
        $this->assertTrue($status['needs_update']);
        $this->assertArrayHasKey('Shared-VPN-Profile', $status['details']['profiles']);
        $this->assertArrayHasKey('VSYS1-Portal-Profile', $status['details']['profiles']);
        $this->assertArrayNotHasKey('Unrelated-Profile', $status['details']['profiles']);
        $this->assertFalse($status['details']['profiles']['Shared-VPN-Profile']['up_to_date']);
        $this->assertFalse($status['details']['profiles']['VSYS1-Portal-Profile']['up_to_date']);

        // 2. Deploy: auto-discovers and replaces both profiles
        $result = $service->deploy($automation, $newCert);

        $this->assertIsArray($result);
        $this->assertEquals($newCertName, $result['cert_name']);
        $this->assertCount(2, $result['details']['commit_jobs']);
        $this->assertCount(2, $result['details']['profiles_updated']);
        $updatedNames = array_column($result['details']['profiles_updated'], 'name');
        $this->assertContains('Shared-VPN-Profile', $updatedNames);
        $this->assertContains('VSYS1-Portal-Profile', $updatedNames);
        $this->assertNotContains('Unrelated-Profile', $updatedNames);

        // Assert Shared-VPN-Profile was updated to new cert
        \Illuminate\Support\Facades\Http::assertSent(function ($request) use ($newCertName) {
            $decodedUrl = urldecode($request->url());
            return str_contains($decodedUrl, 'action=set') &&
                   str_contains($decodedUrl, "ssl-tls-service-profile/entry[@name='Shared-VPN-Profile']/certificate") &&
                   str_contains($decodedUrl, "<certificate>{$newCertName}</certificate>");
        });

        // Assert VSYS1-Portal-Profile was updated to new cert
        \Illuminate\Support\Facades\Http::assertSent(function ($request) use ($newCertName) {
            $decodedUrl = urldecode($request->url());
            return str_contains($decodedUrl, 'action=set') &&
                   str_contains($decodedUrl, "ssl-tls-service-profile/entry[@name='VSYS1-Portal-Profile']/certificate") &&
                   str_contains($decodedUrl, "<certificate>{$newCertName}</certificate>");
        });

        // Assert Unrelated-Profile was NOT updated
        \Illuminate\Support\Facades\Http::assertNotSent(function ($request) {
            $decodedUrl = urldecode($request->url());
            return str_contains($decodedUrl, 'Unrelated-Profile');
        });

        // Assert that commit was called twice (Piece 1 and Piece 2)
        $commitCount = collect(\Illuminate\Support\Facades\Http::recorded())
            ->filter(fn($pair) => str_contains(urldecode($pair[0]->url()), 'type=commit'))
            ->count();
        $this->assertEquals(2, $commitCount);
    }

    public function test_palo_alto_cleanup_skips_deleting_expired_certificate_if_still_referenced_by_profile()
    {
        $domain = Domain::create(['name' => 'safeguard.nl']);

        $res = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($res, $pkey);

        $expiredCert = Certificate::create([
            'domain_id' => $domain->id,
            'status' => 'issued',
            'request_type' => 'manual',
            'certificate' => 'cert-expired',
            'private_key' => encrypt($pkey),
            'expiry_date' => now()->subDays(10), // expired
            'thumbprint_sha256' => 'thumb_exp',
        ]);
        $expiredCertName = "auto_safeguard_nl_{$expiredCert->id}";

        $automation = Automation::create([
            'domain_id' => $domain->id,
            'type' => 'paloalto',
            'hostname' => 'pa.test.local',
            'password' => 'test-pan-key',
            'config' => [
                'profiles_string' => '',
            ],
        ]);

        \Illuminate\Support\Facades\Http::fake(function ($request) use ($expiredCertName) {
            $url = urldecode($request->url());

            // List shared certs
            if (str_contains($url, 'action=get') && str_contains($url, '/config/shared/certificate')) {
                $xml = <<<XML
<response status="success">
    <result>
        <certificate>
            <entry name="{$expiredCertName}"><common_name>safeguard.nl</common_name><not_valid_after>Jan 01 2026</not_valid_after></entry>
        </certificate>
    </result>
</response>
XML;
                return \Illuminate\Support\Facades\Http::response($xml, 200);
            }

            // Shared profiles: GlobalProtect365 is STILL referencing the expired cert
            if (str_contains($url, 'action=get') && str_contains($url, '/config/shared/ssl-tls-service-profile')) {
                $xml = <<<XML
<response status="success">
    <result>
        <ssl-tls-service-profile>
            <entry name="GlobalProtect365">
                <certificate>{$expiredCertName}</certificate>
            </entry>
        </ssl-tls-service-profile>
    </result>
</response>
XML;
                return \Illuminate\Support\Facades\Http::response($xml, 200);
            }

            // VSYS1 profiles
            if (str_contains($url, 'action=get') && str_contains($url, 'ssl-tls-service-profile')) {
                return \Illuminate\Support\Facades\Http::response('<response status="success"><result/></response>', 200);
            }

            return \Illuminate\Support\Facades\Http::response('<response status="success"/>', 200);
        });

        $service = app(\App\Services\PaloAltoService::class);
        $deleted = $service->cleanupExpiredCerts($automation, 'safeguard.nl');

        // Assert 0 deleted because it is still actively referenced by GlobalProtect365
        $this->assertEquals(0, $deleted);

        // Assert no delete request was sent to strip the certificate from GlobalProtect365
        \Illuminate\Support\Facades\Http::assertNotSent(function ($request) {
            $decodedUrl = urldecode($request->url());
            return str_contains($decodedUrl, 'action=delete') &&
                   str_contains($decodedUrl, 'GlobalProtect365');
        });

        // Assert no delete request was sent to delete the certificate object
        \Illuminate\Support\Facades\Http::assertNotSent(function ($request) use ($expiredCertName) {
            $decodedUrl = urldecode($request->url());
            return str_contains($decodedUrl, 'action=delete') &&
                   str_contains($decodedUrl, "entry[@name='{$expiredCertName}']");
        });
    }

    public function test_fortigate_deploy_returns_structured_details_and_handles_existing_cert()
    {
        $domain = Domain::create(['name' => 'fgtest.nl']);
        $res = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($res, $pkey);

        $cert = Certificate::create([
            'domain_id' => $domain->id,
            'status' => 'issued',
            'request_type' => 'manual',
            'certificate' => 'dummy-cert',
            'private_key' => encrypt($pkey),
            'serial_number' => 'aa:bb:cc',
            'expiry_date' => now()->addDays(90),
        ]);
        $certName = "auto_fgtest_nl_{$cert->id}";

        $automation = Automation::create([
            'domain_id' => $domain->id,
            'type' => 'fortigate',
            'hostname' => 'fg.test.local',
            'password' => 'test-token',
            'config' => [
                'port' => 443,
                'roles' => ['vpn_ssl' => true, 'web_ui' => true],
            ],
        ]);

        // Mock PFX generation so dummy cert doesn't fail openssl_pkcs12_export
        $certServiceMock = Mockery::mock(\App\Services\CertificateService::class);
        $certServiceMock->shouldReceive('generatePfx')->andReturn('fake-pfx');
        $this->app->instance(\App\Services\CertificateService::class, $certServiceMock);

        \Illuminate\Support\Facades\Http::fake(function ($request) {
            $url = $request->url();
            if (str_contains($url, '/local/import')) {
                return \Illuminate\Support\Facades\Http::response(['error' => -328, 'message' => 'exists'], 500);
            }
            if (str_contains($url, '/cmdb/certificate/local/')) {
                return \Illuminate\Support\Facades\Http::response([
                    'results' => [['name' => 'existing_fg_cert', 'serial' => 'aa:bb:cc']],
                ], 200);
            }
            return \Illuminate\Support\Facades\Http::response(['status' => 'success'], 200);
        });

        $service = app(\App\Services\FortigateService::class);
        $result = $service->deploy($automation, $cert);

        $this->assertIsArray($result);
        $this->assertTrue($result['already_existed']);
        $this->assertEquals('existing_fg_cert', $result['cert_name']);
        $this->assertEquals($cert->id, $result['certificate_id']);
        $this->assertEquals([
            'vpn_ssl' => 'existing_fg_cert',
            'web_ui' => 'existing_fg_cert',
        ], $result['details']['roles_updated']);
    }

    public function test_manual_run_persists_deploy_details_in_automation_and_audit_logs()
    {
        $domain = Domain::create(['name' => 'runlog.nl']);
        $cert = Certificate::create([
            'domain_id' => $domain->id,
            'status' => 'issued',
            'request_type' => 'manual',
            'certificate' => 'dummy-cert',
            'private_key' => encrypt('dummy-key'),
            'expiry_date' => now()->addDays(90),
        ]);

        $automation = Automation::create([
            'domain_id' => $domain->id,
            'type' => 'kemp',
            'hostname' => 'kemp.runlog.local',
            'password' => 'test-key',
            'config' => ['mode' => 'auto_discovery'],
        ]);

        $expectedDetails = [
            'cert_name' => "auto_runlog_nl_{$cert->id}",
            'certificate_id' => $cert->id,
            'replaced' => true,
            'warnings' => ['Minor cleanup warning'],
            'details' => [
                'virtual_services' => [
                    ['index' => 7, 'name' => 'HTTPS', 'previous_cert' => 'auto_runlog_nl_1', 'new_cert' => "auto_runlog_nl_{$cert->id}"],
                ],
                'cleaned_up_certs' => 1,
            ],
        ];

        $kempMock = Mockery::mock(KempService::class);
        $kempMock->shouldReceive('deploy')->once()->andReturn($expectedDetails);
        $this->app->instance(KempService::class, $kempMock);

        $response = app(\App\Http\Controllers\AutomationController::class)->run($automation);
        $this->assertTrue($response->isRedirection());

        $autoLog = $automation->logs()->latest()->first();
        $this->assertNotNull($autoLog);
        $this->assertEquals('success', $autoLog->status);
        $this->assertStringContainsString('Minor cleanup warning', $autoLog->message);
        $this->assertEquals($expectedDetails, $autoLog->details);

        $auditLog = \App\Models\AuditLog::where('action', 'automation_run')->latest()->first();
        $this->assertNotNull($auditLog);
        $this->assertEquals($expectedDetails, $auditLog->metadata['details']);
        $this->assertEquals(['Minor cleanup warning'], $auditLog->metadata['warnings']);
    }

    public function test_hostname_validation_rejects_credentials_and_urls()
    {
        $domain = Domain::create(['name' => 'valtest.nl']);

        $this->postJson(route('automations.test'), [
            'type' => 'paloalto',
            'hostname' => 'user@denhelder.nl',
            'password' => 'secret',
        ])->assertStatus(422)->assertJsonValidationErrors(['hostname']);

        $this->postJson(route('automations.check-cert'), [
            'domain_id' => $domain->id,
            'type' => 'paloalto',
            'hostname' => 'https://example.com/path',
            'password' => 'secret',
        ])->assertStatus(422)->assertJsonValidationErrors(['hostname']);

        $this->postJson(route('automations.store'), [
            'domain_id' => $domain->id,
            'type' => 'paloalto',
            'hostname' => 'user@denhelder.nl',
            'password' => 'secret',
            'config' => ['profiles_string' => ''],
        ])->assertStatus(422)->assertJsonValidationErrors(['hostname']);

        // Valid host:port must still be accepted
        $this->post(route('automations.store'), [
            'domain_id' => $domain->id,
            'type' => 'paloalto',
            'hostname' => 'fw.test.local:8443',
            'password' => 'secret',
            'config' => ['profiles_string' => ''],
        ])->assertRedirect(route('automations.index'));
    }

    public function test_palo_alto_deploy_surfaces_nested_result_msg_error()
    {
        $domain = Domain::create(['name' => 'panerr.nl']);
        $cert = Certificate::create([
            'domain_id' => $domain->id,
            'status' => 'issued',
            'request_type' => 'manual',
            'certificate' => 'dummy-cert',
            'private_key' => encrypt('dummy-key'),
            'expiry_date' => now()->addDays(90),
        ]);

        $automation = Automation::create([
            'domain_id' => $domain->id,
            'type' => 'paloalto',
            'hostname' => 'pa.err.local',
            'password' => 'test-key',
            'config' => ['profiles_string' => ''],
        ]);

        \Illuminate\Support\Facades\Http::fake([
            'https://pa.err.local/*' => \Illuminate\Support\Facades\Http::response(
                "<response status = 'error' code = '403'><result><msg>API Error: Type [import] not authorized for user role.</msg></result></response>",
                200
            ),
        ]);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('API Error: Type [import] not authorized for user role.');

        app(\App\Services\PaloAltoService::class)->deploy($automation, $cert);
    }

    public function test_palo_alto_test_connection_flags_missing_import_and_op_permissions()
    {
        \Illuminate\Support\Facades\Http::fake(function ($request) {
            $url = urldecode($request->url());

            if (str_contains($url, 'type=config') && str_contains($url, '/config/shared/certificate')) {
                return \Illuminate\Support\Facades\Http::response(
                    '<response status="success"><result><certificate><entry name="c1"><common_name>a.nl</common_name><not_valid_after>Dec 31 2027</not_valid_after></entry></certificate></result></response>',
                    200
                );
            }

            if (str_contains($url, 'type=import')) {
                return \Illuminate\Support\Facades\Http::response(
                    "<response status = 'error' code = '403'><result><msg>API Error: Type [import] not authorized for user role.</msg></result></response>",
                    403
                );
            }

            if (str_contains($url, 'type=op')) {
                return \Illuminate\Support\Facades\Http::response(
                    "<response status = 'error' code = '403'><result><msg>API Error: Type [op] not authorized for user role.</msg></result></response>",
                    403
                );
            }

            return \Illuminate\Support\Facades\Http::response('<response status="success"/>', 200);
        });

        $response = $this->postJson(route('automations.test'), [
            'type' => 'paloalto',
            'hostname' => 'pa.perm.local',
            'password' => 'test-key',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('count', 1)
            ->assertJsonPath('permissions.config.ok', true)
            ->assertJsonPath('permissions.import.ok', false)
            ->assertJsonPath('permissions.op.ok', false)
            ->assertJsonPath('permissions.commit.ok', null);

        $warnings = $response->json('warnings');
        $this->assertCount(2, $warnings);
        $this->assertStringContainsString('Import', $warnings[0]);
        $this->assertStringContainsString('Operational Requests', $warnings[1]);
    }

    public function test_kemp_test_connection_flags_missing_permissions()
    {
        \Illuminate\Support\Facades\Http::fake(function ($request) {
            $cmd = $request->data()['cmd'] ?? '';

            if ($cmd === 'listcert') {
                return \Illuminate\Support\Facades\Http::response([
                    'status' => 'ok',
                    'cert' => [['name' => 'cert_one']],
                ], 200);
            }

            if ($cmd === 'listvs') {
                return \Illuminate\Support\Facades\Http::response([
                    'status' => 'fail',
                    'error' => 'Not authorized for listvs',
                ], 403);
            }

            if ($cmd === 'readcert') {
                return \Illuminate\Support\Facades\Http::response([
                    'status' => 'ok',
                    'certificate' => '-----BEGIN CERTIFICATE-----...',
                ], 200);
            }

            return \Illuminate\Support\Facades\Http::response(['status' => 'ok'], 200);
        });

        $response = $this->postJson(route('automations.test'), [
            'type' => 'kemp',
            'hostname' => 'kemp.perm.local',
            'password' => 'test-key',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('count', 1)
            ->assertJsonPath('permissions.listcert.ok', true)
            ->assertJsonPath('permissions.readcert.ok', true)
            ->assertJsonPath('permissions.listvs.ok', false)
            ->assertJsonPath('permissions.write.ok', null);

        $this->assertCount(1, $response->json('warnings'));
        $this->assertStringContainsString('listvs', $response->json('warnings')[0]);
    }

    public function test_fortigate_test_connection_flags_missing_permissions()
    {
        \Illuminate\Support\Facades\Http::fake(function ($request) {
            $url = $request->url();

            if (str_contains($url, 'cmdb/certificate/local')) {
                return \Illuminate\Support\Facades\Http::response([
                    'results' => [['name' => 'fg_cert_1']],
                ], 200);
            }

            if (str_contains($url, 'cmdb/vpn.ssl/settings')) {
                return \Illuminate\Support\Facades\Http::response([
                    'results' => ['servercert' => 'fg_cert_1'],
                ], 200);
            }

            if (str_contains($url, 'cmdb/system/global')) {
                return \Illuminate\Support\Facades\Http::response([
                    'message' => 'Permission denied',
                ], 403);
            }

            return \Illuminate\Support\Facades\Http::response([], 200);
        });

        $response = $this->postJson(route('automations.test'), [
            'type' => 'fortigate',
            'hostname' => 'fg.perm.local:8443',
            'password' => 'test-token',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('count', 1)
            ->assertJsonPath('permissions.certs_read.ok', true)
            ->assertJsonPath('permissions.vpn_ssl_read.ok', true)
            ->assertJsonPath('permissions.web_ui_read.ok', false)
            ->assertJsonPath('permissions.write.ok', null);

        $this->assertCount(1, $response->json('warnings'));
        $this->assertStringContainsString('System Global', $response->json('warnings')[0]);
    }
}
