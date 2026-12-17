# Facturation et gestion financière (M08)

Menu **Finance** du back-office. Les règles sont dans `App\Services\InvoiceService`, `PaymentService`,
`ExpenseService`, `DeliveryNoteService` et `FinanceReports`, couvertes par `tests/Feature/Business/InvoicingTest.php`.

## Documents et numérotation

| Document | Numéro | Compte dans le CA | Porte une créance |
|---|---|---|---|
| Pro forma | `PRO-AAAA-NNNN` | non | non |
| Facture d'acompte | `FAC-AAAA-NNNN` | oui | oui |
| Facture définitive | `FAC-AAAA-NNNN` | oui (net des acomptes) | oui |
| Avoir | `AV-AAAA-NNNN` | en déduction | réduit la créance |
| Bon de livraison | `BL-AAAA-NNNN` | — | — |
| Encaissement | `ENC-AAAA-NNNN` | — | — |

- Un devis accepté se facture sans ressaisie (bouton **Facturer** sur le devis) ; un devis validé peut donner une pro forma.
- Le numéro est attribué à l'**émission**. Ensuite le document n'est plus modifiable ni supprimable : une erreur se corrige par un avoir.
- La facture définitive déduit automatiquement les acomptes **encaissés** sur le même devis ou projet (même client, même devise).

## Encaissements et rapprochement

- Un encaissement est saisi tel qu'il est reçu (espèces, virement, mobile money…), puis rapproché d'une ou plusieurs factures.
- Si sa référence ou sa note cite un numéro `FAC-…` en attente de paiement, il est rapproché automatiquement.
- Tant qu'il n'est pas entièrement rapproché, il reste dans la file (pastille rouge du menu **Encaissements**, filtre « À rapprocher »).
- Le reste à payer et les échéances sont recalculés à chaque rapprochement ou avoir.

## Devises et taux de change

- Documents en USD ou CDF. Le taux USD/CDF se saisit dans **Taux de change** (permission `finance.rates`).
- Chaque document garde le taux en vigueur à sa date d'émission ; un encaissement garde le taux de son jour.
- Une facture en CDF ne peut pas être émise sans taux connu à sa date.
- Les rapports ne convertissent jamais : chaque devise a ses propres totaux.

## TVA

Le taux par défaut est réglé dans **Paramètres → Devis** (0 % aujourd'hui, ELECINFO ne facturant pas de TVA).
**Le taux et les règles de TVA doivent être validés par un expert-comptable en RDC avant la mise en production.**
Tant que le champ « TVA validée par » (Paramètres → Finance) est vide, la liste des factures l'affiche.

## Dépenses

Le justificatif (PDF ou photo) est classé dans la GED, catégorie « Justificatif de dépense », visible des seuls profils finance.
Une dépense sans justificatif est signalée (pastille du menu, filtre, rapport). Rattachée à un projet, elle s'ajoute à ses coûts réels.

## Rapports et exports

**Finance → Rapports financiers** : chiffre d'affaires, encaissements par mode, balance âgée (0-30, 31-60, 61-90, plus de 90 jours
depuis la date de facture), dépenses, rentabilité des projets (recettes HT moins coûts réels du projet). Filtres : période, domaine, devise.
Chaque tableau s'exporte en Excel. Toutes les listes du back-office ont aussi un bouton **Exporter (Excel)** ; chaque export est journalisé.

## Droits

| Permission | Responsable financier | Comptable | Resp. commercial | Chef de projet |
|---|---|---|---|---|
| `finance.view` | oui | oui | oui | — |
| `finance.invoice` | oui | oui | — | — |
| `finance.payments` | oui | oui | — | — |
| `finance.expenses` | oui | oui | — | — |
| `finance.reports` | oui | oui | — | oui |
| `finance.rates` | oui | — | — | — |

Les permissions sont ajoutées aux rôles au déploiement (`elecinfo:permissions`), sans retirer les ajustements faits dans l'administration.
