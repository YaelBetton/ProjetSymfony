<?php

namespace App\Controller;

use App\Entity\Collect;
use App\Entity\Genre;
use App\Entity\JeuVideo;
use App\Entity\Utilisateur;
use App\Repository\GenreRepository;
use App\Repository\JeuVideoRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * API REST de l'application (TP7) : uniquement des réponses JSON, aucune vue.
 *
 * Les routes reprennent celles de l'application, préfixées par /api :
 *   /jeu_video  ->  /api/jeu_video
 *
 * Codes HTTP renvoyés :
 *   200 OK                 : succès
 *   400 Bad Request        : paramètre invalide (ex. identifiant non numérique)
 *   404 Not Found          : ressource ou webservice inexistant
 *   405 Method Not Allowed : mauvaise méthode HTTP (cf. App\EventSubscriber\ApiExceptionSubscriber)
 *   409 Conflict           : suppression impossible (genre encore utilisé)
 *   503 Service Unavailable: healthcheck en échec
 */
#[Route('/api', name: 'api_')]
final class ApiController extends AbstractController
{
    /** Options d'encodage : accents et « / » lisibles, JSON indenté */
    private const JSON_OPTIONS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly \Psr\Log\LoggerInterface $logger,
    ) {
    }

    // =====================================================================
    // 1 et 2 — Jeux vidéo
    // =====================================================================

    /**
     * 1 — Liste de tous les jeux vidéo (avec genre, éditeur et développeur).
     */
    #[Route('/jeu_video', name: 'jeu_video_index', methods: ['GET'])]
    public function listJeuxVideo(Request $request, JeuVideoRepository $jeuVideoRepository): JsonResponse
    {
        $jeux = $jeuVideoRepository->createQueryBuilder('j')
            ->leftJoin('j.genre', 'g')->addSelect('g')
            ->leftJoin('j.editeur', 'e')->addSelect('e')
            ->leftJoin('j.developpeur', 'd')->addSelect('d')
            ->orderBy('j.titre', 'ASC')
            ->getQuery()
            ->getResult();

        return $this->json(array_map(fn (JeuVideo $jeu) => $this->jeuToArray($jeu, $request), $jeux));
    }

    /**
     * 2 — Détail d'un jeu vidéo, identifié par son id.
     */
    #[Route('/jeu_video/{id}', name: 'jeu_video_show', methods: ['GET'])]
    public function showJeuVideo(string $id, Request $request): JsonResponse
    {
        if (null !== $error = $this->checkId($id)) {
            return $error;
        }

        $jeu = $this->entityManager->find(JeuVideo::class, (int) $id);
        if (null === $jeu) {
            return $this->error(Response::HTTP_NOT_FOUND, sprintf('Aucun jeu vidéo ne correspond à l\'identifiant %s.', $id));
        }

        return $this->json($this->jeuToArray($jeu, $request));
    }

    // =====================================================================
    // 3, 4 et 6 — Genres
    // =====================================================================

    /**
     * 3 — Liste de tous les genres (avec le nombre de jeux de chacun).
     */
    #[Route('/genre', name: 'genre_index', methods: ['GET'])]
    public function listGenres(GenreRepository $genreRepository): JsonResponse
    {
        $genres = $genreRepository->createQueryBuilder('g')
            ->leftJoin('g.jeuVideos', 'j')->addSelect('j')
            ->orderBy('g.nom', 'ASC')
            ->getQuery()
            ->getResult();

        return $this->json(array_map(fn (Genre $genre) => $this->genreToArray($genre), $genres));
    }

    /**
     * 4 — Détail d'un genre, identifié par son id (avec la liste de ses jeux).
     */
    #[Route('/genre/{id}', name: 'genre_show', methods: ['GET'])]
    public function showGenre(string $id): JsonResponse
    {
        if (null !== $error = $this->checkId($id)) {
            return $error;
        }

        $genre = $this->entityManager->find(Genre::class, (int) $id);
        if (null === $genre) {
            return $this->error(Response::HTTP_NOT_FOUND, sprintf('Aucun genre ne correspond à l\'identifiant %s.', $id));
        }

        $data = $this->genreToArray($genre);
        $data['jeux'] = array_map(
            fn (JeuVideo $jeu) => ['id' => $jeu->getId(), 'titre' => $jeu->getTitre()],
            $genre->getJeuVideos()->toArray(),
        );

        return $this->json($data);
    }

    /**
     * 6 — Suppression d'un genre, identifié par son id (méthode HTTP DELETE).
     * Refusée (409) si des jeux vidéo sont encore rattachés à ce genre.
     */
    #[Route('/genre/{id}', name: 'genre_delete', methods: ['DELETE'])]
    public function deleteGenre(string $id): JsonResponse
    {
        if (null !== $error = $this->checkId($id)) {
            return $error;
        }

        $genre = $this->entityManager->find(Genre::class, (int) $id);
        if (null === $genre) {
            return $this->error(Response::HTTP_NOT_FOUND, sprintf('Aucun genre ne correspond à l\'identifiant %s.', $id));
        }

        $nbJeux = $genre->getJeuVideos()->count();
        if ($nbJeux > 0) {
            return $this->error(Response::HTTP_CONFLICT, sprintf(
                'Impossible de supprimer le genre « %s » : %d jeu(x) vidéo y est/sont encore rattaché(s).',
                $genre->getNom(),
                $nbJeux,
            ));
        }

        $supprime = ['id' => $genre->getId(), 'nom' => $genre->getNom()];

        try {
            $this->entityManager->remove($genre);
            $this->entityManager->flush();
        } catch (\Doctrine\DBAL\Exception $e) {
            $this->logger->error(sprintf('API : échec de la suppression du genre « %s » : %s', $supprime['nom'], $e->getMessage()), ['exception' => $e]);

            return $this->error(Response::HTTP_INTERNAL_SERVER_ERROR, 'La suppression a échoué suite à une erreur de base de données. Veuillez réessayer.');
        }

        return $this->json([
            'message' => sprintf('Le genre « %s » a été supprimé.', $supprime['nom']),
            'genre' => $supprime,
        ]);
    }

    // =====================================================================
    // 5 — Collection d'un utilisateur
    // =====================================================================

    /**
     * 5 — Collection de jeux vidéo d'un utilisateur, identifié par son id.
     * (Dans l'application, la collection s'affiche sur la fiche /utilisateur/{id}.)
     */
    #[Route('/utilisateur/{id}/collection', name: 'utilisateur_collection', methods: ['GET'])]
    public function showCollection(string $id, Request $request): JsonResponse
    {
        if (null !== $error = $this->checkId($id)) {
            return $error;
        }

        $utilisateur = $this->entityManager->find(Utilisateur::class, (int) $id);
        if (null === $utilisateur) {
            return $this->error(Response::HTTP_NOT_FOUND, sprintf('Aucun utilisateur ne correspond à l\'identifiant %s.', $id));
        }

        return $this->json([
            // Données personnelles (mail, date de naissance) volontairement non exposées : l'API n'est pas authentifiée
            'utilisateur' => [
                'id' => $utilisateur->getId(),
                'pseudonyme' => $utilisateur->getPseudonyme(),
                'prenom' => $utilisateur->getPrenom(),
                'nom' => $utilisateur->getNom(),
            ],
            'nbJeux' => $utilisateur->getCollects()->count(),
            'totalPrixAchat' => round($utilisateur->getTotalPrixAchat(), 2),
            'collection' => array_map(fn (Collect $collect) => [
                'id' => $collect->getId(),
                'statut' => [
                    'code' => $collect->getStatut()->value,
                    'libelle' => $collect->getStatut()->getLabel(),
                ],
                'prixAchat' => null !== $collect->getPrixAchat() ? (float) $collect->getPrixAchat() : null,
                'dateAchat' => $collect->getDateAchat()?->format('Y-m-d'),
                'dateModifStatut' => $collect->getDateModifStatut()?->format(\DateTimeInterface::ATOM),
                'commentaire' => $collect->getCommentaire(),
                'jeu' => $this->jeuToArray($collect->getJeuVideo(), $request),
                'createdAt' => $collect->getCreatedAt()?->format(\DateTimeInterface::ATOM),
                'updatedAt' => $collect->getUpdatedAt()?->format(\DateTimeInterface::ATOM),
            ], $utilisateur->getCollects()->toArray()),
        ]);
    }

    // =====================================================================
    // 7 et 8 — Santé de l'API
    // =====================================================================

    /**
     * 7 — Ping : réponse HTTP 200 avec le texte « pong ».
     */
    #[Route('/ping', name: 'ping', methods: ['GET'])]
    public function ping(): Response
    {
        return new Response('pong', Response::HTTP_OK, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /**
     * 8 — Healthcheck : état de santé de l'API et de ses dépendances (JSON).
     * Renvoie 200 si toutes les vérifications passent, 503 sinon.
     */
    #[Route('/healthcheck', name: 'healthcheck', methods: ['GET'])]
    public function healthcheck(
        #[Autowire('%kernel.project_dir%')] string $projectDir,
        #[Autowire('%kernel.logs_dir%')] string $logsDir,
        #[Autowire('%kernel.cache_dir%')] string $cacheDir,
    ): JsonResponse {
        $checks = [
            'baseDeDonnees' => $this->checkDatabase(),
            'dossierImagesJeux' => $this->checkWritableDir($projectDir.'/public/uploads/jeux'),
            'dossierImagesUtilisateurs' => $this->checkWritableDir($projectDir.'/public/uploads/utilisateurs'),
            'dossierLogs' => $this->checkWritableDir($logsDir),
            'dossierCache' => $this->checkWritableDir($cacheDir),
        ];

        $ok = !\in_array('KO', array_column($checks, 'statut'), true);

        return $this->json([
            'statut' => $ok ? 'OK' : 'KO',
            'date' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
            'versions' => [
                'php' => \PHP_VERSION,
                'symfony' => \Symfony\Component\HttpKernel\Kernel::VERSION,
            ],
            'verifications' => $checks,
        ], $ok ? Response::HTTP_OK : Response::HTTP_SERVICE_UNAVAILABLE);
    }

    // =====================================================================
    // Méthodes utilitaires
    // =====================================================================

    /**
     * Réponse JSON lisible (accents non échappés, indentation).
     *
     * @param array<string, string> $headers
     */
    protected function json(mixed $data, int $status = 200, array $headers = [], array $context = []): JsonResponse
    {
        $response = new JsonResponse(null, $status, $headers);
        $response->setEncodingOptions(self::JSON_OPTIONS);
        $response->setData($data);

        return $response;
    }

    /**
     * Réponse d'erreur JSON homogène : {"erreur": {"code": 404, "message": "..."}}.
     */
    private function error(int $status, string $message): JsonResponse
    {
        return $this->json(['erreur' => ['code' => $status, 'message' => $message]], $status);
    }

    /**
     * Vérifie qu'un identifiant passé dans l'URL est un entier positif.
     *
     * @return JsonResponse|null une réponse 400 si l'identifiant est invalide, null sinon
     */
    private function checkId(string $id): ?JsonResponse
    {
        if (!ctype_digit($id) || (int) $id < 1 || \strlen($id) > 10) {
            return $this->error(Response::HTTP_BAD_REQUEST, sprintf('Identifiant invalide « %s » : un entier positif est attendu.', $id));
        }

        return null;
    }

    /**
     * Représentation JSON d'un jeu vidéo.
     *
     * @return array<string, mixed>
     */
    private function jeuToArray(JeuVideo $jeu, Request $request): array
    {
        return [
            'id' => $jeu->getId(),
            'titre' => $jeu->getTitre(),
            'description' => $jeu->getDescription(),
            'dateSortie' => $jeu->getDateSortie()?->format('Y-m-d'),
            'prix' => null !== $jeu->getPrix() ? (float) $jeu->getPrix() : null,
            'image' => $jeu->getImageUrl() ? $request->getSchemeAndHttpHost().$request->getBasePath().'/'.$jeu->getImageUrl() : null,
            'genre' => $jeu->getGenre() ? ['id' => $jeu->getGenre()->getId(), 'nom' => $jeu->getGenre()->getNom()] : null,
            'editeur' => $jeu->getEditeur() ? ['id' => $jeu->getEditeur()->getId(), 'nom' => $jeu->getEditeur()->getNom()] : null,
            'developpeur' => $jeu->getDeveloppeur() ? ['id' => $jeu->getDeveloppeur()->getId(), 'nom' => $jeu->getDeveloppeur()->getNom()] : null,
            'createdAt' => $jeu->getCreatedAt()?->format(\DateTimeInterface::ATOM),
            'updatedAt' => $jeu->getUpdatedAt()?->format(\DateTimeInterface::ATOM),
        ];
    }

    /**
     * Représentation JSON d'un genre.
     *
     * @return array<string, mixed>
     */
    private function genreToArray(Genre $genre): array
    {
        return [
            'id' => $genre->getId(),
            'nom' => $genre->getNom(),
            'description' => $genre->getDescription(),
            'actif' => $genre->isActif(),
            'nbJeux' => $genre->getJeuVideos()->count(),
            'createdAt' => $genre->getCreatedAt()?->format(\DateTimeInterface::ATOM),
            'updatedAt' => $genre->getUpdatedAt()?->format(\DateTimeInterface::ATOM),
        ];
    }

    /**
     * Healthcheck : la base de données répond-elle ? (requête « SELECT 1 » chronométrée)
     *
     * @return array<string, mixed>
     */
    private function checkDatabase(): array
    {
        $start = microtime(true);
        try {
            $this->entityManager->getConnection()->executeQuery('SELECT 1')->fetchOne();

            return ['statut' => 'OK', 'tempsReponseMs' => round((microtime(true) - $start) * 1000, 1)];
        } catch (\Throwable) {
            return ['statut' => 'KO', 'message' => 'La base de données est injoignable.'];
        }
    }

    /**
     * Healthcheck : un dossier nécessaire à l'application existe-t-il et est-il accessible en écriture ?
     *
     * @return array<string, string>
     */
    private function checkWritableDir(string $dir): array
    {
        return is_dir($dir) && is_writable($dir)
            ? ['statut' => 'OK']
            : ['statut' => 'KO', 'message' => 'Dossier absent ou non accessible en écriture.'];
    }
}
