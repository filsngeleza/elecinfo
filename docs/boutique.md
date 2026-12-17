# Boutique en ligne (M06)

## Parcours client

1. **Catalogue** : `/fr/boutique` (`/en/shop`). Catégories et sous-catégories avec une URL propre par langue (`/fr/boutique/categorie/solaire`), filtres par caractéristique (puissance, tension, capacité, énergie, courant, garantie), recherche tolérante aux fautes (« batrie 200ah » trouve les batteries de 200 Ah), comparaison de 4 produits au plus.
2. **Fiche produit** : galerie, documents (fiche technique, notices), disponibilité (en stock / sur commande / indisponible, calculée à partir du stock disponible des articles reliés au produit), prix promotionnel ou prix négocié, avis publiés.
3. **Panier** : rattaché au compte et conservé 30 jours après la dernière modification. Le panier d'un visiteur rejoint son compte à la connexion. Code de réduction avec message clair (inconnu, pas encore valable, expiré, épuisé, minimum d'achat).
4. **Commande** (compte client vérifié) : livraison (zone, adresse, frais) ou retrait gratuit à l'agence, téléphone de contact, acceptation des CGV.
5. **Facture** émise automatiquement. Paiement en ligne si `PAYMENTS_ENABLED` est activé, sinon mobile money, virement ou espèces enregistrés par la comptabilité. **Pas de paiement à la livraison.**
6. **Facture soldée** → la commande passe « Payée » et le stock est réservé.
7. **Back-office** : En préparation → En cours de livraison (ou Prête au retrait) → Livrée. À la livraison : sortie de stock (motif « vente »), numéros de série, garanties et certificats PDF.

Chaque étape notifie l'acheteur par e-mail. L'espace client montre l'historique, le bon de commande PDF, les certificats de garantie et la demande de retour.

## Règles

| Règle | Où |
|---|---|
| Commande en ligne seulement si le prix est affiché et en USD (sinon « Demander un prix ») | `Product::booted` |
| Prix = le plus bas entre prix catalogue, promotion en cours (dates évaluées à la requête), prix négocié | `ShopPricing` |
| Prix négocié : grille du client, sinon grille de son segment ; prix par produit ou remise générale | `ShopPricing` |
| Produit indisponible (hors stock et réglé « Indisponible ») : non commandable | `ShopService::availability` |
| Code de réduction : dates, plafond, minimum d'achat, nombre d'utilisations (compté à la commande, rendu à l'annulation) | `ShopService`, `ShopOrderService` |
| Compte entreprise (« Commandes validées en interne ») : la commande attend un utilisateur habilité de la même entreprise, autre que l'acheteur | `ShopOrderService::approve` |
| Une commande payée ne s'annule pas : retour et avoir | `ShopOrderService::cancel` |
| Avis : seulement après livraison, un par client et par produit, publié après modération | `ShopOrderService::review`, `moderate` |
| Retour accepté : avoir lié à la facture d'origine, au prix payé (réduction répartie, TVA comprise) et remise en stock | `ShopOrderService::decideReturn` |
| TVA : taux du paramètre `vat_rate` (0 par défaut, à confirmer avec le comptable) | `ShopService::totals` |

## Back-office

- **Catalogue et tarifs** : produits (catégories, commandable en ligne, hors stock, garantie, promotion, caractéristiques filtrables, galerie et documents), catégories de la boutique.
- **Boutique** : commandes, retours, avis clients, codes de réduction, prix négociés, zones de livraison.
- Fiche client : « Commandes boutique validées en interne ». Fiche utilisateur client : « Peut valider les commandes de son entreprise ».

## Droits

| Permission | Rôles |
|---|---|
| `shop.view` | commercial, responsable commercial, gestionnaire de stock, agent service client, responsable financier, comptable |
| `shop.manage` (commandes, retours) | commercial, responsable commercial, gestionnaire de stock, agent service client |
| `shop.pricing` (promotions, codes, grilles, livraison) | responsable commercial |
| `shop.moderate` (avis) | responsable commercial, agent service client, éditeur de contenu |

## Limites connues

- La recherche se fait en PHP sur l'index des produits publiés : adaptée à quelques milliers de produits. Au-delà, passer à un index plein texte MySQL.
- Les frais de livraison sont un forfait par zone ; pas de calcul au poids.
- Les zones de livraison, codes et grilles de prix sont à créer dans le back-office : aucune donnée n'est préremplie.
