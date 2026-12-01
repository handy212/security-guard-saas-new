<?php

namespace App\Livewire\Settings;

use App\Livewire\Concerns\AuthorizesModuleAccess;
use App\Livewire\Concerns\HasFormDrawer;
use App\Models\ClientAccount;
use App\Models\Site;
use App\Services\AuditLogService;
use App\Services\JwmReaderSetup;
use App\Support\TenantContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Laravel\Sanctum\PersonalAccessToken;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithoutUrlPagination;
use Livewire\WithPagination;

class PatrolReaders extends Component
{
    use AuthorizesModuleAccess, HasFormDrawer;
    use WithoutUrlPagination, WithPagination;

    #[Locked]
    public ?int $editingId = null;

    public array $form = ['name' => '', 'reader_number' => '', 'client_account_id' => '', 'site_id' => ''];

    public string $search = '';

    public string $readerStatus = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'readerStatus'], true)) {
            $this->resetPage();
        }
    }

    public function updatedFormClientAccountId(): void
    {
        $this->form['site_id'] = '';
        $this->resetValidation('form.site_id');
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'readerStatus');
        $this->resetPage();
    }

    private ?string $gatewayToken = null;

    private ?int $gatewayReaderId = null;

    public function openForm(): void
    {
        $this->authorizeReaderManagement();
        $this->closeDrawer();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $this->authorizeReaderManagement();
        $reader = $this->readers()->find($id);
        abort_unless($reader, 404);
        $this->editingId = $reader->id;
        $this->form = [
            'name' => $reader->name,
            'reader_number' => $reader->reader_number,
            'client_account_id' => (string) ($reader->client_account_id ?? ''),
            'site_id' => (string) ($reader->site_id ?? ''),
        ];
        $this->resetValidation();
        $this->showForm = true;
    }

    public function closeDrawer(): void
    {
        $this->reset('showForm', 'editingId', 'form');
        $this->resetValidation();
    }

    public function save(AuditLogService $audit, JwmReaderSetup $setup): void
    {
        $this->authorizeReaderManagement();
        $tenantId = TenantContext::id();
        $rules = [
            'form.name' => ['required', 'string', 'max:255'],
            'form.client_account_id' => ['nullable', 'required_with:form.site_id', 'integer',
                Rule::exists('client_accounts', 'id')->where('tenant_id', $tenantId)],
            'form.site_id' => ['nullable', 'integer', Rule::exists('sites', 'id')
                ->where('tenant_id', $tenantId)->where('client_account_id', $this->selectedClientId())],
        ];
        if ($this->editingId === null) {
            $rules['form.reader_number'] = ['required', 'string', 'regex:/\A[0-9]{1,100}\z/',
                Rule::unique('jwm_devices', 'reader_number')->where('tenant_id', TenantContext::id())];
        }
        $data = $this->validate($rules, attributes: [
            'form.name' => 'device name',
            'form.reader_number' => 'reader serial',
            'form.client_account_id' => 'client',
            'form.site_id' => 'site',
        ])['form'];
        $data['client_account_id'] = filled($data['client_account_id'] ?? null) ? (int) $data['client_account_id'] : null;
        $data['site_id'] = filled($data['site_id'] ?? null) ? (int) $data['site_id'] : null;

        if ($this->editingId !== null) {
            $setup->updatePlacement($tenantId, $this->editingId, $data);
            $id = $this->editingId;
            $action = 'patrol_reader.updated';
        } else {
            $id = $this->readers()->insertOrIgnore($data + [
                'tenant_id' => TenantContext::id(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            if (! $id) {
                $this->addError('form.reader_number', 'This reader is already registered for this company.');

                return;
            }
            $id = $this->readers()->where('reader_number', $data['reader_number'])->value('id');
            $action = 'patrol_reader.registered';
        }

        $audit->record($action, metadata: ['reader_id' => $id]);
        $this->closeDrawer();
        $this->resetPage();
        session()->flash('status', 'Reader saved.');
    }

    public function setActive(int $id, bool $active, AuditLogService $audit): void
    {
        $this->authorizeReaderManagement();
        abort_unless($this->readers()->where('id', $id)->exists(), 404);
        $this->readers()->where('id', $id)->update(['is_active' => $active, 'updated_at' => now()]);
        $audit->record($active ? 'patrol_reader.enabled' : 'patrol_reader.disabled', metadata: ['reader_id' => $id]);
        session()->flash('status', $active ? 'Reader enabled.' : 'Reader disabled.');
    }

    public function delete(int $id, AuditLogService $audit): void
    {
        $this->authorizeReaderManagement();

        DB::transaction(function () use ($id, $audit): void {
            $reader = $this->readers()->lockForUpdate()->find($id);
            abort_unless($reader, 404);
            $previous = $reader->bridge_token_id ? PersonalAccessToken::find($reader->bridge_token_id) : null;

            $this->readers()->where('id', $id)->update([
                'deleted_at' => now(), 'is_active' => false, 'bridge_token_id' => null, 'updated_at' => now(),
            ]);
            if ($previous?->abilities === ['jwm:ingest']
                && ! DB::table('jwm_devices')->where('bridge_token_id', $previous->id)->exists()) {
                $previous->delete();
            }

            $audit->record('patrol_reader.deleted', metadata: ['reader_id' => $id]);
        }, 3);

        if ($this->editingId === $id) {
            $this->closeDrawer();
        }
        $this->resetPage();
        session()->flash('status', 'Reader deleted. Patrol history was retained.');
    }

    public function rotateToken(int $id, AuditLogService $audit): void
    {
        $this->authorizeReaderManagement();
        $user = auth()->user();

        $this->gatewayToken = DB::transaction(function () use ($id, $user, $audit): string {
            $reader = $this->readers()->lockForUpdate()->find($id);
            abort_unless($reader, 404);
            abort_unless($reader->is_active, 409, 'Enable the reader before issuing a token.');
            $previous = $reader->bridge_token_id ? PersonalAccessToken::find($reader->bridge_token_id) : null;
            $token = $user->createToken('JWM '.$reader->reader_number, ['jwm:ingest']);
            $this->readers()->where('id', $id)->update([
                'bridge_token_id' => $token->accessToken->id, 'updated_at' => now(),
            ]);
            if ($previous?->abilities === ['jwm:ingest']) {
                $previous->delete();
            }
            $audit->record('patrol_reader.token_issued', metadata: ['reader_id' => $id]);

            return $token->plainTextToken;
        }, 3);
        $this->gatewayReaderId = $id;
    }

    public function render()
    {
        $this->authorizeReaderManagement();
        $tenantId = TenantContext::id();

        $search = trim($this->search);
        $readers = $this->readers()
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $matches) => $matches
                ->whereLike('name', '%'.$search.'%')->orWhereLike('reader_number', '%'.$search.'%')))
            ->when(in_array($this->readerStatus, ['active', 'inactive'], true), fn (Builder $query) => $query
                ->where('is_active', $this->readerStatus === 'active'))
            ->select('jwm_devices.*')->selectSub(
                DB::table('jwm_device_events')->where('tenant_id', $tenantId)
                    ->whereColumn('jwm_device_id', 'jwm_devices.id')->selectRaw('MAX(created_at)'),
                'last_upload_at',
            )->orderBy('name')->orderBy('id')->simplePaginate(25);

        return view('livewire.settings.patrol-readers', [
            'readers' => $readers,
            'clients' => ClientAccount::forTenant($tenantId)
                ->when(! $this->showForm, fn ($query) => $query->whereKey($readers->pluck('client_account_id')->filter()->all()))
                ->orderBy('name')->get(['id', 'name'])->keyBy('id'),
            'assignedSites' => Site::forTenant($tenantId)->whereKey($readers->pluck('site_id')->filter()->all())
                ->get(['id', 'name'])->keyBy('id'),
            'selectedClientId' => $this->selectedClientId(),
            'availableSites' => $this->showForm && $this->selectedClientId() !== null
                ? Site::forTenant($tenantId)->where('client_account_id', $this->selectedClientId())->orderBy('name')->get(['id', 'name'])
                : collect(),
            'gatewayToken' => $this->gatewayToken,
            'gatewayReaderId' => $this->gatewayReaderId,
        ])->layout('layouts.app');
    }

    private function selectedClientId(): ?int
    {
        $id = filter_var($this->form['client_account_id'] ?? null, FILTER_VALIDATE_INT);

        return $id === false ? null : $id;
    }

    private function readers(): Builder
    {
        return DB::table('jwm_devices')->where('tenant_id', TenantContext::id())->whereNull('deleted_at');
    }

    private function authorizeReaderManagement(): void
    {
        $this->authorizePermission('settings.manage');
        abort_unless((int) auth()->user()->tenant_id === TenantContext::id(), 403);
    }
}
