<?php

namespace App\Tests\Entity;

use App\Entity\Collect;
use App\Entity\JeuVideo;
use PHPUnit\Framework\TestCase;

/**
 * Tests unitaires de l'entité JeuVideo (TP8).
 *
 * On teste la logique de l'entité (initialisation, gestion de la relation avec Collect),
 * pas les getters / setters simples. Aucun noyau Symfony ni base de données : TestCase pur.
 */
final class JeuVideoTest extends TestCase
{
    public function testUnNouveauJeuALaDateDeCreationDuJourEtAucuneModification(): void
    {
        $avant = new \DateTimeImmutable();
        $jeu = new JeuVideo();
        $apres = new \DateTimeImmutable();

        self::assertNotNull($jeu->getCreatedAt());
        self::assertGreaterThanOrEqual($avant, $jeu->getCreatedAt());
        self::assertLessThanOrEqual($apres, $jeu->getCreatedAt());
        self::assertNull($jeu->getUpdatedAt(), 'Un jeu qui vient d\'être créé n\'a pas encore été modifié.');
        self::assertCount(0, $jeu->getCollects(), 'Un nouveau jeu n\'est dans aucune collection.');
    }

    public function testAjouterLeJeuAUneCollectionRelieLesDeuxEntites(): void
    {
        $jeu = new JeuVideo();
        $collect = new Collect();

        $jeu->addCollect($collect);

        self::assertCount(1, $jeu->getCollects());
        self::assertTrue($jeu->getCollects()->contains($collect));
        // Le côté « propriétaire » de la relation (celui enregistré en base) est mis à jour automatiquement
        self::assertSame($jeu, $collect->getJeuVideo());
    }

    public function testAjouterDeuxFoisLaMemeCollectionNeCreePasDeDoublon(): void
    {
        $jeu = new JeuVideo();
        $collect = new Collect();

        $jeu->addCollect($collect);
        $jeu->addCollect($collect);

        self::assertCount(1, $jeu->getCollects());
    }

    public function testRetirerUneCollectionLaSupprimeDesCollectionsDuJeu(): void
    {
        $jeu = new JeuVideo();
        $collectGardee = new Collect();
        $collectRetiree = new Collect();
        $jeu->addCollect($collectGardee)->addCollect($collectRetiree);

        $jeu->removeCollect($collectRetiree);

        self::assertCount(1, $jeu->getCollects());
        self::assertTrue($jeu->getCollects()->contains($collectGardee));
        self::assertFalse($jeu->getCollects()->contains($collectRetiree));
    }
}
