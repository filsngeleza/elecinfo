# Stocks et approvisionnements (module M07)

## Articles et emplacements

- Article : référence interne unique, catégorie, unité, seuil d'alerte, quantité de réapprovisionnement, coût moyen pondéré (USD), lien éventuel vers une ligne du bordereau de prix et vers la fiche du catalogue.
- Entrepôts et emplacements (rayon, étagère, véhicule). Un emplacement « par défaut » sert aux sorties automatiques.
- **Disponible = stock physique − réservations actives.**
- Un article ne se supprime pas (il se désactive) : son historique est conservé.

## Mouvements

- Chaque mouvement est **immuable** et porte : sens, quantité, emplacement, motif, document lié (projet, intervention, bon de commande, inventaire), auteur, date, numéros de série, stock total et coût moyen après le mouvement.
- **Aucune sortie sans motif** : projet ou intervention (dossier obligatoire), vente, perte ou retour (précision obligatoire).
- Un **transfert** crée une sortie et une entrée liées (même identifiant de transfert).
- Le matériel déclaré par un technicien et **validé par un responsable** (portail technicien) sort automatiquement du stock, depuis l'article relié à la ligne du bordereau. Si le stock est insuffisant, la validation n'est pas bloquée (le matériel a été utilisé) et le gestionnaire est alerté pour régulariser.

## Numéros de série

- Pour les articles « suivis par numéro de série », chaque entrée et chaque sortie exige exactement un numéro par unité.
- **Un numéro de série n'existe qu'une fois** ; une sortie n'accepte qu'un numéro en stock à cet emplacement.

## QR codes

- Chaque article a un jeton QR aléatoire. Étiquettes PDF (unité ou lot).
- Scanné avec l'appareil photo du téléphone, le QR ouvre `/stock/{jeton}` puis la fiche de l'article (connexion et permission `stock.view` requises, scan journalisé).

## Réservations

- Réservation pour un projet ou une intervention, dans la limite du disponible. Le matériel réservé n'est plus disponible à la vente ni pour d'autres dossiers.
- Une sortie pour le même dossier consomme d'abord sa réservation. Une réservation peut être libérée.

## Alertes et réapprovisionnement

- Quand le disponible passe au seuil ou en dessous, le gestionnaire de stock est **notifié le jour même** (une fois par jour au plus).
- Suggestions : articles dont le disponible + les quantités déjà commandées est au seuil ou en dessous. Quantité suggérée = max(quantité de réapprovisionnement, manque jusqu'au seuil). Bouton « Créer la demande d'achat ».

## Achats

1. **Demande d'achat** (`DA-AAAA-NNNN`) : rédigée, soumise, puis validée ou refusée (motif obligatoire) par une personne ayant `stock.approve`, **autre que le demandeur**.
2. Une demande validée devient un **bon de commande** brouillon chez le fournisseur choisi, aux prix d'achat connus.
3. **Émission** : numéro `BC-AAAA-NNNN`, taux de change figé (obligatoire pour une commande en CDF), PDF au gabarit ELECINFO. *Le gabarit est à faire valider par ELECINFO.*
4. **Réception** (`REC-AAAA-NNNN`) totale ou partielle, avec contrôle : quantité acceptée (entre en stock), quantité refusée avec motif. **Une réception partielle laisse le reliquat ouvert.**

## Inventaires physiques

- Ouverture par emplacement (`INV-AAAA-NNNN`) : le stock attendu est figé.
- Saisie des quantités comptées, avec explication des écarts.
- Validation par une personne ayant `stock.inventory`, **autre que le compteur** : chaque écart devient un mouvement d'ajustement tracé.

## Valorisation

- **Coût moyen pondéré** : à chaque entrée achetée, CMP = (Q × CMP + q × coût) / (Q + q). Sorties, transferts et ajustements se font au CMP sans le modifier. Un achat en CDF est converti au taux figé du bon de commande. *Méthode à faire valider par le comptable.*
- Valeur à une date = Σ (stock après le dernier mouvement de la date × CMP après ce mouvement), en USD et en CDF au taux de change du jour (ou du dernier taux connu). Export Excel.

## Droits

| Permission | Rôles |
|---|---|
| `stock.view` | gestionnaire de stock, responsable technique, chef de projet, technicien, responsable financier, comptable |
| `stock.manage` | gestionnaire de stock |
| `stock.reserve` | gestionnaire de stock, responsable technique, chef de projet |
| `stock.inventory` | gestionnaire de stock, responsable financier |
| `purchases.request` | gestionnaire de stock, responsable technique, chef de projet |
| `purchases.manage` | gestionnaire de stock |
| `stock.approve` | responsable technique, chef de projet, responsable financier |
| `suppliers.manage` | gestionnaire de stock |

Le directeur général et le super administrateur ont toutes ces permissions.
