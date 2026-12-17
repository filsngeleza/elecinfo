# Aide automatique (M19)

Toutes les aides fonctionnent **localement**, avec des mots-clés et des statistiques sur l'historique de l'entreprise.
**Aucun service d'IA externe, aucune clé, aucun abonnement.** Brancher un modèle de langage (payant) serait une décision
de la direction : rien n'est prévu dans le code tant qu'elle n'est pas prise.

Réglages : `config/ai.php` (mots-clés de qualification, seuils). Suivi : **Pilotage → Aide automatique**.

| Fonction | Fonctionnement | Règle de prudence |
|---|---|---|
| Assistant du site public | Cherche la question dans les services, FAQ, pages et articles **publiés** et renvoie les passages avec leur lien. | Ne répond qu'à partir des contenus publiés ; sinon, oriente vers un conseiller (contact, téléphone). **Désactivé par défaut** : Paramètres → Aide automatique. Questions conservées 90 jours, sans adresse IP ; les questions sans réponse sont listées pour enrichir la FAQ. |
| Recherche documentaire | **Documents → Recherche documentaire** : recherche en langage courant dans le titre, les étiquettes, la description, le dossier et le nom du fichier. | Résultats limités aux documents que l'utilisateur peut voir (mêmes règles que la liste des documents) ; chaque résultat cite sa source. Le contenu des fichiers n'est pas lu. Les recherches sont journalisées. |
| Qualification des demandes | À l'arrivée d'une demande de devis (domaine) ou d'une intervention (domaine, priorité, type), une suggestion est calculée par mots-clés. | Affichée sur la fiche, jamais appliquée seule. « Valider la qualification » retient les valeurs de la fiche et marque la suggestion confirmée ou corrigée ; le taux de correction est suivi. |
| Aide à la rédaction des devis | Sur un devis en brouillon, « Suggestions de lignes » propose les articles du bordereau les plus fréquents dans les devis acceptés du même domaine (au moins 3). | Le commercial coche les lignes à ajouter, puis vérifie quantités et prix avant envoi (le circuit de validation des devis s'applique). |
| Aide au diagnostic | Sur la fiche intervention : interventions résolues les plus proches et la résolution appliquée. | Bandeau « À valider par un technicien qualifié et habilité ». |
| Recommandation de produits | « Souvent commandés avec ce produit » sur la fiche boutique, d'après les commandes non annulées (au moins 2 commandes communes). | Affiché seulement si le catalogue publié compte au moins 20 produits (`AI_RECO_MIN_CATALOG`). |
| Synthèse des rapports | Résumé de l'intervention (type, temps passé, matériel, deux premières phrases des travaux, observations, signature). | Marqué « Générée automatiquement ». |
| Prévision des stocks | **Stocks → Prévision des besoins** : moyenne entre la consommation mensuelle des 12 derniers mois et celle des 3 derniers mois (sorties projet, intervention, vente), couverture en mois. | Calculée seulement pour les articles ayant au moins 12 mois d'historique. |
| Maintenance prédictive | Non activée. | À étudier quand la GMAO aura assez d'historique de pannes par équipement (les indicateurs MTBF/MTTR existent déjà dans M11). |

## Limites connues

- Les mots-clés ne comprennent pas le sens : une question formulée sans les mots du site restera sans réponse (et sera listée dans le suivi).
- La qualité de la qualification se lit dans le taux de correction : si elle est mauvaise, enrichir les mots-clés de `config/ai.php`.
