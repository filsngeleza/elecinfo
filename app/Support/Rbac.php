<?php

namespace App\Support;

/**
 * Matrice des rôles et permissions (M20). Principe du moindre privilège :
 * chaque rôle ne reçoit que les permissions nécessaires à son métier.
 * Séparation des responsabilités : l'auteur d'un devis soumis à validation ne peut pas le valider lui-même
 * (contrôle dans App\Services\QuoteService, en plus de la permission quotes.approve).
 */
class Rbac
{
    public const ROLES = [
        'super_admin' => 'Super administrateur',
        'directeur_general' => 'Directeur général',
        'administrateur' => 'Administrateur',
        'chef_projet' => 'Chef de projet',
        'responsable_technique' => 'Responsable technique',
        'technicien' => 'Technicien',
        'responsable_commercial' => 'Responsable commercial',
        'commercial' => 'Commercial',
        'responsable_financier' => 'Responsable financier',
        'comptable' => 'Comptable',
        'gestionnaire_stock' => 'Gestionnaire de stock',
        'responsable_rh' => 'Responsable RH',
        'editeur_contenu' => 'Éditeur de contenu',
        'agent_service_client' => 'Agent du service client',
        'fournisseur' => 'Fournisseur',
        'client_particulier' => 'Client particulier',
        'client_entreprise' => 'Client entreprise',
    ];

    /** Rôles qui n'ouvrent pas l'accès au back-office. */
    public const EXTERNAL_ROLES = ['fournisseur', 'client_particulier', 'client_entreprise'];

    public const MFA_ROLES = ['super_admin', 'directeur_general', 'administrateur', 'responsable_technique', 'responsable_commercial', 'responsable_financier', 'comptable', 'responsable_rh'];

    public const PERMISSIONS = [
        'cms.manage' => 'Contenus : créer et modifier',
        'cms.publish' => 'Contenus : publier',
        'testimonials.approve' => 'Témoignages : valider',
        'products.manage' => 'Catalogue produits : gérer',
        'crm.view' => 'CRM : consulter ses dossiers',
        'crm.view_all' => 'CRM : consulter tous les dossiers',
        'crm.manage' => 'CRM : créer et modifier',
        'crm.assign' => 'CRM : affecter les commerciaux',
        'crm.delete' => 'CRM : supprimer',
        'quote_requests.view' => 'Demandes de devis : consulter',
        'quote_requests.manage' => 'Demandes de devis : traiter',
        'quotes.view' => 'Devis : consulter',
        'quotes.manage' => 'Devis : rédiger et envoyer',
        'quotes.approve' => 'Devis : valider',
        'price_items.manage' => 'Grilles de prix : gérer',
        'tickets.view' => 'Interventions : consulter les siennes',
        'tickets.view_all' => 'Interventions : consulter toutes',
        'tickets.manage' => 'Interventions : créer et modifier',
        'tickets.assign' => 'Interventions : affecter les techniciens',
        'tickets.update_status' => 'Interventions : mettre à jour le statut',
        'simulations.view' => 'Simulations solaires : consulter',
        'users.manage' => 'Utilisateurs : gérer',
        'roles.manage' => 'Rôles et permissions : gérer',
        'settings.manage' => 'Paramètres : gérer',
        'audit.view' => 'Journal d\'audit : consulter',
        'newsletter.view' => 'Lettre d\'information : consulter les abonnés',
        'documents.view' => 'Documents : consulter',
        'documents.manage' => 'Documents : déposer, classer et verrouiller',
        'documents.contracts' => 'Documents : accéder aux contrats',
        'documents.admin' => 'Documents : accéder aux documents administratifs',
        'projects.view' => 'Projets : consulter ses projets',
        'projects.view_all' => 'Projets : consulter tous les projets',
        'projects.manage' => 'Projets : créer et planifier',
        'projects.budget' => 'Projets : budget, dépenses et modifications',
        'projects.close' => 'Projets : réceptionner et clôturer',
        'finance.view' => 'Finance : consulter factures, encaissements et dépenses',
        'finance.invoice' => 'Finance : préparer et émettre factures, avoirs et bons de livraison',
        'finance.payments' => 'Finance : enregistrer et rapprocher les encaissements',
        'finance.expenses' => 'Finance : enregistrer les dépenses',
        'finance.reports' => 'Finance : rapports financiers et rentabilité',
        'finance.rates' => 'Finance : taux de change',
        'finance.cash' => 'Finance : saisir un encaissement en espèces',
        'finance.refunds' => 'Finance : rembourser un paiement en ligne',
        'gmao.view' => 'Maintenance : consulter équipements, contrats et indicateurs',
        'gmao.manage' => 'Maintenance : gérer équipements, contrats et plans',
        'stock.view' => 'Stocks et achats : consulter',
        'stock.manage' => 'Stocks : articles, entrées, sorties et transferts',
        'stock.reserve' => 'Stocks : réserver pour un projet ou une intervention',
        'stock.inventory' => 'Stocks : valider les inventaires',
        'purchases.request' => 'Achats : rédiger des demandes d\'achat',
        'purchases.manage' => 'Achats : bons de commande et réceptions',
        'stock.approve' => 'Achats : valider les demandes d\'achat',
        'suppliers.manage' => 'Fournisseurs : gérer',
        'shop.view' => 'Boutique : consulter les commandes',
        'shop.manage' => 'Boutique : traiter les commandes et les retours',
        'shop.pricing' => 'Boutique : promotions, codes de réduction, grilles de prix, livraison',
        'shop.moderate' => 'Boutique : modérer les avis clients',
        'hr.view' => 'RH : consulter les dossiers employés',
        'hr.manage' => 'RH : gérer dossiers, compétences, habilitations, équipes, formations et heures',
        'hr.leave_approve' => 'RH : valider les congés',
        'hr.planning' => 'RH : consulter le planning du personnel',
        'leave.request' => 'Demander ses propres congés',
        'messaging.view' => 'Communication : consulter le journal des messages envoyés',
        'messaging.manage' => 'Communication : modèles SMS et WhatsApp',
        'campaigns.manage' => 'Communication : campagnes e-mail et SMS',
        'bi.view' => 'Pilotage : tableau de bord direction',
        'bi.teams' => 'Pilotage : performance des équipes et des techniciens',
        'stats.view' => 'Statistiques de visite : consulter',
        'health.view' => 'Santé du site : consulter',
    ];

    public static function matrix(): array
    {
        $all = array_keys(self::PERMISSIONS);
        $crmRead = ['crm.view', 'quote_requests.view', 'quotes.view', 'tickets.view', 'tickets.view_all', 'simulations.view'];

        return [
            'super_admin' => $all,
            'directeur_general' => array_values(array_diff($all, ['roles.manage', 'users.manage', 'settings.manage'])),
            'administrateur' => ['messaging.view', 'messaging.manage', 'leave.request', 'users.manage', 'settings.manage', 'audit.view', 'cms.manage', 'cms.publish', 'testimonials.approve', 'products.manage', 'newsletter.view', 'documents.view', 'documents.manage', 'documents.contracts', 'documents.admin', 'stats.view', 'health.view', 'projects.view', 'projects.view_all', 'projects.manage', 'projects.budget', 'projects.close'],
            'chef_projet' => ['bi.view', 'bi.teams', 'leave.request', 'hr.planning', ...$crmRead, 'stock.view', 'stock.reserve', 'purchases.request', 'stock.approve', 'finance.reports', 'gmao.view', 'gmao.manage', 'crm.view_all', 'tickets.manage', 'tickets.assign', 'tickets.update_status', 'quote_requests.manage', 'documents.view', 'documents.manage', 'projects.view', 'projects.view_all', 'projects.manage', 'projects.budget', 'projects.close'],
            'responsable_technique' => ['bi.view', 'bi.teams', 'leave.request', 'hr.planning', ...$crmRead, 'stock.view', 'stock.reserve', 'purchases.request', 'stock.approve', 'gmao.view', 'gmao.manage', 'crm.view_all', 'tickets.manage', 'tickets.assign', 'tickets.update_status', 'quote_requests.manage', 'quotes.manage', 'quotes.approve', 'price_items.manage', 'documents.view', 'documents.manage', 'projects.view', 'projects.view_all', 'projects.manage'],
            'technicien' => ['leave.request', 'stock.view', 'tickets.view', 'tickets.update_status', 'projects.view', 'gmao.view'],
            'responsable_commercial' => ['bi.view', 'messaging.view', 'campaigns.manage', 'leave.request', 'shop.view', 'shop.manage', 'shop.pricing', 'shop.moderate', ...$crmRead, 'finance.view', 'crm.view_all', 'crm.manage', 'crm.assign', 'crm.delete', 'quote_requests.manage', 'quotes.manage', 'quotes.approve', 'price_items.manage', 'testimonials.approve', 'products.manage', 'newsletter.view', 'documents.view', 'documents.manage', 'documents.contracts', 'stats.view', 'projects.view', 'projects.view_all'],
            'commercial' => ['leave.request', 'shop.view', 'shop.manage', 'crm.view', 'crm.manage', 'quote_requests.view', 'quote_requests.manage', 'quotes.view', 'quotes.manage', 'simulations.view', 'documents.view'],
            'responsable_financier' => ['bi.view', 'messaging.view', 'leave.request', 'shop.view', 'stock.view', 'stock.approve', 'stock.inventory', 'finance.view', 'finance.invoice', 'finance.payments', 'finance.expenses', 'finance.reports', 'finance.rates', 'finance.cash', 'finance.refunds', 'crm.view', 'crm.view_all', 'quotes.view', 'quotes.approve', 'price_items.manage', 'audit.view', 'documents.view', 'documents.manage', 'documents.contracts', 'documents.admin', 'projects.view', 'projects.view_all', 'projects.budget'],
            'comptable' => ['leave.request', 'shop.view', 'stock.view', 'finance.view', 'finance.invoice', 'finance.payments', 'finance.expenses', 'finance.reports', 'finance.cash', 'crm.view', 'crm.view_all', 'quotes.view', 'documents.view', 'documents.contracts', 'projects.view', 'projects.view_all'],
            'gestionnaire_stock' => ['leave.request', 'shop.view', 'shop.manage', 'products.manage', 'price_items.manage', 'stock.view', 'stock.manage', 'stock.reserve', 'stock.inventory', 'purchases.request', 'purchases.manage', 'suppliers.manage'],
            'responsable_rh' => ['bi.view', 'bi.teams', 'hr.view', 'hr.manage', 'hr.leave_approve', 'hr.planning', 'leave.request', 'documents.view', 'documents.manage', 'projects.view', 'projects.view_all', 'tickets.view', 'tickets.view_all'],
            'editeur_contenu' => ['campaigns.manage', 'leave.request', 'shop.moderate', 'cms.manage', 'cms.publish', 'products.manage', 'stats.view'],
            'agent_service_client' => ['messaging.view', 'leave.request', 'shop.view', 'shop.manage', 'shop.moderate', 'gmao.view', 'crm.view', 'crm.view_all', 'crm.manage', 'quote_requests.view', 'quote_requests.manage', 'tickets.view', 'tickets.view_all', 'tickets.manage', 'simulations.view', 'documents.view'],
            'fournisseur' => [],
            'client_particulier' => [],
            'client_entreprise' => [],
        ];
    }
}
