# E-mails à la charte ELECINFO

Tous les e-mails envoyés par la plateforme (devis, interventions, commandes, rappels de paiement, maintenance,
lettre d'information, campagnes, alertes internes, réinitialisation de mot de passe, vérification d'adresse)
passent par le même gabarit :

- bandeau avec le logo ELECINFO (`public/brand/elecinfo_logo-email.png`, PNG car les messageries n'affichent pas le SVG) ;
- carte blanche avec un filet vert énergie, titres bleu nuit, boutons vert profond, encadrés lime sur fond gris brume ;
- pied de page avec la signature « L'énergie qui fonctionne », l'adresse, les téléphones, l'e-mail, le site, le RCCM et l'Id. nat.
  Ces coordonnées viennent de **Paramètres** du back-office : les modifier là met à jour tous les e-mails.

Le gabarit entier (formules de politesse, pied de page, lien de secours sous le bouton) est rendu dans la langue
du destinataire (français ou anglais).

Fichiers : `resources/views/vendor/mail` (gabarit et feuille de style `html/themes/elecinfo.css`),
`resources/views/vendor/notifications/email.blade.php`, réglage `mail.markdown.theme` dans `config/mail.php`.
L'alerte d'erreur technique repasse en texte brut si le gabarit ne peut pas être rendu (base de données en panne).
Test : `tests/Feature/BrandedEmailsTest.php`.
