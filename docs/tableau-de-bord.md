# Tableau de bord direction (M18)

Écran : **Pilotage → Tableau de bord direction** (`/admin/pilotage/tableau-de-bord`).
Calculs : `App\Services\BiReports`, qui réutilise les services des modules sources pour que les chiffres soient identiques.

## Filtres et comparaisons

- Période (dates locales Kinshasa), raccourcis : ce mois, mois dernier, cette année, 12 derniers mois, année dernière.
- Domaine (domaines ELECINFO ; pour les projets, seuls les domaines qui sont aussi des types de projet filtrent).
- Devise (USD, CDF). **Aucune conversion** : chaque devise a ses propres totaux.
- Comparaisons : période précédente de même durée, et même période de l'année précédente.
- Graphiques mensuels : au plus 24 mois (les plus récents de la période).

## Méthodes de calcul

| Indicateur | Calcul | Source |
|---|---|---|
| Chiffre d'affaires | HT des factures d'acompte et définitives émises (ni brouillon ni annulée), datées dans la période, moins les avoirs. Égal au rapport financier M08. | `FinanceReports::revenue` |
| Clients et prospects | Fiches clients par statut créées avant la fin de la période ; nouveaux comptes = fiches créées pendant la période. | CRM M02 |
| Taux de conversion | Cohorte des demandes de devis reçues sur la période (hors annulées) : part ayant reçu au moins un devis envoyé, puis part dont un devis a été accepté ou converti (commande). Une demande avec plusieurs versions de devis compte une fois. | M02 / M03 |
| Projets | Nombre par statut ; pour les projets en cours, avancement physique (tâches pondérées par la charge) et financier (dépenses / budget). En retard = date de fin passée et avancement < 100 %. | `ProjectService::progress` (M05) |
| Rentabilité | Recettes HT facturées sur le projet (converties dans la devise du projet au taux de chaque facture) moins coûts réels du projet ; cumul par type de projet et devise. | `FinanceReports::projectMargin` (M08) |
| Créances | Balance âgée à la date de fin de période. | `FinanceReports::aging` (M08) |
| Stock | Valorisation au CMP à la date de fin ; articles actifs dont le disponible est au niveau du seuil ou en dessous (situation du jour). | `StockService::valuation` (M07) |
| Interventions | Ouvertes = créées dans la période ; résolues = `resolved_at` dans la période ; délai moyen = `resolved_at − created_at` en heures ; délai cible respecté = résolue avant `due_at`. Les interventions annulées sont exclues. | Horodatages M04 |
| Performance des équipes | Par technicien affecté : interventions résolues, délai moyen, respect du délai cible, note moyenne. Une intervention à plusieurs techniciens compte pour chacun. | M04, M14 |
| Satisfaction | Moyenne des notes (1 à 5) données par les clients dans leur espace, après une intervention résolue ou clôturée ; une seule évaluation par intervention. Les avis boutique publiés sont affichés à part. | `tickets.satisfaction_rating` |

## Droits

- `bi.view` : accès au tableau (direction, responsables commercial, financier, technique, RH, chefs de projet).
- Sections financières (CA, rentabilité, créances) : `finance.reports` en plus.
- Stock : `stock.view`. Performance des équipes : `bi.teams` (direction, responsable technique, chefs de projet, RH).

## Exports

Chaque section s'exporte en Excel (.xlsx) et en PDF ; « Tout en PDF » regroupe les sections visibles.
Les PDF reprennent les données des graphiques sous forme de tableaux. Chaque export est tracé dans le journal d'audit.
