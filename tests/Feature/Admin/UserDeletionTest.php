<?php

namespace Tests\Feature\Admin;

use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\Ticket;
use App\Models\User;
use App\Services\UserAccounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

/** Suppression d'un compte depuis « Utilisateurs » : possible, tracée, mais jamais au prix de l'historique de travail. */
class UserDeletionTest extends TestCase
{
    use CreatesStaff, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->admin = $this->staff('administrateur');
        $this->admin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
        $this->actingAs($this->admin);
    }

    public function test_admin_deletes_an_account_from_the_list_and_it_is_audited(): void
    {
        $user = $this->staff('commercial', ['name' => 'Compte à supprimer']);

        Livewire::test(ListUsers::class)->callTableAction('deleteAccount', $user)->assertNotified('Compte supprimé.');

        $this->assertModelMissing($user);
        $this->assertDatabaseHas('audit_logs', ['event' => 'user.deleted', 'user_id' => $this->admin->id, 'subject_id' => $user->id]);
    }

    public function test_admin_deletes_from_the_edit_page_and_is_redirected(): void
    {
        $user = $this->staff('commercial');

        Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])->callAction('deleteAccount')->assertRedirect('/admin/users');
        $this->assertModelMissing($user);
    }

    public function test_cannot_delete_own_account(): void
    {
        $this->assertNotEmpty(app(UserAccounts::class)->blockers($this->admin, $this->admin));
        Livewire::test(ListUsers::class)->assertTableActionHidden('deleteAccount', $this->admin);
    }

    public function test_only_a_super_admin_deletes_a_super_admin_and_never_the_last_one(): void
    {
        $super = $this->staff('super_admin');
        $accounts = app(UserAccounts::class);
        $this->assertStringContainsString('Seul un super administrateur', $accounts->blockers($super, $this->admin)[0]);

        $other = $this->staff('super_admin');
        $this->assertSame([], $accounts->blockers($super, $other));
        $accounts->delete($super, $other);
        $this->assertStringContainsString('dernier super administrateur', $accounts->blockers($other, $this->staff('super_admin', ['is_active' => false]))[0]);
    }

    public function test_account_with_intervention_history_is_kept_and_must_be_deactivated(): void
    {
        $tech = $this->staff('technicien');
        $ticket = Ticket::query()->create(['reference' => 'INT-'.Str::random(6), 'client_id' => $this->client()->id, 'domain' => 'electricite', 'title' => 'Panne', 'description' => 'x']);
        $ticket->technicians()->attach($tech->id);

        Livewire::test(ListUsers::class)->callTableAction('deleteAccount', $tech)->assertNotified('Suppression impossible');
        $this->assertModelExists($tech);
        $this->assertDatabaseHas('ticket_user', ['user_id' => $tech->id]);
    }

    public function test_user_without_users_manage_cannot_delete(): void
    {
        $this->actingAs($this->staff('commercial'));
        $this->assertFalse(\App\Filament\Resources\UserResource::canDelete($this->staff('commercial')));
    }
}
