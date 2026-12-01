<?php

namespace Tests\Feature;

use App\Livewire\Settings\PatrolReaders;
use App\Models\Guard;
use App\Models\Site;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class PatrolReaderSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_register_rename_and_control_a_reader_token(): void
    {
        $this->seed();
        $admin = User::where('email', 'admin@demo.test')->firstOrFail();
        app()->instance('currentTenant', $admin->tenant);
        setPermissionsTeamId($admin->tenant_id);

        $site = Site::where('tenant_id', $admin->tenant_id)->firstOrFail();

        $screen = Livewire::actingAs($admin)->test(PatrolReaders::class)
            ->call('openForm')
            ->set('form.name', 'Gate reader')
            ->set('form.reader_number', '00025020567')
            ->set('form.client_account_id', (string) $site->client_account_id)
            ->set('form.site_id', (string) $site->id)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Gate reader');

        $reader = DB::table('jwm_devices')->where('reader_number', '00025020567')->firstOrFail();

        $this->assertEquals($site->id, $reader->site_id);
        $this->assertEquals($site->client_account_id, $reader->client_account_id);

        $screen->call('edit', $reader->id)
            ->assertSet('form.site_id', (string) $site->id)
            ->set('form.client_account_id', '')
            ->assertSet('form.site_id', '')
            ->set('form.name', 'Main gate reader')
            ->set('form.reader_number', '999')
            ->call('save')
            ->assertSee('Main gate reader');
        $this->assertDatabaseHas('jwm_devices', ['id' => $reader->id, 'reader_number' => '00025020567', 'client_account_id' => null, 'site_id' => null]);

        $screen->call('rotateToken', $reader->id)->assertSee('New gateway token');
        $oldTokenId = DB::table('jwm_devices')->where('id', $reader->id)->value('bridge_token_id');

        $screen->call('rotateToken', $reader->id)->assertSee('New gateway token');
        $newTokenId = DB::table('jwm_devices')->where('id', $reader->id)->value('bridge_token_id');
        $this->assertNotEquals($oldTokenId, $newTokenId);
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $oldTokenId]);

        $screen->call('setActive', $reader->id, false)->assertDontSee('New gateway token');
        $this->assertDatabaseHas('jwm_devices', ['id' => $reader->id, 'is_active' => false]);
        $screen->set('search', '020567')
            ->set('readerStatus', 'active')
            ->assertDontSee('Main gate reader')
            ->assertSee('No readers match these filters.')
            ->set('readerStatus', 'inactive')
            ->assertSee('Main gate reader')
            ->set('search', 'Main gate')
            ->assertSee('Main gate reader')
            ->call('clearFilters')
            ->assertSet('search', '')
            ->assertSet('readerStatus', '')
            ->call('setActive', $reader->id, true);
        $this->assertDatabaseHas('jwm_devices', ['id' => $reader->id, 'is_active' => true]);
    }

    public function test_deleting_a_reader_revokes_ingestion_and_preserves_its_events(): void
    {
        $this->seed();
        $admin = User::where('email', 'admin@demo.test')->firstOrFail();
        app()->instance('currentTenant', $admin->tenant);
        setPermissionsTeamId($admin->tenant_id);
        $guard = Guard::forTenant($admin->tenant_id)->firstOrFail();
        $token = $admin->createToken('Gate reader', ['jwm:ingest']);
        $readerId = DB::table('jwm_devices')->insertGetId([
            'tenant_id' => $admin->tenant_id, 'name' => 'Deleted pilot reader',
            'reader_number' => '25020567', 'bridge_token_id' => $token->accessToken->id,
        ]);
        $eventId = DB::table('jwm_device_events')->insertGetId([
            'tenant_id' => $admin->tenant_id, 'jwm_device_id' => $readerId, 'guard_id' => $guard->id,
            'event_id' => str_repeat('a', 64), 'payload_hash' => str_repeat('b', 64),
            'type' => 'checkpoint', 'occurred_at' => now(),
        ]);

        Livewire::actingAs($admin)->test(PatrolReaders::class)
            ->call('delete', $readerId)
            ->assertDontSee('Deleted pilot reader')
            ->call('setActive', $readerId, true)
            ->assertNotFound();

        $this->assertSoftDeleted('jwm_devices', ['id' => $readerId, 'is_active' => false, 'bridge_token_id' => null]);
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $token->accessToken->id]);
        $this->assertDatabaseHas('jwm_device_events', ['id' => $eventId, 'jwm_device_id' => $readerId]);
    }

    public function test_admin_cannot_manage_another_company_reader(): void
    {
        $this->seed();
        $admin = User::where('email', 'admin@demo.test')->firstOrFail();
        $otherTenant = Tenant::factory()->create();
        $readerId = DB::table('jwm_devices')->insertGetId([
            'tenant_id' => $otherTenant->id, 'reader_number' => '25020567', 'name' => 'Other company reader',
        ]);

        app()->instance('currentTenant', $admin->tenant);
        setPermissionsTeamId($admin->tenant_id);

        Livewire::actingAs($admin)->test(PatrolReaders::class)
            ->assertDontSee('Other company reader')
            ->call('rotateToken', $readerId)
            ->assertNotFound();

        $this->assertDatabaseHas('jwm_devices', ['id' => $readerId, 'bridge_token_id' => null]);
    }
}
