<?php

namespace Tests\Feature;

use App\Livewire\Sites\SiteProfile;
use App\Livewire\Sites\TourPlans;
use App\Models\ClientAccount;
use App\Models\Guard;
use App\Models\PatrolCheckpoint;
use App\Models\PostOrder;
use App\Models\Site;
use App\Models\SiteEmergencyContact;
use App\Models\SiteNote;
use App\Models\Tenant;
use App\Models\TourPlan;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\TestCase;

class SiteProfileTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@demo.test')->first();
        app()->instance('currentTenant', $this->admin->tenant);
    }

    public function test_site_profile_page_loads_with_overview(): void
    {
        $site = Site::first();

        $this->actingAs($this->admin)
            ->get(route('sites.show', $site))
            ->assertOk()
            ->assertSee($site->name)
            ->assertSee('Overview')
            ->assertSee('Post Orders')
            ->assertSee('Patrol')
            ->assertSee('Reports');
    }

    public function test_tour_plans_has_its_own_patrol_sidebar_tab(): void
    {
        $site = Site::firstOrFail();

        $this->actingAs($this->admin)
            ->get(route('sites.show', ['site' => $site, 'tab' => 'tour-plans']))
            ->assertOk()
            ->assertSee('+ Tour plan')
            ->assertDontSee('Add site tour');

        Livewire::actingAs($this->admin)
            ->test(SiteProfile::class, ['site' => $site])
            ->call('setTab', 'tours')
            ->assertSee('Geofence settings')
            ->assertDontSee('Manage patrol routes')
            ->call('setTab', 'checkpoints')
            ->assertDontSee('+ Tour plan')
            ->assertSee('Import checkpoints')
            ->assertDontSee('Manage patrol routes')
            ->assertDontSee('Clean up selected')
            ->assertDontSee('Named patrol paths for this site')
            ->call('setTab', 'tour-plans')
            ->assertSet('activeTab', 'tour-plans')
            ->assertSee('+ Tour plan');
    }

    public function test_site_map_includes_property_boundary_and_located_checkpoints(): void
    {
        $checkpoint = PatrolCheckpoint::where('code', 'GATE-QR-001')->firstOrFail();
        $site = $checkpoint->route->site;
        $site->update(['latitude' => 0, 'longitude' => 12, 'geofence_radius_meters' => 200]);
        $checkpoint->route->checkpoints()->update(['latitude' => null, 'longitude' => null]);
        $checkpoint->update(['latitude' => 0, 'longitude' => 12.002]);

        $profile = Livewire::actingAs($this->admin)
            ->test(SiteProfile::class, ['site' => $site])
            ->call('setTab', 'tours')
            ->assertSee('Site map')
            ->assertSee('1 of 3 checkpoints mapped')
            ->assertSee('"icon":"property"', false)
            ->assertSee('"icon":"checkpoint"', false)
            ->assertSee('"radius":200', false);

        $profile->call('openGeofenceDialog')
            ->assertSee('role="dialog" aria-modal="true" aria-label="Geofence settings"', false)
            ->set('geofenceForm.geofence_radius_meters', 275)
            ->call('saveGeofence')
            ->assertHasNoErrors()
            ->assertSet('geofenceDialogOpen', false)
            ->assertSee('"radius":275', false);

        $site->update(['latitude' => null, 'longitude' => null]);
        $profile->call('$refresh')
            ->assertSee('1 of 3 checkpoints mapped')
            ->assertSee('"icon":"checkpoint"', false)
            ->assertDontSee('"icon":"property"', false)
            ->assertDontSee('"radius":275', false);
    }

    public function test_site_profile_record_editors_open_from_their_section_headers(): void
    {
        $site = Site::firstOrFail();
        $profile = Livewire::actingAs($this->admin)->test(SiteProfile::class, ['site' => $site]);

        foreach ([
            ['contacts', 'contact', 'Add contact'],
            ['contacts', 'note', 'Add note'],
            ['post_orders', 'post', 'Add post'],
            ['post_orders', 'post-order', 'Add post order'],
            ['tasks', 'task', 'Add task'],
            ['kpis', 'checklist', 'Add SLA target'],
            ['files', 'file', 'Upload file'],
            ['reports', 'report-template', 'Assign template'],
            ['reports', 'report-schedule', 'Add schedule'],
        ] as [$tab, $editor, $label]) {
            $modal = 'role="dialog" aria-modal="true" aria-label="'.$label.'"';

            $profile->call('setTab', $tab)
                ->assertSee($label)
                ->assertDontSee($modal, false)
                ->call('openRecordEditor', $editor)
                ->assertSee($modal, false)
                ->call('closeRecordEditor')
                ->assertDontSee($modal, false);
        }

        $profile->call('setTab', 'contacts')
            ->call('openRecordEditor', 'contact')
            ->call('saveContact')
            ->assertHasErrors('contactForm.name')
            ->assertSet('recordEditor', 'contact')
            ->set('contactForm.name', 'Emergency contact')
            ->set('contactForm.phone', '+233201234567')
            ->call('saveContact')
            ->assertHasNoErrors()
            ->assertSet('recordEditor', null)
            ->assertSee('Emergency contact');
    }

    public function test_checkpoint_editor_opens_validates_and_closes_after_saving(): void
    {
        $existing = PatrolCheckpoint::where('code', 'GATE-QR-001')->firstOrFail();

        $component = Livewire::actingAs($this->admin)
            ->test(SiteProfile::class, ['site' => $existing->route->site])
            ->call('setTab', 'checkpoints')
            ->call('openCheckpointForm')
            ->assertSet('checkpointFormOpen', true)
            ->assertSet('tagForm.patrol_route_id', $existing->patrol_route_id)
            ->set('tagForm.name', 'New checkpoint')
            ->set('tagForm.code', $existing->code)
            ->call('addTourTag')
            ->assertHasErrors(['tagForm.code' => 'unique'])
            ->assertSet('checkpointFormOpen', true)
            ->set('tagForm.code', 'CHECKPOINT-EDITOR')
            ->call('addTourTag')
            ->assertHasNoErrors()
            ->assertSet('checkpointFormOpen', false);

        $checkpoint = PatrolCheckpoint::where('code', 'CHECKPOINT-EDITOR')->sole();

        $component->call('editTourTag', $checkpoint->id)
            ->assertSet('checkpointFormOpen', true)
            ->assertSet('tagForm.name', 'New checkpoint')
            ->set('tagForm.name', 'Revised checkpoint')
            ->call('addTourTag')
            ->assertHasNoErrors()
            ->assertSet('checkpointFormOpen', false);

        $this->assertSame('Revised checkpoint', $checkpoint->fresh()->name);
    }

    public function test_imported_checkpoint_can_be_deleted_from_a_tour_plan(): void
    {
        $route = PatrolCheckpoint::where('code', 'GATE-QR-001')->firstOrFail()->route;
        $site = $route->site;
        $csv = UploadedFile::fake()->createWithContent('checkpoints.csv', "name,code\nNorth Gate,IMPORT-NORTH\nSouth Gate,IMPORT-SOUTH\n");

        $component = Livewire::actingAs($this->admin)
            ->test(SiteProfile::class, ['site' => $site])
            ->call('setTab', 'checkpoints')
            ->call('openCheckpointImport')
            ->assertSet('checkpointImportOpen', true)
            ->assertSet('checkpointImportRouteId', (string) $route->id)
            ->assertSee('Download CSV template')
            ->set('checkpointImportFile', $csv)
            ->call('importCheckpoints')
            ->assertHasNoErrors()
            ->assertSee('Imported 2 checkpoints.')
            ->assertSet('checkpointImportOpen', false);

        $north = $route->checkpoints()->where('code', 'IMPORT-NORTH')->sole();
        $south = $route->checkpoints()->where('code', 'IMPORT-SOUTH')->sole();
        $this->assertSame($north->sequence + 1, $south->sequence);

        $plan = TourPlan::factory()->forSite($site)->create();
        $plan->checkpoints()->attach($north);

        $component->call('deleteTourTag', $north->id)
            ->assertHasNoErrors()
            ->assertSee('Checkpoint deleted.');
        $this->assertModelMissing($north);
        $this->assertModelExists($south);
        $this->assertFalse($plan->checkpoints()->exists());
    }

    public function test_checkpoint_import_rolls_back_when_a_code_is_already_in_use(): void
    {
        $route = PatrolCheckpoint::where('code', 'GATE-QR-001')->firstOrFail()->route;
        $csv = UploadedFile::fake()->createWithContent('checkpoints.csv', "name,code\nNew gate,IMPORT-NEW\nDuplicate gate,GATE-QR-001\n");

        Livewire::actingAs($this->admin)
            ->test(SiteProfile::class, ['site' => $route->site])
            ->call('setTab', 'checkpoints')
            ->call('openCheckpointImport')
            ->set('checkpointImportFile', $csv)
            ->call('importCheckpoints')
            ->assertHasErrors('checkpointImportFile')
            ->assertSet('checkpointImportOpen', true)
            ->call('closeCheckpointImport')
            ->assertHasNoErrors()
            ->assertSet('checkpointImportOpen', false);

        $this->assertDatabaseMissing('patrol_checkpoints', ['code' => 'IMPORT-NEW']);
    }

    public function test_tour_plan_saves_and_reopens_schedule_and_rest_days(): void
    {
        $checkpoint = PatrolCheckpoint::where('code', 'GATE-QR-001')->firstOrFail();
        $site = $checkpoint->route->site;
        $guard = Guard::forTenant($site->tenant_id)->firstOrFail();

        $component = Livewire::actingAs($this->admin)
            ->test(TourPlans::class, ['site' => $site])
            ->call('openPlan')
            ->set('planForm.name', 'Night patrol')
            ->call('nextStep')
            ->set('planForm.checkpoint_ids', [(string) $checkpoint->id])
            ->call('nextStep')
            ->call('addSchedule')
            ->set('planForm.schedules.0.days', ['1', '7'])
            ->set('planForm.schedules.0.guard_id', (string) $guard->id)
            ->set('planForm.schedules.0.begin_time', '22:00')
            ->set('planForm.schedules.0.end_time', '06:00')
            ->set('planForm.schedules.0.end_next_day', true)
            ->call('nextStep')
            ->set('planForm.week_rest', ['7'])
            ->set('specialRestDate', now()->addDay()->toDateString())
            ->call('addSpecialRest')
            ->call('savePlan')
            ->assertHasNoErrors()
            ->assertSee('Night patrol')
            ->assertSee('22:00 – 06:00 (+1 day)')
            ->assertSee($guard->full_name)
            ->assertSee('Monday: Scheduled')
            ->assertSee('Sunday: Rest day');

        $plan = TourPlan::where('site_id', $site->id)->sole();
        $this->assertTrue($plan->checkpoints->contains($checkpoint));
        $this->assertSame('06:00', $plan->schedules[0]['end_time']);
        $this->assertSame([7], $plan->week_rest);
        $this->assertSame([now()->addDay()->toDateString()], $plan->special_rest);

        $component->call('openPlan', $plan->id)->assertSet('planForm.name', 'Night patrol');
    }

    public function test_batch_tour_plan_generates_and_exports_nine_overnight_patrols(): void
    {
        $site = Site::firstOrFail();
        $guard = Guard::forTenant($site->tenant_id)->firstOrFail();

        Livewire::actingAs($this->admin)
            ->test(TourPlans::class, ['site' => $site])
            ->call('openPlan')
            ->set('planForm.name', 'Hourly Night Patrol')
            ->call('nextStep')
            ->call('nextStep')
            ->call('openBatchSchedule')
            ->set('batchForm.end_next_day', false)
            ->call('generateBatchSchedule')
            ->assertHasErrors('batchForm.end_time')
            ->assertSet('planForm.schedules', [])
            ->set('batchForm.end_next_day', true)
            ->set('batchForm.guard_id', (string) $guard->id)
            ->call('generateBatchSchedule')
            ->assertHasNoErrors()
            ->assertSet('planForm.schedules', fn (array $schedules): bool => count($schedules) === 9)
            ->assertSet('planForm.schedules.4.begin_time', '00:00')
            ->assertSet('planForm.schedules.4.begin_next_day', true)
            ->call('nextStep')
            ->set('planForm.week_rest', ['3'])
            ->call('savePlan')
            ->assertHasNoErrors();

        $plan = TourPlan::where('name', 'Hourly Night Patrol')->sole();
        $this->assertSame('04:15', $plan->schedules[8]['end_time']);

        $this->get(route('sites.tour-plans.output', [$site, $plan, 'print']))
            ->assertOk()
            ->assertSee('Print plan')
            ->assertSee('Wednesday: Rest day')
            ->assertSee($guard->full_name);

        $csv = $this->get(route('sites.tour-plans.output', [$site, $plan, 'csv']))
            ->assertOk()
            ->assertDownload('tour-plan-'.$plan->id.'.csv')
            ->streamedContent();

        $this->assertStringContainsString('20:00 – 20:15', $csv);
        $this->assertStringContainsString('04:00 (+1 day) – 04:15 (+1 day)', $csv);
        $this->assertStringContainsString('"Rest day"', $csv);
        $this->assertStringContainsString($guard->full_name, $csv);

        $otherSite = Site::whereKeyNot($site->id)->firstOrFail();
        $this->get(route('sites.tour-plans.output', [$otherSite, $plan, 'csv']))->assertNotFound();
    }

    public function test_tour_plan_rejects_checkpoints_and_plans_from_another_site(): void
    {
        $checkpoint = PatrolCheckpoint::where('code', 'GATE-QR-001')->firstOrFail();
        $otherSite = Site::whereKeyNot($checkpoint->route->site_id)->firstOrFail();
        $otherPlan = TourPlan::factory()->forSite($checkpoint->route->site)->create();

        $component = Livewire::actingAs($this->admin)
            ->test(TourPlans::class, ['site' => $otherSite])
            ->call('openPlan')
            ->set('planForm.name', 'Day patrol')
            ->call('nextStep')
            ->set('planForm.checkpoint_ids', [(string) $checkpoint->id])
            ->call('nextStep')
            ->assertHasErrors('planForm.checkpoint_ids')
            ->assertSet('step', 2);

        $this->expectException(ModelNotFoundException::class);
        $component->call('openPlan', $otherPlan->id);
    }

    public function test_site_profile_tabs_switch(): void
    {
        $site = Site::first();

        Livewire::actingAs($this->admin)
            ->test(SiteProfile::class, ['site' => $site])
            ->call('setTab', 'contacts')
            ->assertSet('activeTab', 'contacts')
            ->assertSee('Add contact');
    }

    public function test_site_profile_creates_site_wide_post_order_with_null_post(): void
    {
        $site = Site::first();

        Livewire::actingAs($this->admin)
            ->test(SiteProfile::class, ['site' => $site])
            ->call('setTab', 'post_orders')
            ->set('postOrderForm.site_post_id', '')
            ->set('postOrderForm.title', 'Check all the doors every hour')
            ->set('postOrderForm.instructions', 'Check all the doors every hour')
            ->set('postOrderForm.is_active', true)
            ->call('addPostOrder')
            ->assertHasNoErrors();

        $order = PostOrder::query()
            ->where('site_id', $site->id)
            ->where('title', 'Check all the doors every hour')
            ->first();

        $this->assertNotNull($order);
        $this->assertNull($order->site_post_id);
    }

    public function test_site_contact_crud_via_profile(): void
    {
        $site = Site::first();

        Livewire::actingAs($this->admin)
            ->test(SiteProfile::class, ['site' => $site])
            ->call('setTab', 'contacts')
            ->set('contactForm.name', 'Site Security Lead')
            ->set('contactForm.phone', '+233201234567')
            ->set('contactForm.role', 'Supervisor')
            ->call('saveContact')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('site_emergency_contacts', [
            'site_id' => $site->id,
            'name' => 'Site Security Lead',
            'phone' => '+233201234567',
        ]);

        $contact = SiteEmergencyContact::where('phone', '+233201234567')->first();

        Livewire::actingAs($this->admin)
            ->test(SiteProfile::class, ['site' => $site->fresh()])
            ->call('deleteContact', $contact->id);

        $this->assertDatabaseMissing('site_emergency_contacts', ['id' => $contact->id]);
    }

    public function test_site_note_crud_via_profile(): void
    {
        $site = Site::first();

        Livewire::actingAs($this->admin)
            ->test(SiteProfile::class, ['site' => $site])
            ->call('setTab', 'notes')
            ->assertSet('activeTab', 'contacts')
            ->set('noteForm.body', 'Gate code changed to 4521.')
            ->call('addNote')
            ->assertHasNoErrors();

        $note = SiteNote::where('site_id', $site->id)->where('body', 'Gate code changed to 4521.')->first();
        $this->assertNotNull($note);

        Livewire::actingAs($this->admin)
            ->test(SiteProfile::class, ['site' => $site->fresh()])
            ->call('deleteNote', $note->id);

        $this->assertDatabaseMissing('site_notes', ['id' => $note->id]);
    }

    public function test_site_profile_rejects_other_tenant(): void
    {
        $otherTenant = Tenant::factory()->create();
        $otherClient = ClientAccount::create([
            'tenant_id' => $otherTenant->id,
            'name' => 'Foreign Client',
            'status' => 'active',
        ]);
        $otherSite = Site::create([
            'tenant_id' => $otherTenant->id,
            'client_account_id' => $otherClient->id,
            'name' => 'Foreign Site',
            'status' => 'active',
        ]);

        $this->actingAs($this->admin)
            ->get(route('sites.show', $otherSite))
            ->assertNotFound();
    }

    public function test_sites_index_links_to_profile(): void
    {
        $site = Site::first();

        $this->actingAs($this->admin)
            ->get(route('sites.index'))
            ->assertOk()
            ->assertSee(route('sites.show', $site), false);
    }

    public function test_site_settings_save(): void
    {
        $site = Site::first();

        Livewire::actingAs($this->admin)
            ->test(SiteProfile::class, ['site' => $site])
            ->call('setTab', 'settings')
            ->assertSet('activeTab', 'profile')
            ->set('settingsForm.require_geofence_clock_in', false)
            ->set('settingsForm.patrol_reminder_minutes', 45)
            ->call('saveSettings')
            ->assertHasNoErrors();

        $site->refresh();
        $this->assertFalse($site->resolvedSettings()['require_geofence_clock_in']);
        $this->assertSame(45, $site->resolvedSettings()['patrol_reminder_minutes']);
    }
}
