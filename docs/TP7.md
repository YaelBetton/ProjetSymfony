# TP7 — API et Logs

## 1. API REST

### Contrôleur, vues, routes

- Contrôleur unique : `src/Controller/ApiController.php`, préfixe de route `/api` défini **au niveau du contrôleur** (`#[Route('/api', name: 'api_')]`).
- **Aucune vue** : chaque méthode renvoie une `JsonResponse` (JSON valide, accents non échappés, indenté). Seul `/api/ping` renvoie du texte (`pong`), comme demandé.
- Les routes reprennent celles de l'application : `/jeu_video` → `/api/jeu_video`, `/genre/{id}` → `/api/genre/{id}`, la collection affichée sur `/utilisateur/{id}` → `/api/utilisateur/{id}/collection`.
- Données construites explicitement (méthodes `jeuToArray()`, `genreToArray()`) : on maîtrise ce qui est exposé et on évite les références circulaires entre entités. Dates au format ISO 8601.
- L'API n'étant pas authentifiée, les données personnelles des utilisateurs (mail, date de naissance) **ne sont pas exposées**.

### Webservices

| # | Fonctionnalité | Méthode | Route | Codes possibles |
|---|---|---|---|---|
| 1 | Liste des jeux vidéo (genre, éditeur, développeur) | GET | `/api/jeu_video` | 200 |
| 2 | Détail d'un jeu vidéo | GET | `/api/jeu_video/{id}` | 200, 400, 404 |
| 3 | Liste des genres (avec nombre de jeux) | GET | `/api/genre` | 200 |
| 4 | Détail d'un genre (avec ses jeux) | GET | `/api/genre/{id}` | 200, 400, 404 |
| 5 | Collection d'un utilisateur | GET | `/api/utilisateur/{id}/collection` | 200, 400, 404 |
| 6 | Suppression d'un genre | **DELETE** | `/api/genre/{id}` | 200, 400, 404, 409 |
| 7 | Ping | GET | `/api/ping` | 200 (`pong`) |
| 8 | Healthcheck | GET | `/api/healthcheck` | 200 (tout OK), 503 (une vérification KO) |

### Gestion des erreurs et codes retours

Toutes les erreurs de l'API sont renvoyées **en JSON**, avec le code HTTP approprié et un message en français :

```json
{ "erreur": { "code": 404, "message": "Aucun genre ne correspond à l'identifiant 9999." } }
```

| Code | Cas |
|---|---|
| 400 Bad Request | identifiant non entier positif (`/api/genre/abc`, `/api/jeu_video/-3`, `/api/genre/1.5`) |
| 404 Not Found | ressource inexistante (`/api/genre/9999`) ou webservice inexistant (`/api/inexistant`) |
| 405 Method Not Allowed | mauvaise méthode HTTP (`POST /api/genre/1`) ; l'en-tête `Allow` indique les méthodes acceptées |
| 409 Conflict | suppression d'un genre auquel des jeux sont rattachés |
| 500 Internal Server Error | erreur inattendue (détail technique affiché uniquement en environnement de développement) |
| 503 Service Unavailable | healthcheck en échec |

Les cas 400, 404 (ressource), 409 sont gérés dans le contrôleur ; les cas que le contrôleur ne voit pas (webservice inexistant, 405, 500) sont convertis en JSON par `src/EventSubscriber/ApiExceptionSubscriber.php` pour toutes les URL `/api` (le site garde ses pages d'erreur HTML).

### Santé de l'API

- `/api/ping` : `200` + `pong` (`text/plain`).
- `/api/healthcheck` : vérifie que la **base de données** répond (requête `SELECT 1` chronométrée) et que les **dossiers nécessaires** sont accessibles en écriture (images des jeux, images de profil, logs, cache). Renvoie le statut global, la date, les versions PHP/Symfony et le détail de chaque vérification.

## 2. Logs

### Installation de Monolog — montée en Symfony 7.4

`composer require symfony/monolog-bundle` était **bloqué** sous Symfony 7.3 : toutes les versions compatibles de `symfony/monolog-bridge` sont concernées par la faille **CVE-2026-45077** (désérialisation d'objets PHP sans authentification, gravité élevée), corrigée seulement à partir de 7.4.12, et la branche 7.3 n'est plus maintenue.

Le projet a donc été monté en **Symfony 7.4 LTS** (7.4.25), puis Monolog installé (`monolog/monolog` 3.13, `symfony/monolog-bundle` 4.1). Après la montée de version, `composer audit` ne signale **plus aucune faille** (25 avis auparavant).

### Configuration (`config/packages/monolog.yaml`)

| Préconisation | Réalisation |
|---|---|
| Utilisation de Monolog | `symfony/monolog-bundle` |
| Chaque action loguée | `src/EventSubscriber/ActionLogSubscriber.php` écoute chaque requête (site **et** API) |
| Une action = une ligne | canal dédié `action`, écrit dans son propre fichier ; une seule ligne par requête |
| Entrées horodatées | `[2026-11-30 17:54:49]` (fuseau Europe/Paris, option `monolog.timezone`) |
| Niveau de log | `INFO` (succès, redirection), `WARNING` (erreur client 4xx), `ERROR` (erreur serveur 5xx) |
| Appels à l'API logués | oui, préfixe `API` (et `SITE` pour les pages) |
| Rotation avec Monolog | handler `rotating_file` |
| Un fichier par jour, nommé avec la date | `filename_format: '{filename}-{date}'`, `date_format: 'Y-m-d'` → `var/log/dev-2026-11-30.log` |
| 4200 fichiers conservés, anciens supprimés | `max_files: 4200` |

Deux journaux :

- `var/log/<env>-AAAA-MM-JJ.log` : **journal des actions**, une ligne par action ;
- `var/log/symfony-<env>-AAAA-MM-JJ.log` : messages techniques de Symfony (requêtes SQL, routage…), même rotation. Séparé pour que le journal des actions reste lisible.

En production, les deux journaux sont écrits dans des fichiers (`prod-AAAA-MM-JJ.log`, `symfony-prod-AAAA-MM-JJ.log`) au lieu de `stderr`.

Exemple de journal des actions :

```
[2026-11-30 17:54:48] action.INFO: SITE GET / -> DefaultController::index (route index) : HTTP 200 en 128 ms
[2026-11-30 17:54:49] action.WARNING: SITE GET /page-inexistante -> aucun contrôleur (route aucune) : HTTP 404 en 151 ms - exception Symfony\Component\HttpKernel\Exception\NotFoundHttpException
[2026-11-30 17:54:49] action.INFO: API GET /api/jeu_video -> ApiController::listJeuxVideo (route api_jeu_video_index) : HTTP 200 en 20 ms
[2026-11-30 17:54:49] action.WARNING: API DELETE /api/genre/1 -> ApiController::deleteGenre (route api_genre_delete) : HTTP 409 en 28 ms
[2026-11-30 17:55:44] action.WARNING: SITE POST /genre/new -> GenreController::new (route app_genre_new) : HTTP 422 en 136 ms
```

Limite connue : PHP étant configuré en UTC sur le serveur WAMP, Monolog change de fichier à minuit UTC (1 h ou 2 h du matin heure française), alors que l'heure écrite dans chaque ligne est l'heure française.

## Vérifications effectuées

| Test | Résultat |
|---|---|
| 21 appels à l'API (cas normaux et d'erreur, méthodes GET/DELETE/POST/PUT) | code HTTP attendu dans 21 cas sur 21, JSON valide à chaque réponse |
| Suppression réelle d'un genre de test sans jeu (`DELETE`) | 200, genre supprimé en base, 2ᵉ appel → 404 |
| Site et API après montée en Symfony 7.4 | 15 pages du site + 5 endpoints en 200 ; lint conteneur, Twig, YAML et schéma Doctrine OK |
| Journal des actions | une ligne par requête (site, API, 404, 405, POST de formulaire), barre de debug non journalisée |
| Rotation (4205 anciens fichiers + nouveau jour, paramètres du projet) | 4200 fichiers conservés, les 6 plus anciens supprimés automatiquement |
