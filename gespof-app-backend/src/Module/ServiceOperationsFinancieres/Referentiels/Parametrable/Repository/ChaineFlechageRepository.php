<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\ChaineFlechage;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ChaineFlechage>
 */
class ChaineFlechageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ChaineFlechage::class);
    }

    public function save(ChaineFlechage $etape, bool $flush = false): void
    {
        $this->getEntityManager()->persist($etape);
        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(ChaineFlechage $etape, bool $flush = false): void
    {
        $this->getEntityManager()->remove($etape);
        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * @return list<ChaineFlechage>
     */
    public function listerParChaine(string $chaine): array
    {
        /** @var list<ChaineFlechage> */
        return $this->createQueryBuilder('c')
            ->where('c.chaine = :chaine')
            ->setParameter('chaine', $chaine)
            ->orderBy('c.etape', 'ASC')
            ->getQuery()
            ->getResult();
    }
}