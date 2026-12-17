# Ressources humaines (M14)

## Principes

- **Données strictement nécessaires** : identité, poste, service, contrat, dates d'entrée et de sortie, contact professionnel et contact d'urgence. Aucun salaire, numéro de pièce d'identité ni donnée de santé (le motif d'un arrêt maladie n'est pas demandé).
- **Accès** : les dossiers (`hr.view`) sont réservés au responsable RH et à la direction. Le planning (`hr.planning`) est ouvert aux responsables techniques et chefs de projet. Chaque membre du personnel demande ses propres congés (`leave.request`).
- Un départ se renseigne par la date de sortie et « Actif » décoché : le dossier n'est pas supprimé.

## Écrans (groupe « Ressources humaines »)

| Écran | Contenu |
|---|---|
| Employés | Dossier, spécialités (domaines ELECINFO), compte d'accès relié ; onglets habilitations et certifications, compétences, formations, congés, heures déclarées |
| Congés et absences | Demandes, validation ou refus motivé, annulation |
| Équipes | Chef d'équipe et membres ; affectables à une intervention ou à un projet |
| Planning du personnel | Deux semaines : congés validés, interventions affectées, formations, projets (allocation) ; filtre par équipe |
| Compétences | Référentiel ; niveau 1 à 4 par employé |
| Relevé des heures | Par période : heures pointées en intervention et heures déclarées par activité ; export Excel |

## Règles

| Règle | Où |
|---|---|
| Un congé validé bloque l'affectation d'une intervention prévue sur sa période (affectation et passage à « Planifié ») | `HrService::assertAssignable`, `TicketService` |
| Une intervention qui exige une habilitation n'est confiée qu'à une personne dont l'habilitation, ou un niveau supérieur, est valide à la date prévue (B2V couvre B2, B1V, B1, B0 ; H2V couvre H2, H1V, H1, H0…) | `HrService::COVERS` |
| Les spécialistes du domaine de l'intervention sont proposés en premier ; les personnes en congé ou sans habilitation sont signalées | `HrService::technicianOptions` |
| Alerte 60 jours avant l'expiration d'une certification ou d'une habilitation, aux RH et à la personne ; une nouvelle date relance l'alerte | `HrService::alertExpiring` |
| Une demande ne chevauche pas une autre demande en cours ou validée | `HrService::requestLeave` |
| Validation par un valideur habilité (`hr.leave_approve`), jamais sur sa propre demande ; refus motivé | `HrService::decideLeave` |
| À la validation, les interventions déjà planifiées sur la période sont listées et signalées aux planificateurs pour réaffectation | `HrService::conflictingTickets` |
| Équipe sur un projet : chaque membre ayant un compte rejoint le projet sur la période choisie | `HrService::assignTeamToProject` |

Les alertes partent au plus une fois par heure lors d'une visite du back-office, et chaque jour par `php artisan elecinfo:hr` (cron quotidien OVH).

## Limites connues

- Le contrôle des congés s'applique aux interventions datées. Pour les projets, le planning montre les absences mais l'ajout d'une équipe n'est pas bloqué par un congé ponctuel sur une longue période.
- Pas de calcul de solde de congés : les règles (jours acquis, report) sont à préciser par ELECINFO.
- Pas de paie : le relevé d'heures s'exporte pour le traitement externe.
