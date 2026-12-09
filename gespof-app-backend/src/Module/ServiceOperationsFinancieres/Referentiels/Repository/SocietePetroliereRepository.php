<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Recette\SocietePetroliere;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SocietePetroliere>
 */
class SocietePetroliereRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SocietePetroliere::class);
    }

    /**
     * @return list<SocietePetroliere>
     */
    public function listerParMatricule(): array
    {
        /** @var list<SocietePetroliere> $societes */
        $societes = $this->createQueryBuilder('s')
            ->orderBy('s.matricule', 'ASC')
            ->getQuery()
            ->getResult();

        return $societes;
    }

    public function trouverParMatricule(string $matricule): ?SocietePetroliere
    {
        return $this->find($matricule);
    }

    /**
     * Matricules des compagnies contribuables (pétrole) pour le marquage N/A 1812-201.
     *
     * @return array<string, true>
     */
    public function indexerMatriculesContribuables(): array
    {
        /** @var list<array{matricule: string}> $rows */
        $rows = $this->createQueryBuilder('s')
            ->select('s.matricule AS matricule')
            ->andWhere('s.petrole = true')
            ->getQuery()
            ->getArrayResult();

        $out = [];
        foreach ($rows as $row) {
            $m = trim((string) ($row['matricule'] ?? ''));
            if ($m !== '') {
                $out[$m] = true;
            }
        }

        return $out;
    }
}
