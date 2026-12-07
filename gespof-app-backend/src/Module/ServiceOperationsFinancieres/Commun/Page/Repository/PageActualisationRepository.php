<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Page\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Page\PageActualisation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<PageActualisation>
 */
class PageActualisationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PageActualisation::class);
    }

    public function enCoursPourPage(string $pageCode, \DateTimeImmutable $debut, \DateTimeImmutable $fin): ?PageActualisation
    {
        /** @var PageActualisation|null $a */
        $a = $this->createQueryBuilder('a')
            ->andWhere('a.pageCode = :code')
            ->andWhere('a.dateDebut = :debut')
            ->andWhere('a.dateFin = :fin')
            ->andWhere('a.etat IN (:etats)')
            ->setParameter('code', $pageCode)
            ->setParameter('debut', $debut)
            ->setParameter('fin', $fin)
            ->setParameter('etats', [
                PageActualisation::ETAT_EN_COURS,
                PageActualisation::ETAT_A_VALIDER,
            ])
            ->orderBy('a.id', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $a;
    }
}
