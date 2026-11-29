<?php

namespace App\Console\Commands;

use App\Models\Guard;
use App\Models\PatrolCheckpoint;
use App\Models\User;
use App\Services\JwmReaderSetup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProvisionJwmReader extends Command
{
    protected $signature = 'jwm:provision
        {user : Tenant account that owns the bridge token}
        {serial : Reader serial reported by the TCP decoder}
        {guard : Internal guard ID}
        {guard-tag : External guard ID}
        {--checkpoint=* : External tag and internal checkpoint ID, separated by a colon}
        {--hours=8 : Device assignment duration beginning now}';

    protected $description = 'Configure a JWM pilot reader and issue a device-bound ingestion token';

    public function handle(JwmReaderSetup $setup): int
    {
        $user = User::find($this->argument('user'));
        $guard = $user?->tenant_id ? Guard::forTenant($user->tenant_id)->find($this->argument('guard')) : null;
        $serial = $this->argument('serial');
        $guardTag = $this->argument('guard-tag');
        $hours = filter_var($this->option('hours'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 168]]);
        $tagPattern = '/\A[A-Za-z0-9_-]{1,100}\z/';

        if (! $guard || ! $hours || ! preg_match($tagPattern, $guardTag)
            || ! preg_match('/\A[0-9]{1,100}\z/', $serial) || ! $this->option('checkpoint')) {
            $this->error('Use a tenant user and guard, a numeric reader serial, a valid guard tag, and at least one checkpoint mapping.');

            return self::FAILURE;
        }

        $checkpoints = [];
        foreach ($this->option('checkpoint') as $entry) {
            [$tag, $id] = array_pad(explode(':', $entry, 2), 2, '');
            if (! preg_match($tagPattern, $tag) || ! ctype_digit($id)
                || ! PatrolCheckpoint::forTenant($user->tenant_id)->whereKey($id)->exists()) {
                $this->error('Each checkpoint must be a valid tag and a checkpoint ID from this tenant.');

                return self::FAILURE;
            }
            $checkpoints[] = ['tag' => $tag, 'id' => (int) $id];
        }

        [$id, $plainToken] = DB::transaction(function () use ($user, $serial, $guard, $guardTag, $checkpoints, $hours, $setup): array {
            DB::table('tenants')->where('id', $user->tenant_id)->lockForUpdate()->first();
            $identity = ['tenant_id' => $user->tenant_id, 'reader_number' => $serial];
            DB::table('jwm_devices')->insertOrIgnore($identity + [
                'name' => 'JWM '.$serial,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $reader = DB::table('jwm_devices')->where($identity)->lockForUpdate()->first();
            if ($reader->deleted_at !== null) {
                throw ValidationException::withMessages(['serial' => 'This reader was deleted.']);
            }
            $token = $user->createToken('JWM '.$serial, ['jwm:ingest']);
            DB::table('jwm_devices')->where('id', $reader->id)->update([
                'bridge_token_id' => $token->accessToken->id,
                'is_active' => true,
                'updated_at' => now(),
            ]);

            $start = now()->utc();
            $mapping = ['tenant_id' => $user->tenant_id, 'jwm_device_id' => $reader->id];
            $setup->mapGuard($guard, $reader->id, $guardTag);
            foreach ($checkpoints as $checkpoint) {
                DB::table('jwm_checkpoint_mappings')->updateOrInsert(
                    $mapping + ['external_id_hash' => hash('sha256', $checkpoint['tag'])],
                    ['external_id' => $checkpoint['tag'], 'patrol_checkpoint_id' => $checkpoint['id'], 'updated_at' => $start],
                );
            }

            DB::table('jwm_device_assignments')->where($mapping)->where('starts_at', '<=', $start)
                ->where('ends_at', '>', $start)->update(['ends_at' => $start, 'updated_at' => $start]);
            DB::table('jwm_device_assignments')->insert($mapping + [
                'guard_id' => $guard->id,
                'starts_at' => $start,
                'ends_at' => $start->copy()->addHours($hours),
                'created_at' => $start,
                'updated_at' => $start,
            ]);

            return [$reader->id, $token->plainTextToken];
        });

        $this->line('Device ID: '.$id);
        $this->line('Bridge token: '.$plainToken);

        return self::SUCCESS;
    }
}
