<?php

declare(strict_types=1);

namespace App\Livewire\Pages\User;

use App\Models\User;
use App\Traits\ConfirmDeletionModal;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\Factory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Mary\Traits\Toast;

#[Layout('components.layouts.app')]
final class IndexUsers extends Component
{
    use ConfirmDeletionModal;
    use Toast;
    use WithPagination;

    /** @var array<string, string> */
    #[Url]
    public array $sortBy = ['column' => 'name', 'direction' => 'asc'];

    #[Url]
    public string $search = '';

    #[Url]
    public int $perPage = 10;

    public bool $createUserModal = false;

    public bool $editUserModal = false;

    public string $editUserId = '';

    public string $name = '';

    public string $email = '';

    public bool $verified = true;

    public string $password = '';

    public string $password_confirmation = '';

    public bool $is_active = true;

    public bool $is_admin = false;

    /**
     * Only admins can open the page.
     */
    public function mount(): void
    {
        abort_if(auth()->user()->cannot('viewAny', User::class), 403);
    }

    /**
     * @return LengthAwarePaginator<int, User>
     */
    #[Computed]
    public function users(): LengthAwarePaginator
    {
        $allowedPerPage = [10, 20, 50, 100];

        return User::query()
            ->when($this->search, fn (Builder $query) => $query->where('name', 'like', "%$this->search%")
                ->orWhere('email', 'like', "%$this->search%"))
            ->orderBy(...array_values($this->sortBy))
            ->paginate(in_array($this->perPage, $allowedPerPage, true) ? $this->perPage : $allowedPerPage[0]);
    }

    /**
     * Open the create modal with an empty form.
     */
    public function openCreateUserModal(): void
    {
        abort_if(auth()->user()->cannot('create', User::class), 403);

        $this->reset('name', 'email', 'password', 'password_confirmation', 'is_active', 'is_admin');
        $this->resetErrorBag();

        $this->createUserModal = true;
    }

    /**
     * Create a user with a verified email address from the form.
     */
    public function createUser(): void
    {
        abort_if(auth()->user()->cannot('create', User::class), 403);

        $this->email = mb_strtolower($this->email);

        /** @var array{
         *     name: string,
         *     email: string,
         *     password: string,
         *     is_active: bool,
         *     is_admin: bool
         * }
         * $validated
         */
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
            'is_active' => ['boolean'],
            'is_admin' => ['boolean'],
        ]);

        $validated['password'] = Hash::make($validated['password']);
        $validated['email_verified_at'] = Date::now();

        User::query()->create($validated);

        $this->createUserModal = false;
        $this->success(__('User created successfully'));
    }

    /**
     * Open the edit modal with the data of the user.
     */
    public function openEditUserModal(string $id): void
    {
        $user = User::query()->findOrFail($id);
        abort_if(auth()->user()->cannot('update', $user), 403);

        $this->editUserId = $id;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->password = '';
        $this->password_confirmation = '';
        $this->verified = $user->email_verified_at !== null;
        $this->is_active = $user->is_active;
        $this->is_admin = $user->is_admin;

        $this->resetErrorBag();

        $this->editUserModal = true;
    }

    /**
     * Save the form to the edited user. An empty password keeps the current one.
     */
    public function updateUser(): void
    {
        $user = User::query()->findOrFail($this->editUserId);
        abort_if(auth()->user()->cannot('update', $user), 403);

        $this->email = mb_strtolower($this->email);

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($user->id),
            ],
            'is_active' => ['boolean'],
            'is_admin' => ['boolean'],
            'verified' => ['boolean'],
        ];

        if ($this->password !== '') {
            $rules['password'] = ['string', Password::defaults(), 'confirmed'];
        }

        /** @var array{
         *     name: string,
         *     email: string,
         *     password: string,
         *     is_active: bool,
         *     is_admin: bool,
         *     verified: bool,
         * } $validated
         */
        $validated = $this->validate($rules);

        if ($this->password !== '') {
            $validated['password'] = Hash::make($this->password);
        }

        unset($validated['verified']);
        $user->fill($validated);

        if (! $this->verified || $user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        if ($this->verified && is_null($user->email_verified_at)) {
            $user->email_verified_at = now();
        }

        $user->save();

        $this->editUserModal = false;
        $this->success(__('User updated successfully'));
    }

    /**
     * Delete the user confirmed in the modal.
     */
    public function delete(): void
    {
        $user = User::query()->findOrFail($this->deletionId);
        abort_if(auth()->user()->cannot('delete', $user), 403);

        $user->delete();

        $this->closeConfirmDeletionModal();
        $this->warning(__('Deleted user'));
    }

    public function render(): Factory|View
    {
        return view('livewire.pages.user.index')
            ->with('headers', [
                ['key' => 'name', 'label' => __('Name')],
                ['key' => 'email', 'label' => __('Email')],
                ['key' => 'created_at', 'label' => __('Created at'), 'format' => ['date', 'Y-m-d H:i:s']],
                ['key' => 'updated_at', 'label' => __('Updated at'), 'format' => ['date', 'Y-m-d H:i:s']],
                ['key' => 'email_verified_at', 'label' => __('Verified')],
                ['key' => 'is_active', 'label' => __('Status')],
                ['key' => 'is_admin', 'label' => __('Admin')],
            ])
            ->with('users', $this->users())
            ->title(__('Users'));
    }
}
