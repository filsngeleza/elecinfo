# Administration générale (M20)

| Exigence | Mise en œuvre | Test |
|---|---|---|
| Back-office centralisé | Panneau Filament `/admin` ; chaque ressource et page déclare sa permission et n'apparaît dans le menu que si l'utilisateur l'a. | `AdministrationTest::test_every_role_sees_only_the_menus_its_permissions_allow` |
| 17 rôles | `App\Support\Rbac::matrix()`, créés par `RolesAndPermissionsSeeder` à l'installation. | idem |
| Moindre privilège | Pour **chaque rôle**, le test compare le menu affiché aux permissions ; un rôle sans permission ne voit aucun menu ; l'accès direct par l'adresse est refusé (403). | idem |
| Séparation des tâches | Une facture, un acompte ou un avoir préparé à la main ne peut pas être émis par son auteur (sauf super administrateur). Les émissions automatiques (commande en ligne, avoir d'un retour accepté) n'ont pas d'auteur humain à séparer. | `test_the_author_of_an_invoice_cannot_issue_it_alone` |
| Désactivation | Désactiver un compte supprime ses sessions, ses jetons d'API et son « se souvenir de moi » ; à la requête suivante, le back-office répond 403 et le site le déconnecte. | `test_a_deactivated_user_loses_access_immediately` |
| Paramètres journalisés | Chaque enregistrement des paramètres crée une entrée `settings.updated` avec les clés modifiées. | `test_settings_changes_are_logged_and_the_audit_log_cannot_be_altered` |
| Journal immuable | `AuditLog` refuse toute modification et suppression, quel que soit le rôle. | idem |

## Point ouvert

Les paiements sont enregistrés directement (pas d'étape de validation distincte). Si la direction veut une validation des
paiements par une deuxième personne (par exemple pour les espèces), il faut définir ce circuit avant de le développer.
