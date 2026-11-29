<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\PatrolException;
use App\Http\Controllers\Controller;
use App\Models\Guard;
use App\Models\GuardLocation;
use App\Models\PatrolCheckpoint;
use App\Models\PatrolSession;
use App\Services\DispatchService;
use App\Services\PatrolService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

class JwmDeviceEventController extends Controller
{
    public function __invoke(Request $request, int $device, PatrolService $patrol, DispatchService $dispatch): JsonResponse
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
            return DB::transaction(function () use ($event, $device, $token, $user, $patrol, $dispatch): JsonResponse {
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
                $guardId = DB::table('jwm_guard_mappings')
                    ->join('guards', 'guards.id', '=', 'jwm_guard_mappings.guard_id')
                    ->where('jwm_guard_mappings.tenant_id', $reader->tenant_id)
                    ->where('guards.tenant_id', $reader->tenant_id)
                    ->where('jwm_device_id', $device)
                    ->where('external_id_hash', hash('sha256', $event['guard_external_id']))
                    ->value('guards.id');

                $assignments = DB::table('jwm_device_assignments')
                    ->where('jwm_device_id', $device)
                    ->where('tenant_id', $reader->tenant_id)
                    ->where('starts_at', '<=', $occurredAt)
                    ->where('ends_at', '>', $occurredAt)
                    ->limit(2)->pluck('guard_id');

                $type = $event['type'] ?? 'checkpoint';
                if ($type === 'sos' && preg_match('/\A0+\z/', $event['guard_external_id'])) {
                    $guardId = $assignments->count() === 1
                        ? Guard::forTenant($reader->tenant_id)->whereKey($assignments->first())->value('id')
                        : null;
                }

                abort_unless($guardId, 422, 'The guard or checkpoint tag is unmapped.');
                abort_unless($assignments->count() === 1 && (int) $assignments->first() === (int) $guardId,
                    422, 'No unique device assignment matches the guard at the scan time.');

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

                    $checkpoint = PatrolCheckpoint::forTenant($reader->tenant_id)->find($checkpointId);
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

                if ($latitude !== null && $longitude !== null) {
                    $location = GuardLocation::create([
                        'tenant_id' => $reader->tenant_id, 'guard_id' => $guardId,
                        'latitude' => $latitude, 'longitude' => $longitude,
                        'source' => 'jwm', 'recorded_at' => $occurredAt,
                    ]);
                }

                if ($type === 'sos') {
                    $guard = Guard::forTenant($reader->tenant_id)->findOrFail($guardId);
                    $dispatch->raiseGuardSos($guard, [
                        'latitude' => $latitude, 'longitude' => $longitude,
                        'occurred_at' => $occurredAt, 'message' => 'Patrol reader SOS',
                    ]);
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
}
