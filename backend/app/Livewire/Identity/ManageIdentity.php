<?php

namespace App\Livewire\Identity;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Modules\Identity\Access;
use App\Modules\Identity\IdentityAdministration;
use App\Support\Errors\DomainError;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

abstract class ManageIdentity extends Component
{
    use WithPagination;

    public string $search = '';

    public string $activeFilter = '';

    public bool $formOpen = false;

    #[Locked]
    public ?string $editingId = null;

    #[Locked]
    public string $requestKey = '';

    /** @var array<string, mixed> */
    public array $form = [];

    public string $notice = '';

    public string $failure = '';

    abstract protected function kind(): string;

    public function mount(): void
    {
        $this->authorizeAccess();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedActiveFilter(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        $this->authorizeAccess();
        $this->resetValidation();
        $this->editingId = null;
        $this->requestKey = (string) Str::uuid();
        $this->form = match ($this->kind()) {
            'users' => ['name' => '', 'username' => '', 'email' => '', 'password' => '', 'is_active' => true, 'role_ids' => [], 'site_ids' => []],
            'roles' => ['code' => '', 'name' => '', 'permission_ids' => []],
            default => ['code' => '', 'name' => '', 'location_note' => '', 'is_active' => true],
        };
        $this->notice = '';
        $this->failure = '';
        $this->formOpen = true;
    }

    public function edit(string $id): void
    {
        $this->authorizeAccess();
        $record = $this->query()->findOrFail($id);
        $this->resetValidation();
        $this->editingId = $record->id;
        $this->requestKey = (string) Str::uuid();
        $this->form = ['name' => $record->name, 'version' => $record->version];
        if ($record instanceof User) {
            $this->form += ['username' => $record->username, 'email' => $record->email, 'password' => '', 'is_active' => (bool) $record->is_active, 'role_ids' => $record->roles->pluck('id')->all(), 'site_ids' => $record->sites->pluck('id')->all()];
        } elseif ($record instanceof Role) {
            $this->form += ['code' => $record->code, 'permission_ids' => $record->permissions->pluck('id')->all()];
        } else {
            $this->form += ['code' => $record->code, 'location_note' => $record->location_note ?? '', 'is_active' => (bool) $record->is_active];
        }
        $this->failure = '';
        $this->formOpen = true;
    }

    public function cancel(): void
    {
        $this->formOpen = false;
        $this->form = [];
        $this->resetValidation();
    }

    public function save(): void
    {
        $this->authorizeAccess();
        $this->resetValidation();
        $this->notice = '';
        $this->failure = '';
        try {
            $administration = app(IdentityAdministration::class);
            $result = match ($this->kind()) {
                'users' => $administration->saveUser(auth()->user(), $this->requestKey, $this->form, $this->editingId),
                'roles' => $administration->saveRole(auth()->user(), $this->requestKey, $this->form, $this->editingId),
                default => $administration->saveSite(auth()->user(), $this->requestKey, $this->form, $this->editingId),
            };
            $this->notice = 'Đã lưu thành công. Mã: '.$result['document_id'];
            $this->form = [];
            $this->formOpen = false;
            $this->requestKey = (string) Str::uuid();
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError('form.'.$field, $message);
                }
            }
        } catch (DomainError $exception) {
            $this->failure = $exception->getMessage();
        }
    }

    private function authorizeAccess(): void
    {
        app(Access::class)->authorize(auth()->user(), 'identity.manage');
    }

    /** @return Builder<User>|Builder<Role>|Builder<Site> */
    private function query(): Builder
    {
        $query = match ($this->kind()) {
            'users' => User::query()->with(['roles', 'sites']),
            'roles' => Role::query()->with('permissions'),
            default => Site::query(),
        };
        if ($this->search !== '') {
            $search = '%'.str_replace(['=', '%', '_'], ['==', '=%', '=_'], $this->search).'%';
            $column = $this->kind() === 'users' ? 'email' : 'code';
            $query->where(function ($query) use ($search, $column): void {
                $query->whereRaw("name LIKE ? ESCAPE '='", [$search])
                    ->orWhereRaw("CONVERT({$column} USING utf8mb4) LIKE ? ESCAPE '='", [$search]);
                if ($this->kind() === 'users') {
                    $query->orWhereRaw("CONVERT(username USING utf8mb4) LIKE ? ESCAPE '='", [$search]);
                }
            });
        }
        if ($this->kind() !== 'roles' && in_array($this->activeFilter, ['1', '0'], true)) {
            $query->where('is_active', $this->activeFilter === '1');
        }

        return $query;
    }

    public function render(): View
    {
        $this->authorizeAccess();

        return view('livewire.identity.manage', [
            'kind' => $this->kind(),
            'records' => $this->query()->orderBy('name')->paginate(20),
            'roles' => $this->formOpen && $this->kind() === 'users' ? Role::query()->orderBy('name')->get(['id', 'name']) : collect(),
            'sites' => $this->formOpen && $this->kind() === 'users' ? Site::query()->orderBy('code')->get(['id', 'code', 'name', 'is_active']) : collect(),
            'permissions' => $this->formOpen && $this->kind() === 'roles' ? Permission::query()->orderBy('code')->get(['id', 'code', 'name']) : collect(),
        ])->layout('layouts::app');
    }
}
