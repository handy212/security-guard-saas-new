<?php

namespace Tests\Feature;

use App\Models\ClientAccount;
use App\Models\Guard;
use App\Models\PatrolCheckpoint;
use App\Models\PatrolRoute;
use App\Models\PatrolSession;
use App\Models\Shift;
use App\Models\ShiftAssignment;
use App\Models\Site;
use App\Models\SosAlert;
use App\Models\Tenant;
use App\Models\User;
use App\Services\DispatchService;
use App\Services\JwmReaderSetup;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class JwmDeviceManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_reader_management_is_unavailable_to_browser_users(): void
    {
        $this->seed();
        $admin = User::where('email', 'admin@demo.test')->firstOrFail();
        setPermissionsTeamId($admin->tenant_id);

        $this->actingAs($admin)->get('/settings/patrol-readers')->assertOk()->assertSee('Registered readers');
        $this->get('/patrols/devices')->assertNotFound();
        $this->getJson('/api/v1/admin/jwm-devices')->assertNotFound();
        $this->postJson('/api/v1/jwm/devices/1/events', [])->assertForbidden();
    }

    public function test_bound_gateway_can_credit_and_replay_a_checkpoint(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $tenant = Tenant::factory()->create();
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $guard = Guard::create([
            'tenant_id' => $tenant->id, 'user_id' => $user->id,
            'employee_number' => 'ZG-01', 'first_name' => 'Test', 'last_name' => 'Guard', 'status' => 'active',
        ]);
        $client = ClientAccount::create(['tenant_id' => $tenant->id, 'name' => 'Client', 'status' => 'active']);
        $site = Site::create(['tenant_id' => $tenant->id, 'client_account_id' => $client->id, 'name' => 'Site', 'status' => 'active']);
        $route = PatrolRoute::create(['tenant_id' => $tenant->id, 'site_id' => $site->id, 'name' => 'Route', 'status' => 'active']);
        $checkpoint = PatrolCheckpoint::create([
            'tenant_id' => $tenant->id, 'patrol_route_id' => $route->id, 'name' => 'Gate',
            'code' => 'GATE', 'sequence' => 1, 'status' => 'active',
        ]);
        $shift = Shift::create([
            'tenant_id' => $tenant->id, 'client_account_id' => $client->id, 'site_id' => $site->id,
            'title' => 'Shift', 'starts_at' => now()->subHour(), 'ends_at' => now()->addHours(8),
            'required_guards' => 1, 'status' => 'open',
        ]);
        $assignment = ShiftAssignment::create([
            'tenant_id' => $tenant->id, 'shift_id' => $shift->id,
            'guard_id' => $guard->id, 'status' => 'assigned',
        ]);
        $session = PatrolSession::create([
            'tenant_id' => $tenant->id, 'patrol_route_id' => $route->id, 'guard_id' => $guard->id,
            'status' => 'in_progress', 'started_at' => now()->subMinute(), 'shift_assignment_id' => $assignment->id,
        ]);

        $this->artisan('jwm:provision', [
            'user' => $user->id, 'serial' => '25020567', 'guard' => $guard->id,
            'guard-tag' => '0000000001', '--checkpoint' => ['81008481FB:'.$checkpoint->id],
        ])->assertSuccessful();

        $reader = DB::table('jwm_devices')->where('reader_number', '25020567')->first();
        $unbound = $user->createToken('another gateway', ['jwm:ingest']);
        $replacement = $user->createToken('test gateway', ['jwm:ingest']);
        DB::table('jwm_devices')->where('id', $reader->id)->update(['bridge_token_id' => $replacement->accessToken->id]);

        $url = "/api/v1/jwm/devices/{$reader->id}/events";
        $time = now()->utc()->startOfSecond();
        $event = [
            'event_id' => str_repeat('a', 64), 'reader_number' => '25020567', 'guard_external_id' => '0000000001',
            'checkpoint_external_id' => '81008481FB', 'latitude' => 5.575558, 'longitude' => -0.235003,
            'occurred_at' => $time->format('Y-m-d\TH:i:s\Z'),
        ];

        $this->withToken($unbound->plainTextToken)->postJson($url, $event)->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->withToken($replacement->plainTextToken)
            ->postJson($url, array_replace($event, ['checkpoint_external_id' => 'UNMAPPED']))->assertUnprocessable();
        $this->postJson($url, $event)->assertCreated();
        $this->postJson($url, $event)->assertOk();
        $this->postJson($url, array_replace($event, ['checkpoint_external_id' => 'DIFFERENT']))->assertConflict();

        $position = [
            'event_id' => str_repeat('b', 64), 'reader_number' => '25020567',
            'guard_external_id' => '0000000001', 'type' => 'position',
            'occurred_at' => $event['occurred_at'], 'latitude' => 5.575561, 'longitude' => -0.234986,
        ];
        $this->postJson($url, $position)->assertCreated();
        $this->postJson($url, $position)->assertOk();

        $sos = array_replace($position, [
            'event_id' => str_repeat('c', 64), 'type' => 'sos', 'guard_external_id' => '0000000000',
        ]);
        $this->postJson($url, $sos)->assertCreated();
        $this->postJson($url, $sos)->assertOk();

        $noFix = array_diff_key(array_replace($sos, ['event_id' => str_repeat('d', 64)]), array_flip(['latitude', 'longitude']));
        $this->postJson($url, $noFix)->assertCreated();

        $this->assertDatabaseCount('guard_locations', 3);
        $this->assertDatabaseCount('sos_alerts', 2);
        $this->assertDatabaseHas('sos_alerts', ['guard_id' => $guard->id, 'latitude' => null, 'longitude' => null]);
        $this->assertDatabaseHas('sos_alerts', ['guard_id' => $guard->id, 'latitude' => 5.575561, 'longitude' => -0.234986]);

        $this->assertDatabaseCount('checkpoint_scans', 1);
        $this->assertDatabaseCount('jwm_device_events', 4);
        $this->assertDatabaseHas('checkpoint_scans', [
            'patrol_session_id' => $session->id, 'scanned_at' => $time->toDateTimeString(),
            'latitude' => 5.575558, 'longitude' => -0.235003,
        ]);
        DB::table('jwm_devices')->where('id', $reader->id)->update(['site_id' => $site->id]);
        DB::table('jwm_device_assignments')->where('jwm_device_id', $reader->id)->delete();

        $sharedPosition = array_replace($position, ['event_id' => str_repeat('e', 64)]);
        $this->postJson($url, $sharedPosition)->assertCreated();
        $this->postJson($url, array_replace($noFix, ['event_id' => str_repeat('1', 64)]))->assertCreated();
        $this->assertDatabaseHas('sos_alerts', [
            'guard_id' => $guard->id, 'site_id' => $site->id, 'latitude' => null, 'longitude' => null,
        ]);

        $otherGuard = Guard::create([
            'tenant_id' => $tenant->id, 'employee_number' => 'ZG-02',
            'first_name' => 'Second', 'last_name' => 'Guard', 'status' => 'active',
        ]);
        $otherReader = DB::table('jwm_devices')->insertGetId([
            'tenant_id' => $tenant->id, 'name' => 'Identity setup reader', 'reader_number' => '25020568',
        ]);
        app(JwmReaderSetup::class)->mapGuard($otherGuard, $otherReader, '0000000002');
        $otherPosition = array_replace($position, ['event_id' => str_repeat('f', 64), 'guard_external_id' => '0000000002']);
        $this->postJson($url, $otherPosition)->assertUnprocessable();

        $otherAssignment = $assignment->replicate();
        $otherAssignment->guard_id = $otherGuard->id;
        $otherAssignment->save();

        $this->postJson($url, $otherPosition)->assertCreated();
        $this->assertDatabaseHas('jwm_device_events', ['event_id' => $otherPosition['event_id'], 'guard_id' => $otherGuard->id]);
        $unidentifiedSos = array_replace($noFix, ['event_id' => str_repeat('0', 64)]);
        $this->postJson($url, $unidentifiedSos)->assertCreated();
        $this->postJson($url, $unidentifiedSos)->assertOk();
        $this->assertDatabaseCount('sos_alerts', 4);
        $this->assertDatabaseHas('sos_alerts', [
            'guard_id' => null, 'site_id' => $site->id, 'status' => 'open',
        ]);
        $alert = SosAlert::whereNull('guard_id')->sole();
        $dispatch = app(DispatchService::class)->createFromSos($alert, $user->id);
        $this->assertSame($site->id, $dispatch->site_id);
        $this->assertSame('Unidentified guard', $dispatch->caller_name);

        $otherSite = Site::create([
            'tenant_id' => $tenant->id, 'client_account_id' => $client->id, 'name' => 'New site', 'status' => 'active',
        ]);
        $this->travelTo($time->copy()->addMinute());
        app(JwmReaderSetup::class)->updatePlacement($tenant->id, $reader->id, [
            'name' => $reader->name, 'client_account_id' => $client->id, 'site_id' => $otherSite->id,
        ]);

        $nextSession = $session->replicate();
        $nextSession->fill(['status' => 'in_progress', 'started_at' => $time->copy()->subSeconds(5)])->save();
        $this->postJson($url, array_replace($event, ['event_id' => str_repeat('2', 64)]))->assertCreated();
        $this->assertDatabaseHas('checkpoint_scans', [
            'patrol_session_id' => $nextSession->id, 'patrol_checkpoint_id' => $checkpoint->id,
        ]);
        $this->postJson($url, array_replace($position, [
            'event_id' => str_repeat('3', 64), 'occurred_at' => now()->format('Y-m-d\\TH:i:s\\Z'),
        ]))->assertUnprocessable();

        app(JwmReaderSetup::class)->updatePlacement($tenant->id, $reader->id, [
            'name' => $reader->name, 'client_account_id' => null, 'site_id' => null,
        ]);
        $portableSos = array_replace($noFix, [
            'event_id' => str_repeat('4', 64), 'occurred_at' => now()->format('Y-m-d\\TH:i:s\\Z'),
        ]);
        $this->postJson($url, $portableSos)->assertCreated();
        $this->postJson($url, $portableSos)->assertOk();
        $this->postJson($url, array_replace($portableSos, [
            'event_id' => str_repeat('5', 64), 'guard_external_id' => '0000000001',
        ]))->assertCreated();
        $this->assertDatabaseCount('sos_alerts', 6);
        $portableAlert = SosAlert::whereNull('guard_id')->whereNull('site_id')->oldest('id')->firstOrFail();
        $this->assertStringContainsString($reader->reader_number, $portableAlert->message);
        $this->assertDatabaseHas('operational_alerts', [
            'event_type' => 'sos.raised', 'source_reference' => (string) $portableAlert->id, 'severity' => 'critical',
        ]);

    }

    public function test_legacy_patrol_reader_token_cannot_use_other_apis(): void
    {
        $this->seed();
        $admin = User::where('email', 'admin@demo.test')->firstOrFail();
        $token = $admin->createToken('legacy-reader', ['jwm:ingest'])->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/me/assignments')->assertForbidden();
    }
}
