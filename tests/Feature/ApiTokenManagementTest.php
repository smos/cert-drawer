<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Domain;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiTokenManagementTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Domain $domain;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['guid' => null]);
        $this->domain = Domain::create(['name' => 'app.example.test', 'is_enabled' => true]);
    }

    public function test_admin_can_create_edit_rotate_revoke_and_delete_api_token(): void
    {
        // Index page renders
        $this->actingAs($this->admin)
            ->get(route('api-tokens.index'))
            ->assertStatus(200)
            ->assertSee('API Tokens')
            ->assertSee('token-domain-search')
            ->assertSee('Download Script (.ps1)');

        // Script download
        $dl = $this->actingAs($this->admin)->get(route('api-tokens.download-script'));
        $dl->assertStatus(200);
        $dl->assertDownload('Sync-CertDrawerCertificate.ps1');

        // Create
        $createRes = $this->actingAs($this->admin)->post(route('api-tokens.store'), [
            'name' => 'win-iis-01',
            'allowed_domains' => ['app.example.test'],
            'expires_at' => now()->addYear()->format('Y-m-d'),
        ]);

        $createRes->assertRedirect(route('api-tokens.index'));
        $createRes->assertSessionHas('revealed_token');
        $plainFirst = session('revealed_token')['token'];
        $this->assertStringStartsWith('cd_', $plainFirst);

        $token = ApiToken::where('name', 'win-iis-01')->firstOrFail();
        $this->assertSame(hash('sha256', $plainFirst), $token->token_hash);

        // Index page renders with a populated token row and Edit button
        $this->actingAs($this->admin)
            ->get(route('api-tokens.index'))
            ->assertStatus(200)
            ->assertSee('win-iis-01')
            ->assertSee($token->token_prefix);

        // Update
        $this->actingAs($this->admin)->put(route('api-tokens.update', $token), [
            'name' => 'win-iis-01-updated',
            'allowed_domains' => ['app.example.test'],
        ])->assertRedirect(route('api-tokens.index'));

        $token->refresh();
        $this->assertSame('win-iis-01-updated', $token->name);

        // Rotate
        $rotateRes = $this->actingAs($this->admin)
            ->post(route('api-tokens.rotate', $token));
        $rotateRes->assertRedirect(route('api-tokens.index'));
        $plainSecond = session('revealed_token')['token'];
        $this->assertNotSame($plainFirst, $plainSecond);

        $token->refresh();
        $this->assertSame(hash('sha256', $plainSecond), $token->token_hash);

        // Revoke & re-enable
        $this->actingAs($this->admin)->post(route('api-tokens.toggle', $token))
            ->assertRedirect(route('api-tokens.index'));
        $this->assertFalse($token->fresh()->is_active);

        $this->actingAs($this->admin)->post(route('api-tokens.toggle', $token))
            ->assertRedirect(route('api-tokens.index'));
        $this->assertTrue($token->fresh()->is_active);

        // Delete
        $this->actingAs($this->admin)->delete(route('api-tokens.destroy', $token))
            ->assertRedirect(route('api-tokens.index'));
        $this->assertDatabaseMissing('api_tokens', ['id' => $token->id]);
    }
}
