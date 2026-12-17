# Communication et notifications (M17)

## Ce qui part automatiquement

| Événement | E-mail | SMS / WhatsApp | Quand |
|---|---|---|---|
| Demande d'intervention reçue | oui (accusé de réception) | oui si le canal est actif | à l'envoi du formulaire |
| Confirmation de commande boutique | oui, avec la facture | oui si le canal est actif | à la commande (synchrone) |
| Rappel de rendez-vous | oui | oui si le canal est actif | 24 h avant une intervention planifiée ; nouveau rappel si l'heure change |
| Maintenance préventive à venir | oui | oui si le canal est actif | 7 jours avant (délai réglable par plan, M11) |
| Relance de facture échue | oui, avec le lien de la facture | si activé dans le modèle | paliers J+1, J+15, J+30 (Paramètres > Finance) ; un seul message par passage |
| Jalon de projet atteint | oui | si activé dans le modèle | quand un jalon coché « Visible du client » est atteint |

Les rappels, relances et lots de campagne sont évalués au plus une fois par heure lors d'une visite du back-office, et par `php artisan elecinfo:communication` (cron horaire OVH).

Chaque tentative est enregistrée dans **Communication > Messages envoyés** : canal, destinataire, contenu, statut (envoyé, échec, non envoyé) et motif.

## SMS : désactivé, aucun abonnement

- `SMS_ENABLED=false` par défaut. Les SMS prévus sont journalisés « non envoyés (Canal SMS désactivé) » : rien ne part.
- Aucun fournisseur n'est branché. Quand ELECINFO aura choisi un fournisseur local (et accepté son tarif), il faudra ajouter son pilote (`App\Messaging\SmsGateway`) puis renseigner `SMS_DRIVER` et les identifiants dans le `.env` du serveur.
- Les textes se modifient dans **Communication > Modèles SMS et WhatsApp** (FR et EN, 160 caractères = 1 SMS).

## WhatsApp Business : désactivé

- Envoi par l'API Cloud officielle de Meta (`WHATSAPP_ENABLED`, `WHATSAPP_TOKEN`, `WHATSAPP_PHONE_NUMBER_ID` dans le `.env`, jamais dans le dépôt). Meta facture les conversations : activation seulement avec l'accord d'ELECINFO.
- Un message ne part que si : le modèle est **approuvé par Meta** (nom et variables saisis dans le modèle), le canal est actif, et le client a donné son **accord (opt-in)**.
- L'accord est enregistré avec sa date et son origine : par le client dans son espace (Mon profil > Communications) ou par l'équipe sur la fiche client.

## Campagnes avec consentement

- **Communication > Campagnes** (responsable commercial, éditeur de contenu).
- Destinataires : abonnés confirmés à la lettre d'information et / ou clients ayant accepté les informations commerciales. Les autres sont exclus automatiquement.
- Le consentement est revérifié à chaque envoi ; envoi par lots de 100 à chaque passage horaire.
- Chaque e-mail contient un lien de désinscription signé (et l'en-tête `List-Unsubscribe`) : un clic retire immédiatement l'adresse de la lettre et des informations commerciales.
- Une campagne SMS ne peut pas être lancée tant que le canal SMS est désactivé.

## Notifications internes

Le centre de notifications du back-office (cloche) montre à chaque utilisateur ses alertes non lues : demandes, échéances, congés, stock, etc.

## Délivrabilité des e-mails (à faire dans la zone DNS OVH)

Ces réglages ne se font pas dans le code. À vérifier dans l'espace client OVH > Domaines > elecinfo.pro > Zone DNS :

1. **SPF** : un enregistrement TXT sur `elecinfo.pro` qui autorise les serveurs d'envoi d'OVH, par exemple `v=spf1 include:mx.ovh.com ~all` (une seule ligne SPF par domaine).
2. **DKIM** : à activer dans OVH (E-mails > DKIM) pour le domaine, puis attendre la propagation.
3. **DMARC** : un TXT sur `_dmarc.elecinfo.pro`, en commençant en observation : `v=DMARC1; p=none; rua=mailto:contact@elecinfo.pro`, puis `p=quarantine` après quelques semaines sans anomalie.

Suivi des rebonds : l'envoi passe par le SMTP d'OVH, qui ne transmet pas les rebonds à l'application. Les retours « adresse inconnue » arrivent dans la boîte `contact@elecinfo.pro`. Un suivi automatique du taux de rebond demanderait un service d'envoi avec webhooks (payant) : à décider par ELECINFO.
