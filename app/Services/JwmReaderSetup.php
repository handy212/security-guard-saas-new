<?php

namespace App\Services;

use App\Models\Guard;
use App\Models\PatrolCheckpoint;
use App\Models\PatrolSession;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class JwmReaderSetup
{
    public function readers(int $tenantId): Collection
    {
        return $this->devices($tenantId)->orderBy('name')->get(['id', 'name', 'reader_number']);
    }

    public function mapCheckpoint(PatrolCheckpoint $checkpoint, int $readerId, string $tag): void
    {
        $this->map('jwm_checkpoint_mappings', 'patrol_checkpoint_id', $checkpoint->id, $checkpoint->tenant_id, $readerId, $tag);
    }

    public function mapGuard(Guard $guard, int $readerId, string $tag): void
    {
        DB::transaction(function () use ($guard, $readerId, $tag): void {
            DB::table('tenants')->where('id', $guard->tenant_id)->lockForUpdate()->first();
            $conflict = DB::table('jwm_guard_mappings')
                ->where('tenant_id', $guard->tenant_id)
                ->where('external_id_hash', hash('sha256', $tag))
                ->where('guard_id', '!=', $guard->id)
                ->lockForUpdate()
                ->first();

            if ($conflict) {
                throw ValidationException::withMessages(['readerForm.tag' => 'This Guard ID already belongs to another guard in this company.']);
            }

            $this->map('jwm_guard_mappings', 'guard_id', $guard->id, $guard->tenant_id, $readerId, $tag);
        }, 3);
    }

    private function map(string $table, string $target, int $targetId, int $tenantId, int $readerId, string $tag): void
    {
        DB::transaction(function () use ($table, $target, $targetId, $tenantId, $readerId, $tag): void {
            if (! $this->devices($tenantId)->lockForUpdate()->find($readerId)) {
                throw ValidationException::withMessages(['readerForm.reader_id' => 'Select an active reader from this company.']);
            }

            $key = ['tenant_id' => $tenantId, 'jwm_device_id' => $readerId];
            $existing = DB::table($table)->where($key)->where('external_id_hash', hash('sha256', $tag))->first();

            if ($existing && $existing->{$target} !== null && (int) $existing->{$target} !== $targetId) {
                throw ValidationException::withMessages(['readerForm.tag' => 'This ID is already mapped to another record for this reader.']);
            }

            DB::table($table)->updateOrInsert(
                $key + ['external_id_hash' => hash('sha256', $tag)],
                fn (bool $exists) => [$target => $targetId, 'external_id' => $tag, 'updated_at' => now()]
                    + ($exists ? [] : ['created_at' => now()]),
            );
        }, 3);
    }

    public function assign(PatrolSession $session, int $readerId): void
    {
        $tenantId = $session->tenant_id;
        $guardId = $session->guard_id;
        $startsAt = $session->started_at->utc();
        $endsAt = $session->shiftAssignment?->shift?->ends_at?->utc();

        if (! $endsAt || $endsAt->lte($startsAt)) {
            throw ValidationException::withMessages(['assignForm.reader_id' => 'The guard needs a shift that ends after the patrol starts.']);
        }

        if (! $this->devices($tenantId)->lockForUpdate()->find($readerId)
            || ! DB::table('jwm_guard_mappings')->where([
                'tenant_id' => $tenantId, 'jwm_device_id' => $readerId, 'guard_id' => $guardId,
            ])->exists()) {
            throw ValidationException::withMessages(['assignForm.reader_id' => 'Map this guard’s device ID for the selected reader first.']);
        }

        $intervals = DB::table('jwm_device_assignments')->where('tenant_id', $tenantId)
            ->where('jwm_device_id', $readerId)->where('starts_at', '<', $endsAt)->where('ends_at', '>', $startsAt)
            ->limit(2)->get();

        if ($intervals->isNotEmpty()) {
            $existing = $intervals->first();
            if ($intervals->count() === 1 && (int) $existing->guard_id === (int) $guardId
                && $existing->starts_at <= $startsAt->toDateTimeString()
                && $existing->ends_at >= $endsAt->toDateTimeString()) {
                return;
            }

            throw ValidationException::withMessages(['assignForm.reader_id' => 'This reader already has an overlapping assignment.']);
        }

        DB::table('jwm_device_assignments')->insert([
            'tenant_id' => $tenantId, 'jwm_device_id' => $readerId, 'guard_id' => $guardId,
            'starts_at' => $startsAt, 'ends_at' => $endsAt, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function devices(int $tenantId): Builder
    {
        return DB::table('jwm_devices')->where('tenant_id', $tenantId)->whereNull('deleted_at')->where('is_active', true);
    }
}
