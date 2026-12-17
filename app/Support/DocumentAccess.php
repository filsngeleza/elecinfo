<?php

namespace App\Support;

use App\Models\ClientSite;
use App\Models\Document;
use App\Models\Project;
use App\Models\Ticket;
use App\Models\User;

/**
 * Droits d'accès aux documents (M16) :
 * - personnel : permission documents.view, rôle autorisé par le dossier (et ses parents),
 *   permission supplémentaire pour les contrats (documents.contracts) et les documents administratifs (documents.admin) ;
 * - technicien sans documents.view : documents techniques des interventions, sites et projets auxquels il est affecté ;
 * - membre d'un projet : documents du projet (hors contrats et administratif) ;
 * - client : documents partagés de sa propre fiche client uniquement.
 */
class DocumentAccess
{
    public static function canView(?User $user, Document $doc): bool
    {
        if (! $user || $user->is_active === false) {
            return false;
        }
        if (! $user->is_staff) {
            return $doc->visible_to_client && $user->client_id && $user->client_id === $doc->client_id;
        }
        if ($user->hasRole('super_admin')) {
            return true;
        }
        if ($user->can('documents.view') && self::passesFolderAndCategory($user, $doc)) {
            return true;
        }

        return self::projectMember($user, $doc) || self::technicianAssigned($user, $doc);
    }

    /** Les documents d'un projet héritent des droits du projet : ses membres les consultent (hors contrats et administratif). */
    private static function projectMember(User $user, Document $doc): bool
    {
        return $doc->documentable_type === (new Project)->getMorphClass()
            && ! isset(Document::RESTRICTED[$doc->category])
            && $doc->documentable?->hasMember($user);
    }

    public static function canManage(?User $user, Document $doc): bool
    {
        return $user && $user->is_staff && $user->can('documents.manage') && self::passesFolderAndCategory($user, $doc);
    }

    private static function passesFolderAndCategory(User $user, Document $doc): bool
    {
        $perm = Document::RESTRICTED[$doc->category] ?? null;
        if ($perm && ! $user->can($perm)) {
            return false;
        }
        $roles = $doc->folder?->effectiveRoles();

        return $roles === null || $user->hasAnyRole($roles) || $user->hasRole('super_admin');
    }

    /** Technicien affecté à l'intervention, au site ou au projet auquel le document est rattaché. */
    private static function technicianAssigned(User $user, Document $doc): bool
    {
        if (! in_array($doc->category, Document::TECHNICAL, true) || ! $doc->documentable_type) {
            return false;
        }
        $target = $doc->documentable;

        return match (true) {
            $target instanceof Ticket => $target->technicians()->whereKey($user->id)->exists(),
            $target instanceof ClientSite => Ticket::query()->where('client_site_id', $target->id)
                ->whereNotIn('status', ['closed', 'cancelled'])
                ->whereHas('technicians', fn ($t) => $t->whereKey($user->id))->exists(),
            method_exists($target ?? new \stdClass, 'hasMember') => $target->hasMember($user),
            default => false,
        };
    }
}
