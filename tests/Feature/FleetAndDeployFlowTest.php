<?php

namespace Tests\Feature;

use App\Enums\VehicleStatus;
use App\Enums\VehicleType;
use App\Livewire\Guards\GuardProfile;
use App\Livewire\Patrols\FleetIndex;
use App\Livewire\Patrols\PatrolBoard;
use App\Livewire\Reports\PatrolReports;
use App\Livewire\Schedules\DeploymentSheet;
use App\Livewire\Schedules\DeployWizard;
use App\Livewire\Sites\SiteProfile;
use App\Models\EquipmentAsset;
use App\Models\EquipmentAssignment;
use App\Models\FleetVehicle;
use App\Models\Guard;
use App\Models\PatrolRoute;
use App\Models\PatrolSession;
use App\Models\ShiftAssignment;
use App\Models\Site;
use App\Models\User;
use App\Models\VehiclePatrol;
use App\Services\AssetManagementService;
use App\Services\FleetService;
use App\Services\JwmReaderSetup;
use App\Services\ScheduleService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class FleetAndDeployFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@demo.test')->firstOrFail();
        app()->instance('currentTenant', $this->admin->tenant);
        setPermissionsTeamId($this->admin->tenant_id);
    }

    public function test_patrol_board_validates_checkpoint_codes_and_preserves_patrol_history(): void
    {
        $route = PatrolRoute::whereHas('checkpoints')->firstOrFail();
        $checkpoint = $route->checkpoints()->firstOrFail();
        $session = PatrolSession::where('patrol_route_id', $route->id)->firstOrFail();

        Livewire::actingAs($this->admin)->test(PatrolBoard::class)
            ->call('deleteRoute', $route->id)
            ->assertHasErrors('patrolAction')
            ->call('openCheckpointForm', $route->id)
            ->assertSet('checkpointForm.sequence', (int) $route->checkpoints()->max('sequence') + 1)
            ->set('checkpointForm.name', 'Duplicate stop')
            ->set('checkpointForm.code', $checkpoint->code)
            ->call('saveCheckpoint')
            ->assertHasErrors(['checkpointForm.code' => 'unique'])
            ->call('editRoute', $route->id)
            ->set('routeForm.status', 'inactive')
            ->call('saveRoute')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('patrol_sessions', ['id' => $session->id]);
        $this->assertSame('inactive', $route->fresh()->status);
    }

    public function test_patrol_scan_count_opens_the_reading_history(): void
    {
        $session = PatrolSession::whereHas('scans')->firstOrFail();
        $scan = $session->scans()->firstOrFail();
        $scan->update(['scanned_at' => '2026-11-28 22:44:24']);

        Livewire::actingAs($this->admin)->test(PatrolBoard::class)
            ->assertDontSee('Checkpoint readings')
            ->call('openScanHistory', $session->id)
            ->assertSee('Checkpoint readings')
            ->assertSee('22:44:24')
            ->call('closeDrawer')
            ->assertDontSee('Checkpoint readings');
    }

    public function test_site_and_guard_profiles_map_ids_for_a_tenant_reader(): void
    {
        $session = PatrolSession::whereHas('scans')->firstOrFail();
        $site = $session->route->site;
        $guard = $session->assignedGuard;
        $checkpoint = $session->route->checkpoints()->firstOrFail();
        $readerId = DB::table('jwm_devices')->insertGetId([
            'tenant_id' => $site->tenant_id, 'name' => 'Pilot reader', 'reader_number' => '25020567',
        ]);

        $siteProfile = Livewire::actingAs($this->admin)->test(SiteProfile::class, ['site' => $site])
            ->call('setTab', 'checkpoints')
            ->assertSeeHtml('wire:submit="saveReaderMapping"')
            ->set('readerForm.checkpoint_id', $checkpoint->id)
            ->set('readerForm.reader_id', $readerId)
            ->set('readerForm.tag', '43002635E8')
            ->call('saveReaderMapping')
            ->assertHasNoErrors()
            ->assertSee('43002635E8');

        Livewire::actingAs($this->admin)->test(GuardProfile::class, ['guard' => $guard])
            ->call('setTab', 'profile')
            ->set('readerForm.reader_id', $readerId)
            ->set('readerForm.tag', '0000000001')
            ->call('saveReaderMapping')
            ->assertHasNoErrors()
            ->assertSee('0000000001');

        $this->assertDatabaseHas('jwm_guard_mappings', [
            'guard_id' => $guard->id, 'jwm_device_id' => $readerId, 'external_id' => '0000000001',
        ]);

        $mapping = DB::table('jwm_checkpoint_mappings')->where('jwm_device_id', $readerId)->first();
        $siteProfile->call('removeReaderMapping', $mapping->id)->assertDontSee('43002635E8');
        $this->assertDatabaseMissing('jwm_checkpoint_mappings', ['id' => $mapping->id]);
    }

    public function test_reader_guard_id_cannot_be_shared_by_two_guards_in_a_company(): void
    {
        $guard = Guard::firstOrFail();
        $other = Guard::create([
            'tenant_id' => $guard->tenant_id, 'employee_number' => 'JWM-OTHER',
            'first_name' => 'Other', 'last_name' => 'Guard', 'status' => 'active',
        ]);
        $firstReader = DB::table('jwm_devices')->insertGetId([
            'tenant_id' => $guard->tenant_id, 'name' => 'Reader one', 'reader_number' => '25020567',
        ]);
        $secondReader = DB::table('jwm_devices')->insertGetId([
            'tenant_id' => $guard->tenant_id, 'name' => 'Reader two', 'reader_number' => '25020568',
        ]);
        $setup = app(JwmReaderSetup::class);
        $setup->mapGuard($guard, $firstReader, '0000000001');

        Livewire::actingAs($this->admin)->test(GuardProfile::class, ['guard' => $other])
            ->set('readerForm.reader_id', $secondReader)
            ->set('readerForm.tag', '0000000001')
            ->call('saveReaderMapping')
            ->assertHasErrors('readerForm.tag');

        $setup->mapGuard($guard, $secondReader, '0000000001');
        $this->assertDatabaseCount('jwm_guard_mappings', 2);
        $this->assertDatabaseMissing('jwm_guard_mappings', ['guard_id' => $other->id]);
    }

    public function test_patrol_reports_show_history_and_session_detail(): void
    {
        $session = PatrolSession::whereHas('scans')->firstOrFail();
        $scan = $session->scans()->firstOrFail();
        $scan->update(['scanned_at' => today()->setTime(10, 12, 23)]);
        $session->update(['started_at' => today(), 'status' => 'completed']);
        $session->route->checkpoints()->create([
            'tenant_id' => $session->tenant_id, 'name' => 'Unvisited checkpoint', 'code' => 'UNVISITED',
            'sequence' => 99, 'status' => 'active',
        ]);

        Livewire::actingAs($this->admin)->test(PatrolReports::class)
            ->call('showReport', 'history')
            ->assertSee('10:12:23')
            ->call('openSession', $session->id)
            ->assertSee('Visited')
            ->assertSee('Unvisited checkpoint')
            ->assertSee('10:12:23')
            ->call('showReport', 'charts')
            ->assertSee('Readings by day')
            ->call('showReport', 'omissions')
            ->assertSee('Missed checkpoints')
            ->assertSee($session->route->name);
    }

    public function test_site_profile_patrol_reports_scope_filters_and_details_to_the_site(): void
    {
        $session = PatrolSession::whereHas('scans')->firstOrFail();
        $site = $session->route->site;
        $otherSite = Site::whereKeyNot($site->id)->firstOrFail();
        $otherRoute = $session->route->replicate();
        $otherRoute->fill(['site_id' => $otherSite->id, 'name' => 'Other site route'])->save();
        $otherSession = $session->replicate();
        $otherSession->fill(['patrol_route_id' => $otherRoute->id, 'started_at' => now()])->save();

        $this->actingAs($this->admin)->get(route('sites.show', ['site' => $site, 'tab' => 'reports']))
            ->assertOk()
            ->assertSee('Patrol report')
            ->assertSee('Reading history')
            ->assertSee('Statistics')
            ->assertSee('Omissions')
            ->assertDontSee('Other site route');

        $report = Livewire::actingAs($this->admin)->test(PatrolReports::class, ['siteScopeId' => $site->id])
            ->assertDontSee('All sites')
            ->set('siteId', (string) $otherSite->id)
            ->assertDontSee('Other site route')
            ->call('openSession', $session->id)
            ->assertSet('sessionId', $session->id)
            ->call('closeSession');

        $this->expectException(ModelNotFoundException::class);
        $report->call('openSession', $otherSession->id);
    }

    public function test_reader_omissions_include_scanless_patrols_at_the_site_where_the_reader_was_placed(): void
    {
        $session = PatrolSession::whereHas('scans')->firstOrFail();
        $site = $session->route->site;
        $otherSite = Site::forTenant($site->tenant_id)->whereKeyNot($site->id)->firstOrFail();
        $readerId = DB::table('jwm_devices')->insertGetId([
            'tenant_id' => $site->tenant_id, 'name' => 'Site reader', 'reader_number' => '25020567', 'site_id' => $site->id,
        ]);
        $session->route->update(['name' => 'Original site patrol']);
        $scanless = $session->replicate();
        $scanless->fill(['status' => 'missed', 'started_at' => now()->subHour()])->save();
        $otherRoute = $session->route->replicate();
        $otherRoute->fill(['site_id' => $otherSite->id, 'name' => 'Other site patrol'])->save();
        $checkpoint = $session->route->checkpoints()->firstOrFail()->replicate();
        $checkpoint->fill(['patrol_route_id' => $otherRoute->id, 'code' => 'OTHER-SITE-CHECKPOINT'])->save();
        $otherScanless = $scanless->replicate();
        $otherScanless->fill(['patrol_route_id' => $otherRoute->id])->save();

        app(JwmReaderSetup::class)->updatePlacement($site->tenant_id, $readerId, [
            'name' => 'Site reader', 'client_account_id' => $otherSite->client_account_id, 'site_id' => $otherSite->id,
        ]);

        $currentScanless = $otherScanless->replicate();
        $currentScanless->fill(['started_at' => now()->addSecond()])->save();

        Livewire::actingAs($this->admin)->test(PatrolReports::class)
            ->call('showReport', 'omissions')
            ->set('readerId', (string) $readerId)
            ->assertSeeHtml('wire:key="report-session-'.$scanless->id.'"')
            ->assertDontSeeHtml('wire:key="report-session-'.$otherScanless->id.'"')
            ->assertSeeHtml('wire:key="report-session-'.$currentScanless->id.'"');
    }

    public function test_fleet_vehicle_can_be_created_and_assigned_to_patrol(): void
    {
        $tenantId = $this->admin->tenant_id;
        $site = Site::where('tenant_id', $tenantId)->firstOrFail();
        $guard = Guard::create([
            'tenant_id' => $tenantId,
            'status' => 'active',
            'verification_status' => 'verified',
            'first_name' => 'Fleet',
            'last_name' => 'Driver',
            'employee_number' => 'G-FLEET-1',
        ]);

        Livewire::actingAs($this->admin)
            ->test(FleetIndex::class)
            ->call('openCreate')
            ->set('form.type', VehicleType::MOTOR->value)
            ->set('form.plate_number', 'MTR-99')
            ->set('form.name', 'Bike 1')
            ->set('form.site_id', (string) $site->id)
            ->call('save')
            ->assertHasNoErrors();

        $vehicle = FleetVehicle::where('plate_number', 'MTR-99')->firstOrFail();
        $this->assertSame(VehicleStatus::AVAILABLE, $vehicle->status);

        $route = PatrolRoute::create([
            'tenant_id' => $tenantId,
            'site_id' => $site->id,
            'name' => 'Gate loop',
            'expected_duration_minutes' => 20,
            'status' => 'active',
        ]);

        $route->checkpoints()->create([
            'tenant_id' => $tenantId,
            'name' => 'Gate stop',
            'code' => 'FLEET-GATE-STOP',
            'sequence' => 1,
        ]);

        $shift = app(ScheduleService::class)->createShift([
            'tenant_id' => $tenantId,
            'client_account_id' => $site->client_account_id,
            'site_id' => $site->id,
            'title' => 'Patrol cover',
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addHours(4),
            'required_guards' => 1,
        ]);
        app(ScheduleService::class)->assignGuard($shift, $guard);

        $readerId = DB::table('jwm_devices')->insertGetId([
            'tenant_id' => $tenantId, 'name' => 'Test reader', 'reader_number' => '25020567',
        ]);
        DB::table('jwm_devices')->insert([
            'tenant_id' => $tenantId, 'name' => 'Fixed-site reader', 'reader_number' => '25020568', 'site_id' => $site->id,
        ]);

        $component = Livewire::actingAs($this->admin)
            ->test(PatrolBoard::class)
            ->call('openAssignForm')
            ->assertSeeHtml('wire:model="assignForm.reader_id"')
            ->assertSee('Test reader')
            ->assertDontSee('Fixed-site reader')
            ->set('assignForm.patrol_route_id', (string) $route->id)
            ->set('assignForm.guard_id', (string) $guard->id)
            ->set('assignForm.vehicle_id', (string) $vehicle->id)
            ->set('assignForm.reader_id', (string) $readerId)
            ->call('assignPatrol')
            ->assertHasErrors('assignForm.reader_id');

        $this->assertDatabaseMissing('patrol_sessions', ['guard_id' => $guard->id]);

        app(JwmReaderSetup::class)->mapGuard($guard, $readerId, '0000000001');
        $component->call('assignPatrol')->assertHasNoErrors();

        $this->assertDatabaseHas('jwm_device_assignments', [
            'tenant_id' => $tenantId, 'jwm_device_id' => $readerId, 'guard_id' => $guard->id,
        ]);

        $this->assertSame(VehicleStatus::IN_USE, $vehicle->fresh()->status);
        $this->assertDatabaseHas('vehicle_patrols', [
            'vehicle_id' => $vehicle->id,
            'guard_id' => $guard->id,
            'status' => 'active',
        ]);

        $trip = VehiclePatrol::where('vehicle_id', $vehicle->id)->firstOrFail();
        app(FleetService::class)->endTrip($trip, ['end_odometer' => 100]);
        $this->assertSame(VehicleStatus::AVAILABLE, $vehicle->fresh()->status);
    }

    public function test_deploy_wizard_assigns_and_confirms_guard(): void
    {
        $tenantId = $this->admin->tenant_id;
        $site = Site::where('tenant_id', $tenantId)->firstOrFail();
        $guard = Guard::create([
            'tenant_id' => $tenantId,
            'status' => 'active',
            'verification_status' => 'verified',
            'first_name' => 'Deploy',
            'last_name' => 'Officer',
            'employee_number' => 'G-DEP-1',
        ]);

        $starts = now()->addDays(2)->setTime(8, 0);
        $ends = now()->addDays(2)->setTime(16, 0);

        Livewire::actingAs($this->admin)
            ->test(DeployWizard::class)
            ->set('date', $starts->toDateString())
            ->set('client_account_id', (string) $site->client_account_id)
            ->set('site_id', (string) $site->id)
            ->call('nextStep')
            ->assertSet('step', 2)
            ->set('shift_mode', 'new')
            ->set('title', 'Lobby day')
            ->set('starts_at', $starts->format('Y-m-d\TH:i'))
            ->set('ends_at', $ends->format('Y-m-d\TH:i'))
            ->call('nextStep')
            ->assertSet('step', 3)
            ->set('guard_id', (string) $guard->id)
            ->call('nextStep')
            ->assertSet('step', 4)
            ->call('nextStep')
            ->assertSet('step', 5)
            ->set('confirm_now', true)
            ->call('deploy')
            ->assertHasNoErrors()
            ->assertSet('step', 6);

        $this->assertDatabaseHas('shift_assignments', [
            'guard_id' => $guard->id,
            'status' => 'confirmed',
        ]);
    }

    public function test_deployment_sheet_can_confirm_assignment(): void
    {
        $tenantId = $this->admin->tenant_id;
        $site = Site::where('tenant_id', $tenantId)->firstOrFail();
        $guard = Guard::create([
            'tenant_id' => $tenantId,
            'status' => 'active',
            'verification_status' => 'verified',
            'first_name' => 'Sheet',
            'last_name' => 'Guard',
            'employee_number' => 'G-SHEET-1',
        ]);

        $starts = now()->addDays(3)->setTime(9, 0);
        $ends = now()->addDays(3)->setTime(17, 0);

        Livewire::actingAs($this->admin)
            ->test(DeployWizard::class)
            ->set('date', $starts->toDateString())
            ->set('client_account_id', (string) $site->client_account_id)
            ->set('site_id', (string) $site->id)
            ->set('shift_mode', 'new')
            ->set('title', 'Gate')
            ->set('starts_at', $starts->format('Y-m-d\TH:i'))
            ->set('ends_at', $ends->format('Y-m-d\TH:i'))
            ->set('guard_id', (string) $guard->id)
            ->set('confirm_now', false)
            ->set('step', 5)
            ->call('deploy')
            ->assertSet('step', 6);

        $assignment = ShiftAssignment::where('guard_id', $guard->id)->latest('id')->firstOrFail();
        $this->assertSame('assigned', $assignment->status->value);

        Livewire::actingAs($this->admin)
            ->test(DeploymentSheet::class, ['date' => $starts->toDateString()])
            ->call('confirmAssignment', $assignment->id)
            ->assertHasNoErrors();

        $this->assertSame('confirmed', $assignment->fresh()->status->value);
    }

    public function test_deploy_wizard_can_issue_kit_assets(): void
    {
        $tenantId = $this->admin->tenant_id;
        $site = Site::where('tenant_id', $tenantId)->firstOrFail();
        $guard = Guard::create([
            'tenant_id' => $tenantId,
            'status' => 'active',
            'verification_status' => 'verified',
            'first_name' => 'Kit',
            'last_name' => 'Officer',
            'employee_number' => 'G-KIT-1',
        ]);

        $radio = EquipmentAsset::where('tenant_id', $tenantId)->where('asset_tag', 'RAD-001')->firstOrFail();
        $bodycam = EquipmentAsset::where('tenant_id', $tenantId)->where('asset_tag', 'CAM-001')->firstOrFail();

        // Demo seed may have already issued RAD-001 — ensure kit items are available.
        EquipmentAssignment::where('equipment_asset_id', $radio->id)->where('status', 'issued')->update([
            'status' => 'returned',
            'returned_at' => now(),
        ]);
        $radio->update(['status' => 'available']);
        $bodycam->update(['status' => 'available']);

        $starts = now()->addDays(4)->setTime(8, 0);
        $ends = now()->addDays(4)->setTime(16, 0);

        Livewire::actingAs($this->admin)
            ->test(DeployWizard::class)
            ->set('date', $starts->toDateString())
            ->set('client_account_id', (string) $site->client_account_id)
            ->set('site_id', (string) $site->id)
            ->set('shift_mode', 'new')
            ->set('title', 'Kit deploy')
            ->set('starts_at', $starts->format('Y-m-d\TH:i'))
            ->set('ends_at', $ends->format('Y-m-d\TH:i'))
            ->set('guard_id', (string) $guard->id)
            ->set('selectedAssetIds', [$radio->id, $bodycam->id])
            ->set('confirm_now', true)
            ->set('step', 5)
            ->call('deploy')
            ->assertHasNoErrors()
            ->assertSet('step', 6);

        $assignment = ShiftAssignment::where('guard_id', $guard->id)->latest('id')->firstOrFail();

        $this->assertDatabaseHas('equipment_assignments', [
            'shift_assignment_id' => $assignment->id,
            'equipment_asset_id' => $radio->id,
            'status' => 'issued',
        ]);
        $this->assertDatabaseHas('equipment_assignments', [
            'shift_assignment_id' => $assignment->id,
            'equipment_asset_id' => $bodycam->id,
            'status' => 'issued',
        ]);
        $this->assertSame('issued', $radio->fresh()->status->value);
    }

    public function test_available_deploy_kit_excludes_already_issued_assets(): void
    {
        $tenantId = $this->admin->tenant_id;
        $assets = app(AssetManagementService::class);

        $radio = EquipmentAsset::where('tenant_id', $tenantId)->where('asset_tag', 'RAD-001')->firstOrFail();
        $bodycam = EquipmentAsset::where('tenant_id', $tenantId)->where('asset_tag', 'CAM-001')->firstOrFail();

        $kit = $assets->availableDeployKit($tenantId);

        $this->assertFalse($kit->contains('id', $radio->id), 'Already-issued demo radio should not appear in kit picker');
        $this->assertTrue($kit->contains('id', $bodycam->id), 'Available bodycam should appear in kit picker');
    }
}
