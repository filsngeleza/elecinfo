# API v1 (application mobile)

Base : `https://www.elecinfo.pro/api/v1` · JSON · langue selon `Accept-Language` (`fr` par défaut, `en`).

## Public

| Méthode | Chemin | Description |
| --- | --- | --- |
| GET | `/company` | Coordonnées et domaines d'activité |
| GET | `/services` | Services publiés |
| POST | `/solar/simulate` | Dimensionnement solaire (mêmes champs que le simulateur du site) |
| POST | `/auth/token` | `email`, `password`, `device_name` → jeton (clients avec e-mail vérifié uniquement) |

## Client authentifié (`Authorization: Bearer <jeton>`)

| Méthode | Chemin | Description |
| --- | --- | --- |
| GET | `/me` | Profil |
| GET | `/quote-requests` | Mes demandes de devis |
| GET | `/quotes` | Mes devis émis |
| GET | `/tickets` | Mes interventions |
| GET | `/tickets/{reference}` | Détail et historique visible par le client |
| POST | `/tickets` | Nouvelle demande d'intervention (`domain`, `type`, `priority`, `description`, `site_address`, `commune`, `equipment`) |
| DELETE | `/auth/token` | Révoquer le jeton courant |

Les jetons expirent après 30 jours (`SANCTUM_TOKEN_MINUTES`). Le personnel n'a pas accès à l'API dans cette version.
