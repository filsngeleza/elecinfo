# Paiements en ligne (M09)

**État : désactivés.** Aucun prestataire n'est souscrit. Le choix d'un agrégateur et tout contrat relèvent de la direction
(cahier des charges M09 : « Le choix est validé par la direction avant tout contrat »).

## Ce qui fonctionne déjà, sans prestataire

- **Lien de paiement** (fiche facture → « Lien de paiement ») : page publique signée et datée (30 jours) avec la facture en PDF,
  le reste à payer et les instructions de virement, de mobile money et d'espèces (Paramètres → Devis → Modalités de règlement).
- **Virements** : saisis comme encaissements puis rapprochés (manuellement, ou automatiquement si la référence cite `FAC-…`).
- **Espèces** : saisie réservée aux rôles qui ont `finance.cash` (responsable financier, comptable), journalisée, avec **reçu PDF**.
- **Taux de rapprochement automatique** : tableau de bord (30 jours) et Rapports financiers.

## Architecture

```
Page de paiement ──► OnlinePaymentService ──► PaymentGateway (un adaptateur par prestataire)
                              │                     ├─ SandboxGateway (simulateur, refusé en production)
                              │                     └─ <futur adaptateur de l'agrégateur retenu>
Notification signée ──► /webhooks/paiements/{prestataire} ──► vérification ──► encaissement M08 + rapprochement
```

- Ajouter un prestataire = une classe qui implémente `App\Payments\PaymentGateway` + une ligne dans `config/payments.php`.
  La facturation (M08) n'est pas modifiée : un paiement réussi devient un encaissement rapproché de sa facture.
- **Carte** : redirection vers la page hébergée du prestataire. Aucune donnée de carte n'est saisie, ne transite ni n'est stockée chez ELECINFO.
- **Notifications** : signature vérifiée par l'adaptateur ; une signature invalide est rejetée (HTTP 401) et journalisée
  (Finance → Notifications de paiement, et journal d'audit).
- **Idempotence** : une même notification, ou une seconde notification pour une transaction déjà réglée, ne crée qu'un seul encaissement.
- **Échecs** : la transaction passe « Échoué » avec le motif ; aucun encaissement n'est créé.
- **Remboursements** (permission `finance.refunds`, responsable financier) : demandés au prestataire ; s'ils sont acceptés,
  un avoir est émis sur la facture et une sortie d'argent est enregistrée ; tout est journalisé.

## Activer un prestataire (quand la direction l'aura choisi)

1. Contrat signé, accès à l'environnement de test de l'agrégateur.
2. Écrire l'adaptateur et ses tests ; **un paiement test réussi par opérateur** (Airtel Money, M-Pesa, Orange Money, Afrimoney) et par carte
   dans l'environnement de test de l'agrégateur.
3. Clés dans les secrets GitHub / `.env` du serveur (jamais dans le dépôt), `PAYMENTS_GATEWAY=<nom>`, `PAYMENTS_ENABLED=true`.
4. Déclarer l'URL de notification chez le prestataire : `https://www.elecinfo.pro/webhooks/paiements/<nom>`.

## Points à vérifier pour choisir un agrégateur

Couverture des quatre opérateurs mobile money en RDC, paiement par carte sur page hébergée, environnement de test,
notifications signées (et méthode de vérification), API de remboursement total et partiel, devises USD et CDF,
frais par transaction, délai de reversement, documents exigés pour l'ouverture du compte marchand.
FlexPay est cité dans le cahier des charges comme exemple ; aucune comparaison n'a encore été faite.

## Développement et tests

`PAYMENTS_ENABLED=true` et `PAYMENTS_GATEWAY=sandbox` en local : la page « hébergée » du simulateur (`/paiement-test/…`)
propose « réussite » ou « échec » et envoie une notification signée comme le ferait un prestataire. Elle renvoie 404 en production.
