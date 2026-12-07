<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Automation;
use App\Models\AutomationLog;
use App\Models\CertHealthLog;
use App\Models\Certificate;
use App\Models\Domain;
use App\Models\EntraApp;
use App\Models\EntraAppSecret;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardListTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 10, 0, 0));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_dashboard_defaults_to_dense_list_with_date_weekday_and_long_names()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $expiry = Carbon::create(2026, 12, 18, 23, 59, 59); // Friday, 18 Dec 2026
        $longName = 'very-long-application-subdomain-name.internal-services.denhelder.nl';

        $domain = Domain::create(['name' => $longName, 'is_enabled' => true]);
        Certificate::create([
            'domain_id' => $domain->id,
            'status' => 'issued',
            'request_type' => 'manual',
            'expiry_date' => $expiry,
            'issuer' => 'CN=Test CA',
        ]);

        $response = $this->get('/');
        $response->assertStatus(200);
        $response->assertSee($longName);
        $response->assertSee('18 Dec 2026');
        $response->assertSee('Friday');
        $response->assertSee('Manual');
        $response->assertSee('in 17 days');
        $response->assertSee('dense-table');
        $response->assertDontSee('<div class="calendar-grid">', false);
    }

    public function test_dashboard_displays_acme_planned_renewal_actions()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Setting::updateOrCreate(['key' => 'acme_renewal_days'], ['value' => '15']);

        // 1. Scheduled in 5 days (expires in 20 days - 15 day threshold = 5 days)
        $dScheduled = Domain::create(['name' => 'scheduled.example.nl', 'is_enabled' => true]);
        Certificate::create([
            'domain_id' => $dScheduled->id,
            'status' => 'issued',
            'request_type' => 'acme',
            'expiry_date' => Carbon::now()->addDays(20),
        ]);

        // 2. Tomorrow (expires in 16 days - 15 = 1 day)
        $dTomorrow = Domain::create(['name' => 'tomorrow.example.nl', 'is_enabled' => true]);
        Certificate::create([
            'domain_id' => $dTomorrow->id,
            'status' => 'issued',
            'request_type' => 'acme',
            'expiry_date' => Carbon::now()->addDays(16),
        ]);

        // 3. Today (expires in 15 days - 15 = 0 days)
        $dToday = Domain::create(['name' => 'today.example.nl', 'is_enabled' => true]);
        Certificate::create([
            'domain_id' => $dToday->id,
            'status' => 'issued',
            'request_type' => 'acme',
            'expiry_date' => Carbon::now()->addDays(15),
        ]);

        // 4. Renewal due (expires in 5 days, threshold already passed)
        $dDue = Domain::create(['name' => 'due.example.nl', 'is_enabled' => true]);
        Certificate::create([
            'domain_id' => $dDue->id,
            'status' => 'issued',
            'request_type' => 'acme',
            'expiry_date' => Carbon::now()->addDays(5),
        ]);

        // 5. Paused (domain disabled)
        $dPaused = Domain::create(['name' => 'paused.example.nl', 'is_enabled' => false]);
        Certificate::create([
            'domain_id' => $dPaused->id,
            'status' => 'issued',
            'request_type' => 'acme',
            'expiry_date' => Carbon::now()->addDays(25),
        ]);

        // 6. Superseded older unarchived ACME cert
        $dSuperseded = Domain::create(['name' => 'superseded.example.nl', 'is_enabled' => true]);
        Certificate::create([
            'domain_id' => $dSuperseded->id,
            'status' => 'issued',
            'request_type' => 'acme',
            'expiry_date' => Carbon::now()->addDays(10),
        ]);
        Certificate::create([
            'domain_id' => $dSuperseded->id,
            'status' => 'issued',
            'request_type' => 'acme',
            'expiry_date' => Carbon::now()->addDays(85),
        ]);

        // 7. Expired earlier this week (Monday Nov 30, 2026)
        $dExpired = Domain::create(['name' => 'expired.example.nl', 'is_enabled' => true]);
        Certificate::create([
            'domain_id' => $dExpired->id,
            'status' => 'issued',
            'request_type' => 'acme',
            'expiry_date' => Carbon::now()->subDay(),
        ]);

        $response = $this->get('/');
        $response->assertStatus(200);
        $response->assertSee('ACME in 5 days');
        $response->assertSee('ACME tomorrow');
        $response->assertSee('ACME today');
        $response->assertSee('ACME renewal due');
        $response->assertSee('ACME paused (domain disabled)');
        $response->assertSee('ACME (superseded)');
        $response->assertSee('Expired (ACME overdue)');
    }

    public function test_dashboard_filters_by_timeframe_type_and_supports_calendar_toggle()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $dShort = Domain::create(['name' => 'short-acme.test', 'is_enabled' => true]);
        Certificate::create([
            'domain_id' => $dShort->id,
            'status' => 'issued',
            'request_type' => 'acme',
            'expiry_date' => Carbon::now()->addDays(10),
        ]);

        $dMid = Domain::create(['name' => 'mid-manual.test', 'is_enabled' => true]);
        Certificate::create([
            'domain_id' => $dMid->id,
            'status' => 'issued',
            'request_type' => 'manual',
            'expiry_date' => Carbon::now()->addDays(45),
        ]);

        $dLong = Domain::create(['name' => 'long-adcs.test', 'is_enabled' => true]);
        Certificate::create([
            'domain_id' => $dLong->id,
            'status' => 'issued',
            'request_type' => 'adcs',
            'expiry_date' => Carbon::now()->addDays(120),
        ]);

        $app = EntraApp::create([
            'app_id' => 'app-123',
            'object_id' => 'obj-123',
            'display_name' => 'My Entra App',
            'type' => 'app_registration',
            'is_enabled' => true,
        ]);
        EntraAppSecret::create([
            'entra_app_id' => $app->id,
            'display_name' => 'Client Secret',
            'key_id' => 'key-1',
            'type' => 'secret',
            'end_date' => Carbon::now()->addDays(12),
        ]);

        // Default 30 days sees short-acme and Entra, not 45d manual or 120d ADCS
        $response = $this->get('/');
        $response->assertStatus(200);
        $response->assertSee('short-acme.test');
        $response->assertSee('My Entra App');
        $response->assertDontSee('mid-manual.test');
        $response->assertDontSee('long-adcs.test');

        // 60 days sees 45d manual too
        $response = $this->get('/?days=60');
        $response->assertStatus(200);
        $response->assertSee('mid-manual.test');
        $response->assertDontSee('long-adcs.test');

        // 180 days sees long-adcs too
        $response = $this->get('/?days=180');
        $response->assertStatus(200);
        $response->assertSee('long-adcs.test');
        $response->assertSee('ADCS');

        // Type filter: acme only
        $response = $this->get('/?type=acme');
        $response->assertStatus(200);
        $response->assertSee('short-acme.test');
        $response->assertDontSee('My Entra App');

        // Type filter: entra only
        $response = $this->get('/?type=entra');
        $response->assertStatus(200);
        $response->assertSee('My Entra App');
        $response->assertDontSee('short-acme.test');

        // Calendar view toggle still works
        $response = $this->get('/?view=calendar');
        $response->assertStatus(200);
        $response->assertSee('<div class="calendar-grid">', false);
        $response->assertSee('short-acme.test');
    }

    public function test_dashboard_list_sorts_chronologically_and_handles_same_day_expiry()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $dLater = Domain::create(['name' => 'later.test', 'is_enabled' => true]);
        Certificate::create([
            'domain_id' => $dLater->id,
            'status' => 'issued',
            'request_type' => 'manual',
            'expiry_date' => Carbon::now()->addDays(10),
        ]);

        $dTodayFuture = Domain::create(['name' => 'today-tonight.test', 'is_enabled' => true]);
        Certificate::create([
            'domain_id' => $dTodayFuture->id,
            'status' => 'issued',
            'request_type' => 'manual',
            'expiry_date' => Carbon::now()->setTime(23, 59, 0),
        ]);

        $response = $this->get('/');
        $response->assertStatus(200);
        $response->assertSeeInOrder(['today-tonight.test', 'later.test']);
        $response->assertSee('Today (23:59)');
    }

    public function test_dashboard_shows_recent_activity_rows_for_fingerprints_renewals_automations_and_status()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $domain = Domain::create(['name' => 'app.example.nl', 'is_enabled' => true]);

        // 1. Fingerprint change across two IPs at the same minute (should deduplicate to 1 row)
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 9, 0, 0));
        CertHealthLog::create([
            'domain_id' => $domain->id,
            'check_type' => 'external',
            'ip_address' => '192.0.2.10',
            'ip_version' => 'v4',
            'thumbprint_sha256' => 'aaaa1111bbbb2222cccc3333dddd4444eeee5555ffff66667777888899990000',
        ]);
        CertHealthLog::create([
            'domain_id' => $domain->id,
            'check_type' => 'external',
            'ip_address' => '192.0.2.11',
            'ip_version' => 'v4',
            'thumbprint_sha256' => 'aaaa1111bbbb2222cccc3333dddd4444eeee5555ffff66667777888899990000',
        ]);

        Carbon::setTestNow(Carbon::create(2026, 12, 1, 9, 15, 0));
        CertHealthLog::create([
            'domain_id' => $domain->id,
            'check_type' => 'external',
            'ip_address' => '192.0.2.10',
            'ip_version' => 'v4',
            'thumbprint_sha256' => '9999888877776666555544443333222211110000ffffeeddccbbaa9988776655',
        ]);
        CertHealthLog::create([
            'domain_id' => $domain->id,
            'check_type' => 'external',
            'ip_address' => '192.0.2.11',
            'ip_version' => 'v4',
            'thumbprint_sha256' => '9999888877776666555544443333222211110000ffffeeddccbbaa9988776655',
        ]);

        // 2. Certificate renewed
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 9, 30, 0));
        AuditLog::log('acme_auto_renewal_success', 'Successfully auto-renewed ACME (DV) certificate for domain: app.example.nl');

        // 3. Automation ran against target
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 9, 45, 0));
        $automation = Automation::create([
            'domain_id' => $domain->id,
            'type' => 'kemp',
            'hostname' => 'lb01.example.nl',
            'username' => 'admin',
            'password' => 'secret',
            'config' => [],
            'is_active' => true,
        ]);
        AutomationLog::create([
            'automation_id' => $automation->id,
            'status' => 'success',
            'message' => 'Auto-renewal deployment successful',
        ]);

        // 4. Generic status update
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 9, 55, 0));
        AuditLog::log('domain_toggle_status', 'Domain app.example.nl was enabled');

        Carbon::setTestNow(Carbon::create(2026, 12, 1, 10, 0, 0));

        $response = $this->get('/');
        $response->assertStatus(200);
        $response->assertSee('Recent Activity & Status Updates', false);
        $response->assertSee('New fingerprint for app.example.nl');
        $response->assertSee('aaaa1111 → 99998888');
        $response->assertSee('Certificate app.example.nl auto-renewed');
        $response->assertSee('Automation for app.example.nl ran against lb01.example.nl');
        $response->assertSee('Domain app.example.nl was enabled');
        $response->assertSee('09:55');
        $response->assertSee('Success');
        $response->assertSee('Updated');

        // Verify chronological descending order (newest first)
        $response->assertSeeInOrder([
            'Domain app.example.nl was enabled',
            'Automation for app.example.nl ran against lb01.example.nl',
            'Certificate app.example.nl auto-renewed',
            'New fingerprint for app.example.nl',
        ]);
    }

    public function test_dashboard_recent_activity_caps_at_ten_rows_and_excludes_login_noise()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        AuditLog::log('login', 'User logged in');

        for ($i = 1; $i <= 12; $i++) {
            Carbon::setTestNow(Carbon::create(2026, 12, 1, 8, $i, 0));
            AuditLog::log('domain_create', "Added new domain: dom{$i}.test");
        }

        Carbon::setTestNow(Carbon::create(2026, 12, 1, 10, 0, 0));

        $response = $this->get('/');
        $response->assertStatus(200);
        $response->assertDontSee('User logged in');
        $response->assertSee('dom12.test');
        $response->assertSee('dom3.test');
        $response->assertDontSee('Added new domain: dom2.test');
        $response->assertDontSee('Added new domain: dom1.test');
    }
}
