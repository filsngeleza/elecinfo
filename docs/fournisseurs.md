# Fournisseurs et partenaires (module M15)

## Répertoire

- Fiche fournisseur : coordonnées, catégories de produits, devise, conditions de paiement, délai habituel, **contacts** (dont un principal).
- Recherche par nom **ou par catégorie de produits** (ex. « solaire »).
- Onglets : contacts, commandes, évaluations, documents administratifs, contrats.

## Partenaires

- Les partenaires (techniques, commerciaux) restent gérés dans « Site web → Partenaires ».
- Un partenaire n'est jamais affiché sur le site sans **date d'autorisation d'affichage**. La colonne « Affichage public » indique : sans autorisation, autorisé et affiché, autorisé non affiché.
- Chaque création ou changement de l'autorisation, de sa référence ou de la visibilité est **tracé dans le journal d'audit** (`partner.authorization`).

## Contrats

- Contrats fournisseurs et partenaires : début, fin, préavis, délai d'alerte, reconduction tacite, contrat signé rangé dans la GED (catégorie « contrat », accès restreint).
- **Date de décision** = fin − préavis. **Alerte** envoyée une fois, `alert_days` jours avant la date de décision, aux personnes ayant `suppliers.manage`. Un avenant qui change l'échéance relance l'alerte.

## Documents administratifs

- RCCM, Id. Nat., NIF, attestations fiscale et CNSS, assurance, agrément… avec date d'expiration ; fichier rangé dans la GED (catégorie « administratif », accès restreint).
- **Un document expiré est signalé** (badge sur la fiche et dans la liste). Alerte une fois, 30 jours avant l'expiration ou dès qu'il est expiré.

## Historique, délais et évaluations

- **Total acheté par période** : bons de commande émis sur la période (hors brouillons et annulés), convertis en USD au taux figé à l'émission. Page « Achats → Suivi des fournisseurs », export Excel.
- **Livraison à l'heure** = commandes entièrement reçues au plus tard à la date promise / commandes entièrement reçues ayant une date promise. Délai moyen promis (émission → date promise) et réel (émission → réception complète).
- **Évaluation** : qualité, respect des délais, prix, de 1 à 5 ; au plus une évaluation par commande reçue. La **note moyenne** (moyenne des trois critères) est sur la fiche et dans la liste.

## Comparaison des offres

- Consultation `CONS-AAAA-NNNN` pour un besoin, avec au moins deux offres (une par fournisseur) : montant, devise, délai, garantie, validité.
- Le tableau compare **prix (converti en USD au taux du jour), délai et garantie**, avec la note du fournisseur ; les meilleures valeurs sont en vert, une offre expirée est signalée.
- Retenir une offre demande `purchases.manage` ; si ce n'est pas la moins chère, **une justification est obligatoire**. Le choix est tracé (`sourcing.decided`).

## Automatisme

`SupplierService::tickIfDue()` (au plus une fois par heure, déclenché par le back-office) et la commande `php artisan elecinfo:suppliers` (planifiable une fois par jour).
