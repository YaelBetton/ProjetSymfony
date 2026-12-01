<?php

namespace App\Controller;

use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\Exception\ConnectionException;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Service\Attribute\Required;

/**
 * Gestion des erreurs d'écriture en base de données (TP8), commune aux contrôleurs CRUD.
 *
 * Toute écriture (ajout, modification, suppression) passe par ecrireEnBase() :
 *  - l'opération est exécutée dans un try / catch ;
 *  - en cas d'échec, l'utilisateur voit un message clair (message flash « error »)
 *    au lieu d'une page d'erreur 500, et l'erreur technique est journalisée (Monolog).
 *
 * Erreurs gérées : base injoignable, valeur déjà existante (contrainte d'unicité),
 * élément encore utilisé (clé étrangère), et toute autre erreur SQL.
 */
trait GestionErreursBddTrait
{
    private LoggerInterface $logger;

    #[Required]
    public function setLogger(LoggerInterface $logger): void
    {
        $this->logger = $logger;
    }

    /**
     * Exécute une opération d'écriture puis enregistre (flush) en gérant les erreurs.
     *
     * @param callable(EntityManagerInterface): void $operation ex. fn ($em) => $em->persist($genre)
     * @param string                                 $action    description pour le journal, ex. « ajout du genre ACTION »
     *
     * @return bool true si l'enregistrement a réussi, false sinon (message flash déjà ajouté)
     */
    private function ecrireEnBase(EntityManagerInterface $entityManager, callable $operation, string $action): bool
    {
        try {
            $operation($entityManager);
            $entityManager->flush();

            return true;
        } catch (UniqueConstraintViolationException $e) {
            $message = 'Enregistrement impossible : une donnée identique existe déjà.';
        } catch (ForeignKeyConstraintViolationException $e) {
            $message = 'Opération impossible : cet élément est encore utilisé par d\'autres données.';
        } catch (ConnectionException $e) {
            $message = 'La base de données est momentanément indisponible. Veuillez réessayer dans quelques instants.';
        } catch (DbalException $e) {
            $message = 'Une erreur est survenue lors de l\'enregistrement. Veuillez réessayer.';
        }

        // Détail technique dans les logs uniquement (jamais affiché à l'utilisateur)
        $this->logger->error(sprintf('Échec de l\'opération en base (%s) : %s', $action, $e->getMessage()), ['exception' => $e]);
        $this->addFlash('error', $message);

        return false;
    }
}
