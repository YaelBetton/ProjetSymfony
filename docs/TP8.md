# TP8 — Erreurs, tests unitaires et préparation à la production

## 1. Gestion des erreurs

### 1.1 Gestion des exceptions

| Erreur potentielle | Avant | Gestion mise en place |
|---|---|---|
| Ressource inexistante (`/jeu_video/9999`, `/genre/9999`…) | 404 avec message technique de Doctrine | `#[MapEntity(message: 'Jeu vidéo introuvable.')]` : `NotFoundHttpException` avec message français (16 paramètres, 5 contrôleurs) |
| Écriture en base impossible (base injoignable, doublon, élément encore utilisé, erreur SQL) | erreur 500 brute | `try` / `catch` centralisé dans `src/Controller/GestionErreursBddTrait.php` (méthode `ecrireEnBase()`), utilisé par les 15 écritures du site |
| Suppression d'un genre via l'API en échec | erreur 500 brute | `try` / `catch` dans `ApiController`, réponse JSON 500 |
| Jeton CSRF invalide (suppression d'un jeu) | ignoré silencieusement | message d'erreur à l'utilisateur |
| Envoi d'image échoué | déjà géré | `catch (FileException)` (inchangé) |

`ecrireEnBase()` attrape, du plus précis au plus général : `UniqueConstraintViolationException`, `ForeignKeyConstraintViolationException`, `ConnectionException`, puis toute `Doctrine\DBAL\Exception`. L'utilisateur voit un message clair (flash « error ») et revient sur le formulaire ; le détail technique est **journalisé** (Monolog, TP7) mais jamais affiché.

Corrections faites au passage (ordre des opérations) : l'image d'un jeu ou d'un utilisateur n'est plus effacée du disque **avant** la suppression en base (elle était perdue si la suppression échouait), et une image envoyée n'est plus laissée orpheline si l'ajout échoue.

### 1.2 Pages d'erreur personnalisées

`templates/bundles/TwigBundle/Exception/` :

- `error.html.twig` : toutes les erreurs (dont 500), étend `base.html.twig` (menu, fil d'Ariane, pied de page) et définit des blocs ;
- `error404.html.twig` et `error403.html.twig` : héritent de `error.html.twig` et ne redéfinissent que le titre, le message et les boutons (pas de HTML dupliqué).

Aperçu en développement : `/_error/404`, `/_error/403`, `/_error/500`.

## 2. Tests unitaires

- Installation : `composer require --dev symfony/test-pack` (PHPUnit 13.4), configuration `phpunit.dist.xml`, lancement : `php bin/phpunit`.
- Tests **unitaires** : les classes étendent `PHPUnit\Framework\TestCase` (sans noyau Symfony ni base de données). Les getters / setters ne sont pas testés.
- `tests/Entity/JeuVideoTest.php` (classe demandée, 4 tests) : date de création à l'instanciation ; ajout à une collection qui relie les deux entités ; pas de doublon si on ajoute deux fois ; retrait d'une collection.
- `tests/Entity/CollectTest.php` (5 tests) : règle « date d'achat pas antérieure à la sortie du jeu » avec un **mock** du contexte de validation (violation construite une fois, sur le bon champ, avec la date au format français ; aucune violation le jour même ou après) ; la date de changement de statut ne bouge que si le statut change.

Résultat : `OK (9 tests, 24 assertions)`.

## 3. Préparation à la mise en production

| Action de l'énoncé | Réalisation |
|---|---|
| Sauvegarder le code et la BDD | code : Git ; base : `var/backup/bdd_avant_mep_2026-12-01.sql` (mysqldump) |
| Retirer le code de débogage | recherche de `dump(`, `dd(`, `var_dump`, `print_r`, `console.log`… : aucune occurrence |
| Retirer les failles (mots de passe en dur) | aucun secret dans le code ; la clé `APP_SECRET` était **vide** dans `.env` → clé aléatoire propre à la machine dans `.env.local` (exclu de Git). La clé de `.env.dev` ne sert qu'en développement. |
| Configurer les variables d'environnement, passer en prod | `.env.local` : `APP_ENV=prod`, `APP_DEBUG=0`, `APP_SECRET` (vérifié avec `php bin/console debug:dotenv`) |
| Mettre à jour la BDD | migrations à jour (`doctrine:migrations:status` : 0 nouvelle) ; en production on utilise `doctrine:migrations:migrate` plutôt que `schema:update -f` |
| Nettoyer le cache | `php bin/console cache:clear` (environnement prod) |
| Procédure d'installation / déploiement | `docs/Procedure_deploiement.pdf` : 1 page A4, Arial 13 pt, marges 2,5 cm (source : `docs/procedure-deploiement.html`) |

Pour revenir en développement : dans `.env.local`, `APP_ENV=dev` et `APP_DEBUG=1`, puis `php bin/console cache:clear`.

## Vérifications effectuées

| Test | Résultat |
|---|---|
| 6 URL de ressources inexistantes (jeu, genre, éditeur, utilisateur, collection, ajout à la collection d'un utilisateur inexistant) | 404 avec message français |
| Base indisponible pendant l'ajout d'un genre (base inexistante simulée) | redirection vers le formulaire, message « La base de données est momentanément indisponible… », erreur journalisée |
| Pages d'erreur avec le noyau en **production** : page inexistante, jeu inexistant, 403, exception non gérée (500), base indisponible | page personnalisée correspondante, **aucune information technique** (classe, trace, SQL) |
| Site réel via Apache en production | 12 pages / endpoints en 200, `/_profiler` en 404, pas de barre de debug ni d'en-tête `X-Debug-Token`, journaux `prod-AAAA-MM-JJ.log` |
| Tests unitaires | 9 tests, 24 assertions, tous verts |
| Procédure PDF | 1 page, police Arial (normal et gras), format A4 |
