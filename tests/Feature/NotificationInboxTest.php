<?php

namespace Tests\Feature;

use App\Livewire\Notifications\NotificationBell;
use App\Models\Incident;
use App\Models\Site;
use App\Models\SosAlert;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\GenericGuardOpsNotification;
use App\Notifications\IncidentSubmittedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class NotificationInboxTest extends TestCase
{
    use RefreshDatabase;

    public function test_incident_notification_is_stored_in_database(): void
    {
        $this->seed();

        $admin = User::where('email', 'admin@demo.test')->first();
        $tenant = Tenant::first();
        app()->instance('currentTenant', $tenant);

        $site = Site::first();
        $incident = Incident::create([
            'tenant_id' => $tenant->id,
            'site_id' => $site->id,
            'title' => 'Test breach',
            'incident_type' => 'security',
            'severity' => 'high',
            'description' => 'Fence damaged',
            'status' => 'submitted',
            'reported_at' => now(),
            'occurred_at' => now(),
        ]);

        $admin->notify(new IncidentSubmittedNotification($incident));

        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $admin->id,
            'notifiable_type' => User::class,
        ]);

        $this->assertEquals(1, $admin->unreadNotifications()->count());
    }

    public function test_sos_uses_critical_inbox_treatment_even_for_legacy_entries(): void
    {
        $this->seed();
        $admin = User::where('email', 'admin@demo.test')->firstOrFail();
        $notification = new GenericGuardOpsNotification('Reader SOS', 'Help needed', '/dispatch', 'sos.raised');
        $this->assertSame('critical', $notification->toDatabase($admin)['severity']);
        $admin->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => GenericGuardOpsNotification::class,
            'data' => array_replace($notification->toDatabase($admin), ['severity' => 'info']),
        ]);

        $this->actingAs($admin)->get(route('dashboard'))->assertOk()
            ->assertSee('1 unread SOS alerts')->assertSee('Critical SOS')
            ->assertDontSee('open-guard-sos-panel');
    }

    public function test_open_reader_sos_is_visible_when_operational_alarms_are_disabled(): void
    {
        config(['notifications.operational_alerts_enabled' => false]);
        $this->seed();
        $admin = User::where('email', 'admin@demo.test')->firstOrFail();
        SosAlert::create([
            'tenant_id' => $admin->tenant_id,
            'message' => 'SOS from patrol reader 25020567. Guard unidentified.',
            'status' => 'open',
            'raised_at' => now(),
        ]);

        $this->actingAs($admin)->get(route('dashboard'))->assertOk()
            ->assertSee('open-guard-sos-panel')
            ->assertSee('SOS from patrol reader 25020567.')
            ->assertSee('Enable alarm audio');
    }

    public function test_notification_bell_renders_for_tenant_admin(): void
    {
        $this->seed();

        $admin = User::where('email', 'admin@demo.test')->first();

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSeeLivewire(NotificationBell::class);
    }
}
