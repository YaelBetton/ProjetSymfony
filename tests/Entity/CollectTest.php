<?php

namespace App\Tests\Entity;

use App\Entity\Collect;
use App\Entity\JeuVideo;
use App\Enum\StatutJeuEnum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Component\Validator\Violation\ConstraintViolationBuilderInterface;

/**
 * Tests unitaires de l'entité Collect (TP8) : règles métier du TP6.
 *
 * Le contexte de validation de Symfony (dépendance externe) est remplacé par un mock :
 * on vérifie seulement si l'entité signale, ou non, une violation.
 */
final class CollectTest extends TestCase
{
    /** Jeu sorti le 19/06/2020 */
    private function jeuSortiLe(string $date): JeuVideo
    {
        return (new JeuVideo())->setTitre('The Last of Us Part II')->setDateSortie(new \DateTime($date));
    }

    public function testUneDateDAchatAnterieureALaSortieDuJeuEstRefusee(): void
    {
        $collect = (new Collect())
            ->setJeuVideo($this->jeuSortiLe('2020-06-19'))
            ->setDateAchat(new \DateTime('2020-06-18'));

        // La violation doit être construite une fois, avec la date de sortie au format français, sur le champ dateAchat
        $violation = $this->createMock(ConstraintViolationBuilderInterface::class);
        $violation->expects(self::once())->method('setParameter')->with('{{ date }}', '19/06/2020')->willReturnSelf();
        $violation->expects(self::once())->method('atPath')->with('dateAchat')->willReturnSelf();
        $violation->expects(self::once())->method('addViolation');

        $context = $this->createMock(ExecutionContextInterface::class);
        $context->expects(self::once())->method('buildViolation')->willReturn($violation);

        $collect->validateDateAchat($context);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function datesDAchatValides(): iterable
    {
        yield 'le jour de la sortie' => ['2020-06-19'];
        yield 'après la sortie' => ['2023-01-05'];
    }

    #[DataProvider('datesDAchatValides')]
    public function testUneDateDAchatLeJourOuApresLaSortieEstAcceptee(string $dateAchat): void
    {
        $collect = (new Collect())
            ->setJeuVideo($this->jeuSortiLe('2020-06-19'))
            ->setDateAchat(new \DateTime($dateAchat));

        $context = $this->createMock(ExecutionContextInterface::class);
        $context->expects(self::never())->method('buildViolation');

        $collect->validateDateAchat($context);
    }

    public function testChangerDeStatutMetAJourLaDateDeChangementDeStatut(): void
    {
        $collect = new Collect(); // statut par défaut : POSSEDE
        $ancienneDate = new \DateTimeImmutable('2020-01-01 10:00');
        $collect->setDateModifStatut($ancienneDate);

        $collect->setStatut(StatutJeuEnum::TERMINE);

        self::assertSame(StatutJeuEnum::TERMINE, $collect->getStatut());
        self::assertGreaterThan($ancienneDate, $collect->getDateModifStatut());
    }

    public function testRedonnerLeMemeStatutNeChangePasLaDateDeChangementDeStatut(): void
    {
        $collect = new Collect();
        $ancienneDate = new \DateTimeImmutable('2020-01-01 10:00');
        $collect->setDateModifStatut($ancienneDate);

        $collect->setStatut(StatutJeuEnum::POSSEDE); // même statut qu'avant

        self::assertEquals($ancienneDate, $collect->getDateModifStatut());
    }
}
