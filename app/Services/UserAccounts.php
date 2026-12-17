<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Suppression des comptes utilisateurs du back-office.
 * Un compte n'est supprimé que s'il n'a pas d'historique de travail que la suppression effacerait
 * (temps passés et affectations d'interventions, participation aux projets) : sinon on le désactive.
 * Les documents, devis, factures, etc. qu'il a créés sont conservés (leur auteur devient vide).
 */
class UserAccounts
{
    /** Historique qui serait supprimé en cascade avec le compte : table => libellé. */
    public const HISTORY = [
        'ticket_time_entries' => 'des temps passés sur des interventions',
        'ticket_user' => 'des affectations à des interventions',
        'project_members' => 'une participation à des projets',
    ];

    /**
     * Raisons qui empêchent la suppression par $by (liste vide : suppression possible).
     *
     * @return list<string>
     */
    public function blockers(User $user, User $by): array
    {
        if ($user->is($by)) {
            return ['Vous ne pouvez pas supprimer votre propre compte.'];
        }
        if ($user->hasRole('super_admin')) {
            if (! $by->hasRole('super_admin')) {
                return ['Seul un super administrateur peut supprimer un compte super administrateur.'];
            }
            if (User::role('super_admin')->where('is_active', true)->whereKeyNot($user->getKey())->doesntExist()) {
                return ['C\'est le dernier super administrateur actif : le compte ne peut pas être supprimé.'];
            }
        }

        $out = [];
        foreach (self::HISTORY as $table => $label) {
            if (DB::getSchemaBuilder()->hasTable($table) && DB::table($table)->where('user_id', $user->getKey())->exists()) {
                $out[] = 'Le compte a '.$label.'. Désactivez-le plutôt pour garder cet historique.';
            }
        }

        return $out;
    }

    /** Supprime le compte et trace l'opération. Lève une exception si une règle l'interdit. */
    public function delete(User $user, User $by): void
    {
        if ($reasons = $this->blockers($user, $by)) {
            throw new \DomainException(implode(' ', $reasons));
        }

        DB::transaction(function () use ($user) {
            Audit::log('user.deleted', $user, [
                'name' => $user->name,
                'email' => $user->email,
                'roles' => $user->roles->pluck('name')->all(),
                'is_staff' => (bool) $user->is_staff,
            ]);
            $user->tokens()->delete();
            $user->notifications()->delete();
            DB::table('sessions')->where('user_id', $user->getKey())->delete();
            $user->delete();
        });
    }
}
