# Sécurité et données personnelles

## Secrets

- Aucun secret dans le dépôt. Les valeurs réelles vivent uniquement dans le `.env` du serveur (`.env.example` ne contient que des clés vides).
- Le premier compte administrateur est créé depuis `ADMIN_EMAIL` / `ADMIN_PASSWORD`, à retirer du `.env` après la première connexion.
- Les autres comptes reçoivent un lien pour définir leur mot de passe : l'administrateur ne le connaît jamais.

## Comptes et accès

- 17 rôles (cahier des charges), permissions modifiables dans **Administration → Rôles et permissions**, chaque changement est journalisé.
- Double authentification (application TOTP + codes de secours) obligatoire pour la direction, la finance, les responsables et les administrateurs.
- Cloisonnement : un commercial ne voit que ses clients, un technicien que ses interventions, un client que sa propre fiche.
- Un utilisateur ne peut ni modifier ses propres rôles ni se désactiver ; seul un super administrateur attribue ce rôle.
- Les comptes ne sont pas supprimés mais désactivés (traçabilité).
- Mots de passe : 10 caractères minimum avec lettres et chiffres ; en production, refus des mots de passe présents dans des fuites connues.
- Limitation des tentatives : connexion, formulaires, simulateur, liens de devis et API.

## Anti-spam du formulaire de contact

- Trois barrières : champ piège, limite d'envois par adresse IP, puis filtre `App\Services\SpamFilter` (page jamais ouverte, envoi en moins
  de 3 secondes, liens, formules typiques). Aucun captcha ni service externe.
- Un message suspect ne crée ni prospect ni e-mail. Il attend dans **Ventes et clients → Messages suspects**, où l'équipe le supprime
  ou clique sur « Ce n'est pas du spam » pour le remettre dans le circuit normal.
- Les messages suspects de plus de 90 jours sont supprimés à l'arrivée du suivant.

## Données et fichiers

- Pièces jointes des clients sur un disque privé, hors de la racine web, servies après contrôle d'accès ; type vérifié par le contenu,
  PDF contenant du JavaScript refusés, empreinte SHA-256 conservée.
- Images du site converties en WebP, métadonnées (dont position GPS) supprimées.
- Lien de devis : jeton aléatoire de 48 caractères, seul son hachage est stocké ; désactivé dès qu'une nouvelle version est émise.
- Aucune donnée bancaire n'est stockée. Le paiement en ligne (phase ultérieure) passera par un prestataire agréé.
- Journal d'audit non modifiable : connexions, changements de statut, validations, exports, changements de rôles et de paramètres.

## En-têtes et navigateur

- HTTPS forcé en production, cookies de session chiffrés, durée de session 30 minutes.
- En-têtes `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`.
- Mesure d'audience uniquement après consentement ; aucun cookie publicitaire.

## Données personnelles

- Chaque formulaire demande l'accord explicite à la politique de confidentialité ; le consentement marketing est séparé et facultatif.
- Lettre d'information en double confirmation, désinscription en un clic.
- Demandes d'accès, de rectification ou de suppression : à traiter par l'administrateur depuis la fiche client.
