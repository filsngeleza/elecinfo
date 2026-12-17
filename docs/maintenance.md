# GMAO (module M11)

Gestion de la maintenance des équipements installés chez les clients d'ELECINFO.

## Registre des équipements

- Chaque équipement est rattaché à **un client et à un de ses sites** (contrôle côté service : un site ou un contrat d'un autre client est refusé).
- Code lisible `EQP-AAAA-NNNN` et **jeton QR aléatoire de 32 caractères** : le QR code ne révèle ni l'identifiant interne ni le client.
- Le QR code mène à `/equipement/{jeton}` : connexion obligatoire et permission `gmao.view`. Chaque scan est journalisé (`equipment.scanned`).
- Étiquettes PDF imprimables depuis la fiche (« Étiquette QR ») ou en lot depuis la liste (« Imprimer les étiquettes QR »).
- Garanties fabricant et ELECINFO, pièces installées, historique des pannes et des interventions sur la fiche.

## Contrats et SLA

- Un contrat de maintenance (`CTR-AAAA-NNNN`) fixe le **délai d'arrivée** (`response_hours`), un délai de remise en service indicatif, la fréquence des visites et la facturation.
- À la création d'une intervention liée à un équipement couvert par un contrat en vigueur, l'échéance SLA = création + délai d'arrivée. Sans contrat, l'échéance reprend le délai cible de la priorité (M04).
- Le passage « En cours » enregistre l'heure d'arrivée. Arrivée après l'échéance : **SLA dépassé** (marqué, journalisé `sla.breached`).
- L'automatisme horaire marque aussi les interventions sans arrivée dont l'échéance est passée, et alerte le responsable technique.

## Maintenance préventive

- Un plan s'applique à un **type d'équipement** : intervalle (jours), délai de prévenance, durée, liste de contrôle.
- Première échéance = installation + intervalle (ou aujourd'hui + prévenance pour un équipement déjà ancien).
- Dans le délai de prévenance, l'automatisme crée l'**ordre de travail** (intervention de type préventif), prévient le client par e-mail et le responsable technique. Un ordre déjà ouvert n'est jamais dupliqué.
- À la résolution, l'échéance suivante = date de réalisation + intervalle.
- Échéance dépassée sans réalisation : alerte « maintenance en retard », une seule fois par échéance.
- Calendrier : Maintenance → Calendrier préventif (filtres client et technicien).

## Pannes et indicateurs

« Signaler une panne » crée un ordre de travail correctif soumis au SLA, enregistre la panne et passe l'équipement « En panne ». La résolution de l'intervention clôt la panne et remet l'équipement en service.

Formules (heures, sur une période [début, fin]) :

| Indicateur | Formule |
|---|---|
| Temps d'observation T | fin − max(début, installation) |
| Indisponibilité D | Σ durée des pannes dans la période (une panne non réparée court jusqu'à la fin) |
| Pannes n | pannes commencées dans la période |
| MTBF | (T − D) / n, non défini si n = 0 |
| MTTR | Σ (remise en service − panne) / nombre de pannes réparées |
| Disponibilité | (T − D) / T × 100 % |
| Respect SLA | interventions sans dépassement / interventions sous SLA |

Exemple vérifié par les tests : 240 h, deux pannes de 10 h et 14 h → MTBF 108 h, MTTR 12 h, disponibilité 90 %.

Rapport client : Maintenance → Disponibilité (export Excel).

## Alertes de garantie

30 jours avant la fin d'une garantie (fabricant ou ELECINFO), le responsable technique est alerté **une seule fois** par garantie.

## Automatisme (hébergement OVH)

Pas de processus permanent : `MaintenanceService::tickIfDue()` tourne au plus une fois par heure, déclenché après une requête du back-office, et la commande `php artisan elecinfo:maintenance` peut être planifiée par le cron OVH. Un e-mail en échec n'interrompt pas l'automatisme (erreur journalisée).

## Droits

| Permission | Rôles |
|---|---|
| `gmao.view` | responsable technique, chef de projet, technicien, agent service client |
| `gmao.manage` | responsable technique, chef de projet |

Signaler une panne demande aussi `tickets.manage`.
