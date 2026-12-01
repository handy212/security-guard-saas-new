<?php

namespace App\Livewire\Sites;

use App\Enums\DispatchStatus;
use App\Models\CheckpointTask;
use App\Models\ClientAccount;
use App\Models\DispatchEvent;
use App\Models\PatriotAccountMapping;
use App\Models\PatrolCheckpoint;
use App\Models\PostOrder;
use App\Models\ReportTemplate;
use App\Models\ReportTemplateAssignment;
use App\Models\Site;
use App\Models\SiteDocument;
use App\Models\SiteEmergencyContact;
use App\Models\SiteNote;
use App\Models\SitePost;
use App\Models\SiteReportSchedule;
use App\Models\SiteSlaRequirement;
use App\Models\TaskSubmission;
use App\Models\Tenant;
use App\Models\User;
use App\Services\FileUploadService;
use App\Services\JwmReaderSetup;
use App\Services\PatriotAccountProvisioner;
use App\Services\SiteOverviewService;
use App\Services\TenantFileStorageService;
use App\Support\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

class SiteProfile extends Component
{
    use WithFileUploads;

    private const TABS = [
        'overview', 'profile', 'contacts', 'post_orders', 'tasks', 'tours', 'checkpoints', 'tour-plans', 'kpis', 'files', 'reports',
    ];

    private const TAB_ALIASES = [
        'settings' => 'profile',
        'notes' => 'contacts',
        'guards' => 'overview',
        'tour_tags' => 'checkpoints',
        'geofence' => 'tours',
        'email_reports' => 'reports',
        'checklists' => 'kpis',
    ];

    private const RECORD_EDITOR_PROPERTIES = [
        'contact' => ['contactForm', 'editingContactId'],
        'note' => ['noteForm', 'editingNoteId'],
        'checklist' => ['checklistForm', 'editingChecklistId'],
        'post' => ['postForm', 'editingPostId'],
        'post-order' => ['postOrderForm', 'editingPostOrderId'],
        'file' => ['documentForm', 'documentFile'],
        'task' => ['taskForm', 'editingTaskId'],
        'report-template' => ['reportAssignForm'],
        'report-schedule' => ['reportForm'],
    ];

    #[Locked]
    public ?string $recordEditor = null;

    #[Locked]
    public Site $site;

    #[Url(as: 'tab')]
    public string $activeTab = 'overview';

    public array $profileForm = [];

    public array $readerForm = ['checkpoint_id' => '', 'reader_id' => '', 'tag' => ''];

    public string $patriotClientRef = '';

    public array $contactForm = ['name' => '', 'role' => '', 'phone' => '', 'email' => '', 'priority' => 1];

    public array $noteForm = ['body' => '', 'is_internal' => true];

    public array $documentForm = ['title' => '', 'document_type' => 'general', 'expires_on' => '', 'client_visible' => false];

    public array $postForm = ['name' => '', 'description' => '', 'required_guards' => 1, 'status' => 'active'];

    public array $postOrderForm = ['site_post_id' => '', 'title' => '', 'instructions' => '', 'is_active' => true];

    public array $tagForm = [
        'patrol_route_id' => '', 'name' => '', 'code' => '', 'sequence' => 1,
        'instructions' => '', 'latitude' => '', 'longitude' => '',
    ];

    public array $taskForm = ['patrol_checkpoint_id' => '', 'title' => '', 'response_type' => 'yes_no', 'is_required' => true];

    public array $checklistForm = ['metric' => '', 'target_value' => '', 'frequency' => 'daily', 'grace_minutes' => 0];

    public array $reportAssignForm = ['report_template_id' => '', 'site_post_id' => ''];

    public array $reportForm = ['report_type' => 'daily_activity', 'frequency' => 'weekly', 'recipients' => '', 'is_active' => true];

    public array $settingsForm = [];

    public array $geofenceForm = [];

    #[Locked]
    public bool $geofenceDialogOpen = false;

    public $documentFile;

    public $checkpointImportFile;

    public string $checkpointImportRouteId = '';

    #[Locked]
    public bool $checkpointImportOpen = false;

    #[Locked]
    public ?int $editingContactId = null;

    #[Locked]
    public ?int $editingPostId = null;

    #[Locked]
    public ?int $editingPostOrderId = null;

    #[Locked]
    public ?int $editingTourTagId = null;

    #[Locked]
    public bool $checkpointFormOpen = false;

    #[Locked]
    public ?int $editingTaskId = null;

    #[Locked]
    public ?int $editingChecklistId = null;

    #[Locked]
    public ?int $editingNoteId = null;

    public function mount(Site $site): void
    {
        $this->authorize('view', $site);
        abort_unless((int) $site->tenant_id === (int) TenantContext::id(), 404);

        $this->site = $site;
        $this->patriotClientRef = (string) $site->patriot_client_ref;
        $this->loadProfileForm();
        $this->loadSettingsForm();
        $this->loadGeofenceForm();

        // Canonicalize aliased tabs in the URL (settings → profile, etc.).
        $this->activeTab = $this->resolveTab($this->activeTab);
    }

    public function setTab(string $tab): void
    {
        $this->closeRecordEditor();
        $this->activeTab = $this->resolveTab($tab);
    }

    public function updatedActiveTab(): void
    {
        $this->setTab($this->activeTab);
    }

    private function resolveTab(string $tab): string
    {
        $resolved = self::TAB_ALIASES[$tab] ?? $tab;

        return in_array($resolved, self::TABS, true) ? $resolved : 'overview';
    }

    public function saveProfile(): void
    {
        $this->authorize('update', $this->site);

        if (($this->profileForm['supervisor_user_id'] ?? '') === '') {
            $this->profileForm['supervisor_user_id'] = null;
        }

        $data = $this->validate([
            'profileForm.name' => 'required|string|max:255',
            'profileForm.client_account_id' => 'required|exists:client_accounts,id',
            'profileForm.supervisor_user_id' => 'nullable|integer|exists:users,id',
            'profileForm.address' => 'nullable|string|max:500',
            'profileForm.status' => 'required|in:active,inactive',
            'profileForm.instructions' => 'nullable|string|max:5000',
        ])['profileForm'];

        $data['supervisor_user_id'] = $data['supervisor_user_id'] !== null
            ? (int) $data['supervisor_user_id']
            : null;

        if ($data['supervisor_user_id']) {
            $allowed = User::query()
                ->where('tenant_id', TenantContext::id())
                ->whereKey($data['supervisor_user_id'])
                ->where('status', 'active')
                ->role(['supervisor', 'operations-manager', 'company-admin'])
                ->exists();

            abort_unless($allowed, 422);
        }

        $this->site->update($data);
        $this->site->refresh()->load('clientAccount');
        $this->loadProfileForm();
        session()->flash('status', 'Site profile updated.');
    }

    public function savePatriotMapping(PatriotAccountProvisioner $provisioner): void
    {
        $this->authorize('update', $this->site);
        $this->patriotClientRef = trim($this->patriotClientRef);
        $this->validate(['patriotClientRef' => ['nullable', 'string', 'max:160']]);
        $reference = $this->patriotClientRef === '' ? null : $this->patriotClientRef;
        $tenantId = TenantContext::id();

        DB::transaction(function () use ($tenantId, $reference, $provisioner): void {
            Tenant::query()->lockForUpdate()->findOrFail($tenantId);
            $site = Site::forTenant($tenantId)->lockForUpdate()->findOrFail($this->site->id);
            if ($reference !== null && Site::forTenant($tenantId)->where('patriot_client_ref', $reference)->whereKeyNot($site->id)->exists()) {
                throw ValidationException::withMessages(['patriotClientRef' => 'This Patriot reference is already linked to another site in this company.']);
            }

            $instance = $provisioner->instance();
            $mappings = PatriotAccountMapping::forTenant($tenantId)->where('instance', $instance);
            if ($reference !== null && (clone $mappings)->where('account_reference', $reference)
                ->whereNotNull('site_id')->where('site_id', '!=', $site->id)->exists()) {
                throw ValidationException::withMessages(['patriotClientRef' => 'This Patriot reference already has an account mapping. Reconcile it from Dispatch Center.']);
            }
            if ($site->patriot_client_ref !== null && $site->patriot_client_ref !== $reference) {
                (clone $mappings)->where('account_reference', $site->patriot_client_ref)->where('site_id', $site->id)
                    ->update(['site_id' => null, 'verification_status' => 'pending']);
            }

            $site->forceFill(['patriot_client_ref' => $reference])->save();
            if ($reference !== null) {
                $mappings->where('account_reference', $reference)
                    ->update(['site_id' => $site->id, 'verification_status' => 'verified']);

                DispatchEvent::forTenant($tenantId)->whereNotNull('patriot_job_id')->where('patriot_client_ref', $reference)
                    ->where(fn ($query) => $query->whereNull('patriot_instance')->orWhere('patriot_instance', $instance))
                    ->whereNull('site_id')->where('status', DispatchStatus::OPEN)
                    ->update(['site_id' => $site->id, 'client_account_id' => $site->client_account_id, 'patriot_sync_status' => 'verified']);
            }
        }, attempts: 3);

        $this->site->refresh();
        session()->flash('status', $reference ? 'Patriot site link saved.' : 'Patriot site link removed.');
    }

    public function openGeofenceDialog(): void
    {
        $this->authorize('update', $this->site);
        $this->closeGeofenceDialog();
        $this->geofenceDialogOpen = true;
    }

    public function closeGeofenceDialog(): void
    {
        $this->loadGeofenceForm();
        $this->resetValidation('geofenceForm.*');
        $this->geofenceDialogOpen = false;
    }

    public function saveGeofence(): void
    {
        $this->authorize('update', $this->site);
        $data = $this->validate([
            'geofenceForm.latitude' => 'nullable|required_with:geofenceForm.longitude|numeric|between:-90,90',
            'geofenceForm.longitude' => 'nullable|required_with:geofenceForm.latitude|numeric|between:-180,180',
            'geofenceForm.geofence_radius_meters' => 'integer|min:10|max:5000',
        ])['geofenceForm'];

        $data['latitude'] = $data['latitude'] !== '' && $data['latitude'] !== null ? $data['latitude'] : null;
        $data['longitude'] = $data['longitude'] !== '' && $data['longitude'] !== null ? $data['longitude'] : null;

        $this->site->update($data);
        $this->site->refresh();
        $this->closeGeofenceDialog();
        session()->flash('status', 'Geofence updated.');
    }

    public function openRecordEditor(string $editor): void
    {
        $this->authorize('update', $this->site);
        abort_unless(isset(self::RECORD_EDITOR_PROPERTIES[$editor]), 404);

        $this->closeRecordEditor();
        $this->resetRecordEditor($editor);
        $this->recordEditor = $editor;
    }

    public function closeRecordEditor(): void
    {
        if ($this->recordEditor !== null) {
            $this->resetRecordEditor($this->recordEditor);
        }
    }

    private function resetRecordEditor(string $editor): void
    {
        $properties = self::RECORD_EDITOR_PROPERTIES[$editor];
        $this->reset($properties);
        $this->resetValidation([$properties[0].'.*', ...array_slice($properties, 1)]);
        if ($this->recordEditor === $editor) {
            $this->recordEditor = null;
        }
    }

    public function saveContact(): void
    {
        $this->authorize('update', $this->site);
        $data = $this->validate([
            'contactForm.name' => 'required|string|max:255',
            'contactForm.role' => 'nullable|string|max:120',
            'contactForm.phone' => 'required|string|max:40',
            'contactForm.email' => 'nullable|email|max:255',
            'contactForm.priority' => 'integer|min:1|max:10',
        ])['contactForm'];

        if ($this->editingContactId) {
            SiteEmergencyContact::query()->where('site_id', $this->site->id)->findOrFail($this->editingContactId)->update($data);
        } else {
            SiteEmergencyContact::create($data + ['tenant_id' => TenantContext::id(), 'site_id' => $this->site->id]);
        }

        $this->resetRecordEditor('contact');
        $this->reloadSite();
        session()->flash('status', 'Contact saved.');
    }

    public function editContact(int $id): void
    {
        $this->authorize('update', $this->site);
        $contact = SiteEmergencyContact::query()->where('site_id', $this->site->id)->findOrFail($id);
        $this->openRecordEditor('contact');
        $this->editingContactId = $contact->id;
        $this->contactForm = $contact->only(['name', 'role', 'phone', 'email', 'priority']);
    }

    public function deleteContact(int $id): void
    {
        $this->authorize('update', $this->site);
        SiteEmergencyContact::query()->where('site_id', $this->site->id)->whereKey($id)->delete();
        $this->reloadSite();
    }

    public function addNote(): void
    {
        $this->authorize('update', $this->site);
        $data = $this->validate(['noteForm.body' => 'required|string|max:5000', 'noteForm.is_internal' => 'boolean'])['noteForm'];

        if ($this->editingNoteId) {
            SiteNote::query()->where('site_id', $this->site->id)->findOrFail($this->editingNoteId)->update($data);
            session()->flash('status', 'Note updated.');
        } else {
            SiteNote::create($data + ['tenant_id' => TenantContext::id(), 'site_id' => $this->site->id, 'user_id' => auth()->id()]);
            session()->flash('status', 'Note added.');
        }

        $this->resetRecordEditor('note');
        $this->reloadSite();
    }

    public function editNote(int $id): void
    {
        $this->authorize('update', $this->site);
        $note = SiteNote::query()->where('site_id', $this->site->id)->findOrFail($id);
        $this->openRecordEditor('note');
        $this->editingNoteId = $note->id;
        $this->noteForm = $note->only(['body', 'is_internal']);
    }

    public function deleteNote(int $id): void
    {
        $this->authorize('update', $this->site);
        SiteNote::query()->where('site_id', $this->site->id)->whereKey($id)->delete();
        $this->reloadSite();
    }

    public function uploadDocument(FileUploadService $uploads): void
    {
        $this->authorize('update', $this->site);
        $data = $this->validate([
            'documentForm.title' => 'required|string|max:255',
            'documentForm.document_type' => 'required|string|max:80',
            'documentForm.expires_on' => 'nullable|date',
            'documentForm.client_visible' => 'boolean',
            'documentFile' => 'required|file|max:10240',
        ]);

        $path = $uploads->storeSiteDocument(TenantContext::id(), $this->site->id, $this->documentFile);
        SiteDocument::create([
            'tenant_id' => TenantContext::id(),
            'site_id' => $this->site->id,
            'title' => $data['documentForm']['title'],
            'document_type' => $data['documentForm']['document_type'],
            'file_path' => $path,
            'expires_on' => $data['documentForm']['expires_on'] ?: null,
            'client_visible' => (bool) $data['documentForm']['client_visible'],
        ]);

        $this->resetRecordEditor('file');
        $this->reloadSite();
        session()->flash('status', 'File uploaded.');
    }

    public function deleteDocument(int $id, TenantFileStorageService $storage): void
    {
        $this->authorize('update', $this->site);
        $doc = SiteDocument::query()->where('site_id', $this->site->id)->findOrFail($id);
        $storage->delete($doc->file_path);
        $doc->delete();
        $this->reloadSite();
    }

    public function addPost(): void
    {
        $this->authorize('update', $this->site);
        $data = $this->validate([
            'postForm.name' => 'required|string|max:255',
            'postForm.description' => 'nullable|string|max:1000',
            'postForm.required_guards' => 'integer|min:1',
            'postForm.status' => 'required|in:active,inactive',
        ])['postForm'];

        if ($this->editingPostId) {
            SitePost::query()->where('site_id', $this->site->id)->findOrFail($this->editingPostId)->update($data);
            session()->flash('status', 'Post updated.');
        } else {
            SitePost::create($data + ['tenant_id' => TenantContext::id(), 'site_id' => $this->site->id]);
            session()->flash('status', 'Post added.');
        }

        $this->resetRecordEditor('post');
        $this->reloadSite();
    }

    public function editPost(int $id): void
    {
        $this->authorize('update', $this->site);
        $post = SitePost::query()->where('site_id', $this->site->id)->findOrFail($id);
        $this->openRecordEditor('post');
        $this->editingPostId = $post->id;
        $this->postForm = $post->only(['name', 'description', 'required_guards', 'status']);
    }

    public function deletePost(int $id): void
    {
        $this->authorize('update', $this->site);
        SitePost::query()->where('site_id', $this->site->id)->whereKey($id)->delete();
        $this->reloadSite();
    }

    public function addPostOrder(): void
    {
        $this->authorize('update', $this->site);
        $data = $this->validate([
            'postOrderForm.site_post_id' => ['nullable', 'integer', 'exists:site_posts,id,site_id,'.$this->site->id],
            'postOrderForm.title' => 'required|string|max:255',
            'postOrderForm.instructions' => 'required|string|max:5000',
            'postOrderForm.is_active' => 'boolean',
        ])['postOrderForm'];

        $payload = array_merge($data, [
            'tenant_id' => TenantContext::id(),
            'site_id' => $this->site->id,
            'site_post_id' => filled($data['site_post_id'] ?? null) ? $data['site_post_id'] : null,
        ]);

        if ($this->editingPostOrderId) {
            PostOrder::query()->where('site_id', $this->site->id)->findOrFail($this->editingPostOrderId)->update($payload);
            session()->flash('status', 'Post order updated.');
        } else {
            PostOrder::create($payload + ['version' => 1]);
            session()->flash('status', 'Post order added.');
        }

        $this->resetRecordEditor('post-order');
        $this->reloadSite();
    }

    public function editPostOrder(int $id): void
    {
        $this->authorize('update', $this->site);
        $order = PostOrder::query()->where('site_id', $this->site->id)->findOrFail($id);
        $this->openRecordEditor('post-order');
        $this->editingPostOrderId = $order->id;
        $this->postOrderForm = [
            'site_post_id' => $order->site_post_id ?? '',
            'title' => $order->title,
            'instructions' => $order->instructions,
            'is_active' => (bool) $order->is_active,
        ];
    }

    public function deletePostOrder(int $id): void
    {
        $this->authorize('update', $this->site);
        PostOrder::query()->where('site_id', $this->site->id)->whereKey($id)->delete();
        $this->reloadSite();
    }

    public function openCheckpointForm(): void
    {
        $this->authorize('update', $this->site);
        $this->closeCheckpointForm();

        $routes = $this->site->patrolRoutes;
        if ($routes->count() === 1) {
            $this->tagForm['patrol_route_id'] = $routes->first()->id;
        }

        $this->checkpointFormOpen = true;
    }

    public function closeCheckpointForm(): void
    {
        $this->resetTagForm();
        $this->resetValidation('tagForm.*');
    }

    public function addTourTag(): void
    {
        $this->authorize('update', $this->site);
        $codeRule = Rule::unique('patrol_checkpoints', 'code');
        if ($this->editingTourTagId !== null) {
            $codeRule->ignore($this->editingTourTagId);
        }

        $data = $this->validate([
            'tagForm.patrol_route_id' => ['required', 'integer', Rule::exists('patrol_routes', 'id')
                ->where('site_id', $this->site->id)->where('tenant_id', $this->site->tenant_id)],
            'tagForm.name' => 'required|string|max:255',
            'tagForm.code' => ['required', 'string', 'max:80', $codeRule],
            'tagForm.sequence' => 'integer|min:1',
            'tagForm.instructions' => 'nullable|string|max:1000',
            'tagForm.latitude' => 'nullable|numeric|between:-90,90',
            'tagForm.longitude' => 'nullable|numeric|between:-180,180',
        ])['tagForm'];

        $data['latitude'] = $data['latitude'] !== '' ? $data['latitude'] : null;
        $data['longitude'] = $data['longitude'] !== '' ? $data['longitude'] : null;
        $data['instructions'] = $data['instructions'] !== '' ? $data['instructions'] : null;

        if ($this->editingTourTagId) {
            PatrolCheckpoint::query()
                ->where('tenant_id', TenantContext::id())
                ->whereHas('route', fn ($q) => $q->where('site_id', $this->site->id))
                ->findOrFail($this->editingTourTagId)
                ->update($data);
            session()->flash('status', 'Checkpoint updated.');
        } else {
            PatrolCheckpoint::create($data + [
                'tenant_id' => TenantContext::id(),
                'status' => 'active',
            ]);
            session()->flash('status', 'Checkpoint added.');
        }

        $this->resetTagForm();
        $this->reloadSite();
    }

    public function saveReaderMapping(JwmReaderSetup $setup): void
    {
        $this->authorize('update', $this->site);
        $data = $this->validate([
            'readerForm.checkpoint_id' => ['required', 'integer'],
            'readerForm.reader_id' => ['required', 'integer'],
            'readerForm.tag' => ['required', 'string', 'regex:/\A[A-Za-z0-9_-]{1,100}\z/'],
        ])['readerForm'];
        $checkpoint = PatrolCheckpoint::forTenant(TenantContext::id())
            ->whereHas('route', fn ($query) => $query->where('site_id', $this->site->id))
            ->findOrFail($data['checkpoint_id']);

        $setup->mapCheckpoint($checkpoint, (int) $data['reader_id'], $data['tag']);
        $this->readerForm['tag'] = '';
        session()->flash('status', 'Reader tag mapped.');
    }

    public function removeReaderMapping(int $mappingId): void
    {
        $this->authorize('update', $this->site);
        $tenantId = TenantContext::id();
        $checkpoints = PatrolCheckpoint::forTenant($tenantId)
            ->whereHas('route', fn ($query) => $query->where('site_id', $this->site->id))
            ->select('id');

        $removed = DB::table('jwm_checkpoint_mappings')->where('tenant_id', $tenantId)
            ->whereIn('patrol_checkpoint_id', $checkpoints)->where('id', $mappingId)->delete();
        abort_unless($removed, 404);

        session()->flash('status', 'Reader tag mapping removed.');
    }

    public function editTourTag(int $id): void
    {
        $this->authorize('update', $this->site);
        $tag = PatrolCheckpoint::query()
            ->where('tenant_id', TenantContext::id())
            ->whereHas('route', fn ($q) => $q->where('site_id', $this->site->id))
            ->findOrFail($id);

        $this->closeCheckpointForm();
        $this->checkpointFormOpen = true;
        $this->editingTourTagId = $tag->id;
        $this->tagForm = [
            'patrol_route_id' => $tag->patrol_route_id,
            'name' => $tag->name,
            'code' => $tag->code,
            'sequence' => $tag->sequence,
            'instructions' => $tag->instructions ?? '',
            'latitude' => $tag->latitude ?? '',
            'longitude' => $tag->longitude ?? '',
        ];
    }

    public function openCheckpointImport(): void
    {
        $this->authorize('update', $this->site);
        $this->closeCheckpointImport();

        $routes = $this->site->patrolRoutes;
        if ($routes->count() === 1) {
            $this->checkpointImportRouteId = (string) $routes->first()->id;
        }

        $this->checkpointImportOpen = true;
    }

    public function closeCheckpointImport(): void
    {
        $this->reset('checkpointImportOpen', 'checkpointImportFile', 'checkpointImportRouteId');
        $this->resetValidation(['checkpointImportFile', 'checkpointImportRouteId']);
    }

    public function importCheckpoints(): void
    {
        $this->authorize('update', $this->site);
        $this->validate([
            'checkpointImportFile' => ['required', 'file', 'extensions:csv', 'max:1024'],
            'checkpointImportRouteId' => ['required', 'integer'],
        ], attributes: [
            'checkpointImportFile' => 'CSV file',
            'checkpointImportRouteId' => 'patrol route',
        ]);

        $rows = $this->readCheckpointCsv();
        try {
            DB::transaction(function () use ($rows): void {
                $route = $this->site->patrolRoutes()->where('tenant_id', $this->site->tenant_id)
                    ->lockForUpdate()->find($this->checkpointImportRouteId);
                if ($route === null) {
                    throw ValidationException::withMessages(['checkpointImportRouteId' => 'Choose a patrol route for this site.']);
                }

                $sequence = (int) $route->checkpoints()->max('sequence');
                foreach ($rows as $row) {
                    $sequence = $row['sequence'] === null ? $sequence + 1 : max($sequence, (int) $row['sequence']);
                    $route->checkpoints()->create(array_replace($row, [
                        'tenant_id' => $this->site->tenant_id,
                        'sequence' => $row['sequence'] ?? $sequence,
                        'status' => 'active',
                    ]));
                }
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['checkpointImportFile' => 'A checkpoint code is already in use. Check the file for duplicate or existing codes.']);
        }

        $this->closeCheckpointImport();
        $imported = count($rows);
        session()->flash('status', "Imported {$imported} ".Str::plural('checkpoint', $imported).'.');
    }

    private function readCheckpointCsv(): array
    {
        $stream = $this->checkpointImportFile->readStream();
        if ($stream === false || $stream === null) {
            throw ValidationException::withMessages(['checkpointImportFile' => 'The CSV file could not be read.']);
        }

        try {
            $columns = fgetcsv($stream, escape: '');
            $columns = array_map(fn (?string $value): string => strtolower(trim($value ?? '')), $columns ?: []);
            if ($columns !== []) {
                $columns[0] = ltrim($columns[0], "\xEF\xBB\xBF");
            }
            $optional = ['sequence', 'latitude', 'longitude', 'instructions'];

            if (array_diff(['name', 'code'], $columns) || array_diff($columns, ['name', 'code', ...$optional])
                || count($columns) !== count(array_unique($columns))) {
                throw ValidationException::withMessages(['checkpointImportFile' => 'Use name and code headers. Optional headers are sequence, latitude, longitude, and instructions.']);
            }

            $rows = [];
            $line = 1;
            while (($values = fgetcsv($stream, escape: '')) !== false) {
                $line++;
                if ($values === [null]) {
                    continue;
                }
                if (count($values) !== count($columns) || count($rows) >= 500) {
                    throw ValidationException::withMessages(['checkpointImportFile' => "Invalid CSV record {$line}. Check the column count and limit the file to 500 checkpoints."]);
                }

                $row = array_combine($columns, array_map(fn (?string $value): ?string => filled(trim($value ?? '')) ? trim($value) : null, $values))
                    + array_fill_keys($optional, null);
                $validator = Validator::make($row, [
                    'name' => 'required|string|max:255',
                    'code' => 'required|string|max:80',
                    'sequence' => 'nullable|integer|min:1|max:2147483647',
                    'latitude' => 'nullable|numeric|between:-90,90',
                    'longitude' => 'nullable|numeric|between:-180,180',
                    'instructions' => 'nullable|string|max:1000',
                ]);

                if ($validator->fails()) {
                    throw ValidationException::withMessages(['checkpointImportFile' => "CSV record {$line}. ".$validator->errors()->first()]);
                }
                $rows[] = $validator->validated();
            }

            if ($rows === []) {
                throw ValidationException::withMessages(['checkpointImportFile' => 'Add at least one checkpoint to the CSV.']);
            }

            return $rows;
        } finally {
            fclose($stream);
        }
    }

    public function deleteTourTag(int $id): void
    {
        $this->authorize('update', $this->site);
        $checkpoint = PatrolCheckpoint::forTenant($this->site->tenant_id)
            ->whereHas('route', fn ($query) => $query->where('site_id', $this->site->id))
            ->findOrFail($id);

        $checkpoint->delete();

        if ($this->editingTourTagId === $id) {
            $this->closeCheckpointForm();
        }

        session()->flash('status', 'Checkpoint deleted.');
    }

    public function addTask(): void
    {
        $this->authorize('update', $this->site);
        $data = $this->validate([
            'taskForm.patrol_checkpoint_id' => 'required|exists:patrol_checkpoints,id',
            'taskForm.title' => 'required|string|max:255',
            'taskForm.response_type' => 'required|in:yes_no,text,number,photo',
            'taskForm.is_required' => 'boolean',
        ])['taskForm'];

        if ($this->editingTaskId) {
            CheckpointTask::query()
                ->where('tenant_id', TenantContext::id())
                ->findOrFail($this->editingTaskId)
                ->update($data);
            session()->flash('status', 'Task updated.');
        } else {
            CheckpointTask::create($data + ['tenant_id' => TenantContext::id(), 'sort_order' => 1]);
            session()->flash('status', 'Task added.');
        }

        $this->resetRecordEditor('task');
    }

    public function editTask(int $id): void
    {
        $this->authorize('update', $this->site);
        $task = CheckpointTask::query()->where('tenant_id', TenantContext::id())->findOrFail($id);
        $this->openRecordEditor('task');
        $this->editingTaskId = $task->id;
        $this->taskForm = $task->only(['patrol_checkpoint_id', 'title', 'response_type', 'is_required']);
    }

    public function deleteTask(int $id): void
    {
        $this->authorize('update', $this->site);
        CheckpointTask::query()->where('tenant_id', TenantContext::id())->whereKey($id)->delete();
    }

    public function addChecklist(): void
    {
        $this->authorize('update', $this->site);
        $data = $this->validate([
            'checklistForm.metric' => 'required|string|max:255',
            'checklistForm.target_value' => 'required|string|max:120',
            'checklistForm.frequency' => 'required|in:daily,weekly,monthly',
            'checklistForm.grace_minutes' => 'integer|min:0',
        ])['checklistForm'];

        if ($this->editingChecklistId) {
            SiteSlaRequirement::query()->where('site_id', $this->site->id)->findOrFail($this->editingChecklistId)->update($data);
            session()->flash('status', 'Checklist item updated.');
        } else {
            SiteSlaRequirement::create($data + [
                'tenant_id' => TenantContext::id(),
                'site_id' => $this->site->id,
                'is_active' => true,
            ]);
            session()->flash('status', 'Checklist item added.');
        }

        $this->resetRecordEditor('checklist');
        $this->reloadSite();
    }

    public function editChecklist(int $id): void
    {
        $this->authorize('update', $this->site);
        $item = SiteSlaRequirement::query()->where('site_id', $this->site->id)->findOrFail($id);
        $this->openRecordEditor('checklist');
        $this->editingChecklistId = $item->id;
        $this->checklistForm = $item->only(['metric', 'target_value', 'frequency', 'grace_minutes']);
    }

    public function deleteChecklist(int $id): void
    {
        $this->authorize('update', $this->site);
        SiteSlaRequirement::query()->where('site_id', $this->site->id)->whereKey($id)->delete();
        $this->reloadSite();
    }

    public function assignReport(): void
    {
        $this->authorize('update', $this->site);
        $data = $this->validate([
            'reportAssignForm.report_template_id' => 'required|exists:report_templates,id',
            'reportAssignForm.site_post_id' => ['nullable', 'integer', 'exists:site_posts,id,site_id,'.$this->site->id],
        ])['reportAssignForm'];

        ReportTemplateAssignment::firstOrCreate([
            'tenant_id' => TenantContext::id(),
            'report_template_id' => $data['report_template_id'],
            'site_id' => $this->site->id,
            'site_post_id' => filled($data['site_post_id'] ?? null) ? $data['site_post_id'] : null,
        ]);

        $this->resetRecordEditor('report-template');
        $this->reloadSite();
        session()->flash('status', 'Report template assigned.');
    }

    public function removeReportAssignment(int $id): void
    {
        $this->authorize('update', $this->site);
        ReportTemplateAssignment::query()->where('site_id', $this->site->id)->whereKey($id)->delete();
        $this->reloadSite();
    }

    public function addReportSchedule(): void
    {
        $this->authorize('update', $this->site);
        $data = $this->validate([
            'reportForm.report_type' => 'required|in:daily_activity,patrol_summary,incidents,custom',
            'reportForm.frequency' => 'required|in:daily,weekly,monthly',
            'reportForm.recipients' => 'required|string|max:1000',
            'reportForm.is_active' => 'boolean',
        ])['reportForm'];

        $recipients = array_values(array_filter(array_map('trim', explode(',', $data['recipients']))));
        foreach ($recipients as $email) {
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->addError('reportForm.recipients', "Invalid email: {$email}");

                return;
            }
        }

        SiteReportSchedule::create([
            'tenant_id' => TenantContext::id(),
            'site_id' => $this->site->id,
            'report_type' => $data['report_type'],
            'frequency' => $data['frequency'],
            'recipients' => $recipients,
            'is_active' => (bool) $data['is_active'],
        ]);

        $this->resetRecordEditor('report-schedule');
        $this->reloadSite();
        session()->flash('status', 'Email report schedule added.');
    }

    public function deleteReportSchedule(int $id): void
    {
        $this->authorize('update', $this->site);
        SiteReportSchedule::query()->where('site_id', $this->site->id)->whereKey($id)->delete();
        $this->reloadSite();
    }

    public function saveSettings(): void
    {
        $this->authorize('update', $this->site);
        $data = $this->validate([
            'settingsForm.risk_level' => 'sometimes|required|in:standard,high,critical',
            'settingsForm.require_geofence_clock_in' => 'boolean',
            'settingsForm.notify_on_incident' => 'boolean',
            'settingsForm.patrol_reminder_minutes' => 'integer|min:0|max:240',
            'settingsForm.show_in_client_portal' => 'boolean',
        ])['settingsForm'];

        $this->site->update(['settings' => array_replace($this->site->settings ?? [], $data)]);
        $this->site->refresh();
        $this->loadSettingsForm();
        session()->flash('status', 'Site settings saved.');
    }

    public function render(SiteOverviewService $overview)
    {
        $this->reloadSite();
        $tenantId = TenantContext::id();
        $stats = $overview->stats($this->site, $tenantId);
        $markers = $overview->mapMarkers($this->site);
        $mapCenter = $overview->mapCenter($this->site);
        $upcomingShifts = $overview->upcomingShifts($this->site, $tenantId);

        $checkpoints = PatrolCheckpoint::query()
            ->where('tenant_id', $tenantId)
            ->whereHas('route', fn ($q) => $q->where('site_id', $this->site->id))
            ->with('route')
            ->orderBy('sequence')
            ->get();

        $tasks = CheckpointTask::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('patrol_checkpoint_id', $checkpoints->pluck('id'))
            ->with('checkpoint.route')
            ->orderBy('sort_order')
            ->get();

        $taskSubmissions = TaskSubmission::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('checkpoint_task_id', $tasks->pluck('id'))
            ->with(['task', 'scan.assignedGuard', 'scan.checkpoint'])
            ->latest()
            ->limit(40)
            ->get();

        $peopleBadge = $this->site->emergencyContacts->count() + $this->site->notes->count();
        $reportsBadge = $this->site->reportAssignments->count() + $this->site->reportSchedules->count();

        $profileTabs = [
            'overview' => ['label' => 'Overview', 'hint' => 'Map, KPIs, shifts', 'group' => 'Overview'],
            'profile' => ['label' => 'Profile', 'hint' => 'Details and preferences', 'group' => 'Overview'],
            'contacts' => ['label' => 'Contacts', 'hint' => 'Emergency contacts and notes', 'group' => 'People', 'badge' => $this->badge($peopleBadge)],
            'post_orders' => ['label' => 'Post Orders', 'hint' => 'Posts and orders', 'group' => 'Operations', 'badge' => $this->badge($this->site->postOrders->count())],
            'tasks' => ['label' => 'Tasks', 'hint' => 'Checkpoint tasks', 'group' => 'Operations', 'badge' => $this->badge($tasks->count())],
            'checkpoints' => ['label' => 'Checkpoints', 'hint' => 'Tags, reader mappings, import, and cleanup', 'group' => 'Patrol', 'badge' => $this->badge($checkpoints->count()), 'icon' => 'patrols'],
            'tours' => ['label' => 'Geofence', 'hint' => 'Site coordinates and clock-in radius', 'group' => 'Patrol'],
            'tour-plans' => ['label' => 'Tour plans', 'hint' => 'Checkpoints, schedules, and rest days', 'group' => 'Patrol'],
            'kpis' => ['label' => 'SLA & Checklists', 'hint' => 'Compliance targets', 'group' => 'Compliance', 'badge' => $this->badge($this->site->slaRequirements->count())],
            'files' => ['label' => 'Files', 'hint' => 'Documents', 'group' => 'Compliance', 'badge' => $this->badge($this->site->documents->count())],
            'reports' => ['label' => 'Reports', 'hint' => 'Templates and email schedules', 'group' => 'Compliance', 'badge' => $this->badge($reportsBadge)],
        ];

        return view('livewire.sites.site-profile', [
            'profileTabs' => $profileTabs,
            'checkpointReaders' => $this->activeTab === 'checkpoints' && $checkpoints->isNotEmpty() && auth()->user()->can('update', $this->site)
                ? app(JwmReaderSetup::class)->readers($tenantId)
                    ->filter(fn (\stdClass $reader): bool => $reader->site_id === null || (int) $reader->site_id === $this->site->id)
                : collect(),
            'readerMappings' => $this->activeTab === 'checkpoints'
                ? DB::table('jwm_checkpoint_mappings as mapping')
                    ->join('jwm_devices as device', 'device.id', '=', 'mapping.jwm_device_id')
                    ->where('mapping.tenant_id', $tenantId)->where('device.tenant_id', $tenantId)
                    ->whereIn('mapping.patrol_checkpoint_id', $checkpoints->pluck('id'))
                    ->get(['mapping.id', 'mapping.patrol_checkpoint_id', 'mapping.external_id', 'device.name'])->groupBy('patrol_checkpoint_id')
                : collect(),
            'stats' => $stats,
            'mapMarkers' => $markers,
            'mapCenter' => $mapCenter,
            'checkpointMapMarkers' => $this->activeTab === 'tours' ? $overview->checkpointMarkers($checkpoints) : [],
            'upcomingShifts' => $upcomingShifts,
            'checkpoints' => $checkpoints,
            'tasks' => $tasks,
            'taskSubmissions' => $taskSubmissions,
            'clients' => ClientAccount::orderBy('name')->get(),
            'supervisorCandidates' => User::query()
                ->where('tenant_id', $tenantId)
                ->where('status', 'active')
                ->role(['supervisor', 'operations-manager', 'company-admin'])
                ->orderBy('name')
                ->get(['id', 'name', 'phone', 'email']),
            'reportTemplates' => ReportTemplate::where('tenant_id', $tenantId)->where('is_active', true)->orderBy('name')->get(),
            'documentTypes' => config('site_profile.document_types', []),
            'reportTypes' => config('site_profile.report_types', []),
            'frequencies' => config('site_profile.report_frequencies', []),
        ])->layout('layouts.app');
    }

    private function reloadSite(): void
    {
        $this->site->load([
            'clientAccount',
            'posts' => fn ($q) => $q->orderBy('name'),
            'postOrders' => fn ($q) => $q->latest(),
            'patrolRoutes' => fn ($q) => $q->orderBy('name'),
            'emergencyContacts' => fn ($q) => $q->orderBy('priority'),
            'documents' => fn ($q) => $q->latest(),
            'notes' => fn ($q) => $q->latest(),
            'notes.author',
            'slaRequirements',
            'reportAssignments.template',
            'reportSchedules' => fn ($q) => $q->latest(),
        ]);
    }

    private function loadProfileForm(): void
    {
        $this->profileForm = $this->site->only([
            'name', 'client_account_id', 'supervisor_user_id', 'address', 'status', 'instructions',
        ]);
        $this->profileForm['supervisor_user_id'] = $this->site->supervisor_user_id ?? '';
    }

    private function loadGeofenceForm(): void
    {
        $this->geofenceForm = [
            'latitude' => $this->site->latitude ?? '',
            'longitude' => $this->site->longitude ?? '',
            'geofence_radius_meters' => $this->site->geofence_radius_meters ?? 150,
        ];
    }

    private function loadSettingsForm(): void
    {
        $this->settingsForm = $this->site->resolvedSettings();
    }

    private function resetTagForm(): void
    {
        $this->checkpointFormOpen = false;
        $this->editingTourTagId = null;
        $this->tagForm = [
            'patrol_route_id' => '', 'name' => '', 'code' => '', 'sequence' => 1,
            'instructions' => '', 'latitude' => '', 'longitude' => '',
        ];
    }

    private function badge(int $count): ?string
    {
        return $count > 0 ? (string) $count : null;
    }
}
