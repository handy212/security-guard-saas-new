<?php

namespace App\Http\Controllers\Api;

use App\Enums\ShiftAssignmentStatus;
use App\Exceptions\PatrolException;
use App\Http\Controllers\Controller;
use App\Models\Guard;
use App\Models\GuardLocation;
use App\Models\PatrolCheckpoint;
use App\Models\PatrolSession;
use App\Models\ShiftAssignment;
use App\Services\DispatchService;
use App\Services\JwmReaderSetup;
use App\Services\PatrolService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;
use stdClass;

class JwmDeviceEventController extends Controller
{
    public function __invoke(Request $request, int $device, PatrolService $patrol, DispatchService $dispatch, JwmReaderSetup $readers): JsonResponse
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();
        abort_unless($user?->tenant_id && $token instanceof PersonalAccessToken
            && $token->abilities === ['jwm:ingest'], 403);

        $event = $request->validate([
            'event_id' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
            'reader_number' => ['required', 'string', 'max:100'],
            'guard_external_id' => ['required', 'string', 'max:100'],
            'checkpoint_external_id' => ['required_without:type', 'nullable', 'string', 'max:100'],
            'type' => ['sometimes', 'required', 'in:position,sos'],
            'latitude' => ['required_if:type,position', 'required_with:longitude', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['required_if:type,position', 'required_with:latitude', 'nullable', 'numeric', 'between:-180,180'],
            'occurred_at' => ['required', 'date_format:Y-m-d\TH:i:s\Z'],
        ]);

        try {
            return DB::transaction(function () use ($event, $device, $token, $user, $patrol, $dispatch, $readers): JsonResponse {
                $reader = DB::table('jwm_devices')
                    ->where('tenant_id', $user->tenant_id)
                    ->where('bridge_token_id', $token->id)
                    ->whereNull('deleted_at')->where('is_active', true)
                    ->lockForUpdate()
                    ->find($device);

                abort_unless($reader && $reader->reader_number === $event['reader_number'], 403);

                $hash = hash('sha256', json_encode($event, JSON_THROW_ON_ERROR));
                $existing = DB::table('jwm_device_events')
                    ->where('jwm_device_id', $device)->where('event_id', $event['event_id'])->first();

                if ($existing) {
                    abort_unless(hash_equals($existing->payload_hash, $hash), 409, 'Event ID was reused with different data.');

                    return response()->json(['checkpoint_scan_id' => $existing->checkpoint_scan_id]);
                }

                $occurredAt = Carbon::createFromFormat('Y-m-d\TH:i:s\Z', $event['occurred_at'], 'UTC');
                $type = $event['type'] ?? 'checkpoint';
                $siteId = $readers->siteAt($reader, $occurredAt);
                $guardId = $this->resolveGuard($reader, $siteId, $event['guard_external_id'], $type, $occurredAt);

                $latitude = $event['latitude'] ?? null;
                $longitude = $event['longitude'] ?? null;
                abort_if($latitude !== null && (float) $latitude === 0.0 && (float) $longitude === 0.0, 422, 'Coordinates must contain a GPS fix.');
                $scan = null;
                $location = null;

                if ($type === 'checkpoint') {
                    $checkpointId = DB::table('jwm_checkpoint_mappings')
                        ->where('tenant_id', $reader->tenant_id)
                        ->where('jwm_device_id', $device)
                        ->where('external_id_hash', hash('sha256', $event['checkpoint_external_id']))
                        ->value('patrol_checkpoint_id');

                    $checkpoint = PatrolCheckpoint::forTenant($reader->tenant_id)
                        ->when($siteId !== null, fn ($query) => $query
                            ->whereHas('route', fn ($route) => $route->where('site_id', $siteId)))
                        ->find($checkpointId);
                    abort_unless($checkpoint, 422, 'The guard or checkpoint tag is unmapped.');

                    $sessions = PatrolSession::forTenant($reader->tenant_id)
                        ->where('guard_id', $guardId)
                        ->where('patrol_route_id', $checkpoint->patrol_route_id)
                        ->where('status', 'in_progress')
                        ->where('started_at', '<=', $occurredAt)
                        ->limit(2)->lockForUpdate()->get();

                    abort_unless($sessions->count() === 1, 422, 'No unique open patrol matches the scan.');

                    $scan = $patrol->scanCheckpoint([
                        'patrol_session_id' => $sessions->first()->id,
                        'checkpoint_code' => $checkpoint->code,
                        'latitude' => $latitude,
                        'longitude' => $longitude,
                    ], $occurredAt);
                }

                if ($guardId !== null && $latitude !== null && $longitude !== null) {
                    $location = GuardLocation::create([
                        'tenant_id' => $reader->tenant_id, 'guard_id' => $guardId,
                        'latitude' => $latitude, 'longitude' => $longitude,
                        'source' => 'jwm', 'recorded_at' => $occurredAt,
                    ]);
                }

                if ($type === 'sos') {
                    $details = [
                        'site_id' => $siteId,
                        'latitude' => $latitude, 'longitude' => $longitude,
                        'occurred_at' => $occurredAt, 'message' => 'Patrol reader SOS',
                    ];
                    if ($guardId === null) {
                        $dispatch->raiseUnidentifiedReaderSos($reader->tenant_id, $reader->reader_number, $details);
                    } else {
                        $dispatch->raiseGuardSos(Guard::forTenant($reader->tenant_id)->findOrFail($guardId), $details);
                    }
                }

                DB::table('jwm_device_events')->insert([
                    'tenant_id' => $reader->tenant_id,
                    'jwm_device_id' => $device,
                    'event_id' => $event['event_id'],
                    'payload_hash' => $hash,
                    'type' => $type,
                    'occurred_at' => $occurredAt,
                    'guard_id' => $guardId,
                    'guard_external_id' => $event['guard_external_id'],
                    'checkpoint_external_id' => $event['checkpoint_external_id'] ?? null,
                    'checkpoint_scan_id' => $scan?->id,
                    'guard_location_id' => $location?->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                return response()->json(['checkpoint_scan_id' => $scan?->id], 201);
            }, 3);
        } catch (PatrolException $exception) {
            abort(422, $exception->getMessage());
        }
    }

    private function resolveGuard(stdClass $reader, ?int $siteId, string $externalId, string $type, Carbon $occurredAt): ?int
    {
        $unknownSos = $type === 'sos' && preg_match('/\A0+\z/', $externalId);
        $mappedGuards = DB::table('jwm_guard_mappings')
            ->join('guards', 'guards.id', '=', 'jwm_guard_mappings.guard_id')
            ->where('jwm_guard_mappings.tenant_id', $reader->tenant_id)
            ->where('guards.tenant_id', $reader->tenant_id)
            ->when($siteId === null, fn ($query) => $query->where('jwm_device_id', $reader->id))
            ->where('external_id_hash', hash('sha256', $externalId))
            ->distinct()->limit(2)->pluck('guards.id');

        if ($siteId !== null) {
            if ($type === 'sos' && ! $unknownSos && $mappedGuards->count() !== 1) {
                return null;
            }

            abort_unless($unknownSos || $mappedGuards->count() === 1, 422, 'The guard ID is unmapped or ambiguous.');
            $guards = ShiftAssignment::forTenant($reader->tenant_id)
                ->whereNotIn('status', [ShiftAssignmentStatus::CANCELLED->value, ShiftAssignmentStatus::NO_SHOW->value])
                ->whereHas('shift', fn ($shift) => $shift->where('tenant_id', $reader->tenant_id)
                    ->where('site_id', $siteId)->where('status', '!=', 'cancelled')
                    ->where('starts_at', '<=', $occurredAt)->where('ends_at', '>', $occurredAt))
                ->whereHas('assignedGuard', fn ($guard) => $guard->where('tenant_id', $reader->tenant_id))
                ->when(! $unknownSos, fn ($query) => $query->where('guard_id', $mappedGuards->first()))
                ->distinct()->limit(2)->pluck('guard_id');

            if ($type === 'sos' && $guards->count() !== 1) {
                return null;
            }

            abort_unless($guards->count() === 1, 422, 'No unique guard on shift at this site matches the reading.');

            return (int) $guards->first();
        }

        $assignments = DB::table('jwm_device_assignments')
            ->where('jwm_device_id', $reader->id)
            ->where('tenant_id', $reader->tenant_id)
            ->where('starts_at', '<=', $occurredAt)
            ->where('ends_at', '>', $occurredAt)
            ->limit(2)->pluck('guard_id');
        $guardId = $unknownSos
            ? ($assignments->count() === 1 ? Guard::forTenant($reader->tenant_id)->whereKey($assignments->first())->value('id') : null)
            : $mappedGuards->first();
        $matchesAssignment = $guardId && $assignments->count() === 1 && (int) $assignments->first() === (int) $guardId;
        if ($type === 'sos' && ! $matchesAssignment) {
            return null;
        }

        abort_unless($guardId, 422, 'The guard or checkpoint tag is unmapped.');
        abort_unless($matchesAssignment, 422, 'No unique device assignment matches the guard at the scan time.');

        return (int) $guardId;
    }
}
