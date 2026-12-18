<?php

declare(strict_types=1);

use App\Livewire\Pages\User\IndexUsers;
use App\Models\User;
use Livewire\Livewire;

use function Pest\Laravel\get;

it('is only accessible to admins', function (): void {
    get(route('users.index'))->assertRedirect(route('login'));

    asUser();
    get(route('users.index'))->assertForbidden();
    Livewire::test(IndexUsers::class)->assertForbidden();

    asAdmin();
    get(route('users.index'))->assertOk();
});

it('creates a user', function (): void {
    asAdmin();

    Livewire::test(IndexUsers::class)
        ->call('openCreateUserModal')
        ->set('name', 'Jane Doe')
        ->set('email', 'Jane@example.com')
        ->set('password', 'newpassword123')
        ->set('password_confirmation', 'newpassword123')
        ->call('createUser')
        ->assertHasNoErrors()
        ->assertSet('createUserModal', false);

    $this->assertDatabaseHas('sys_users', [
        'name' => 'Jane Doe',
        'email' => 'jane@example.com',
        'is_admin' => false,
    ]);
});

it('updates another user', function (): void {
    $user = User::factory()->create();
    asAdmin();

    Livewire::test(IndexUsers::class)
        ->call('openEditUserModal', $user->id)
        ->assertSet('email', $user->email)
        ->set('name', 'Jane Doe')
        ->call('updateUser')
        ->assertHasNoErrors()
        ->assertSet('editUserModal', false);

    expect($user->refresh()->name)->toBe('Jane Doe');
});

it('deletes another user', function (): void {
    $user = User::factory()->create();
    asAdmin();

    Livewire::test(IndexUsers::class)
        ->call('confirmDeletion', $user->id)
        ->call('delete')
        ->assertSet('confirmDeletionModal', false);

    $this->assertModelMissing($user);
});

it('forbids admins to change their own account', function (): void {
    asAdmin();
    /** @var User $admin */
    $admin = auth()->user();

    Livewire::test(IndexUsers::class)->call('openEditUserModal', $admin->id)->assertForbidden();
    Livewire::test(IndexUsers::class)->set('editUserId', $admin->id)->call('updateUser')->assertForbidden();
    Livewire::test(IndexUsers::class)->call('confirmDeletion', $admin->id)->call('delete')->assertForbidden();

    $this->assertModelExists($admin);
});

it('forbids former admins to create users', function (): void {
    asAdmin();
    $page = Livewire::test(IndexUsers::class);
    auth()->user()->update(['is_admin' => false]);

    $page->call('createUser')->assertForbidden();

    $this->assertDatabaseCount('sys_users', 1);
});
