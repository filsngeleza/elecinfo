@php
    $map = [
        'new' => ['badge-info', __('Nouvelle')], 'qualified' => ['badge-info', __('En étude')], 'visit_scheduled' => ['badge-pending', __('Visite planifiée')], 'quoted' => ['badge-success', __('Devis émis')], 'won' => ['badge-success', __('Acceptée')], 'lost' => ['badge-info', __('Clôturée')], 'cancelled' => ['badge-info', __('Annulée')],
        'sent' => ['badge-pending', __('En attente de votre réponse')], 'accepted' => ['badge-success', __('Accepté')], 'refused' => ['badge-danger', __('Refusé')], 'expired' => ['badge-info', __('Expiré')], 'converted' => ['badge-success', __('En cours de réalisation')],
        'planned' => ['badge-pending', __('Planifiée')], 'en_route' => ['badge-pending', __('Technicien en route')], 'in_progress' => ['badge-pending', __('En cours')], 'on_hold' => ['badge-info', __('En attente')], 'resolved' => ['badge-success', __('Résolue')], 'closed' => ['badge-success', __('Clôturée')],
    ];
    $tnew = ['new' => ['badge-info', __('Reçue')]];
    [$cls, $label] = ($ticket ?? false) && $s === 'new' ? $tnew['new'] : ($map[$s] ?? ['badge-info', $s]);
@endphp
<span class="{{ $cls }}">{{ $label }}</span>
