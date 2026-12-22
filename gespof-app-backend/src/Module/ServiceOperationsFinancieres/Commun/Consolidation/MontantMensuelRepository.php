<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Consolidation;

use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\MontantMensuel;
use App\Module\ServiceOperationsFinancieres\Enum\OrigineMontantMensuel;
use App\Module\ServiceOperationsFinancieres\Enum\SensMontantCompte;
use App\Module\ServiceOperationsFinancieres\Srot\Support\SensRubrique;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<MontantMensuel>
 */
class MontantMensuelRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MontantMensuel::class);
    }

    public function trouver(
        int $exerciceAnnee,
        SensMontantCompte $sens,
        string $rubriqueCode,
        int $mois,
        OrigineMontantMensuel $origine,
    ): ?MontantMensuel {
        /** @var MontantMensuel|null $m */
        $m = $this->findOneBy([
            'exerciceAnnee' => $exerciceAnnee,
            'sens' => $sens,
            'rubriqueCode' => $rubriqueCode,
            'mois' => $mois,
            'origine' => $origine,
        ]);

        return $m;
    }

    /**
     * @return list<MontantMensuel>
     */
    public function listerParExercice(int $exerciceAnnee, ?OrigineMontantMensuel $origine = null): array
    {
        $qb = $this->createQueryBuilder('m')
            ->andWhere('m.exerciceAnnee = :annee')
            ->setParameter('annee', $exerciceAnnee)
            ->orderBy('m.rubriqueCode', 'ASC')
            ->addOrderBy('m.mois', 'ASC');

        if ($origine instanceof OrigineMontantMensuel) {
            $qb->andWhere('m.origine = :origine')->setParameter('origine', $origine);
        }

        /** @var list<MontantMensuel> $rows */
        $rows = $qb->getQuery()->getResult();

        return $rows;
    }

    /**
     * Montants d'un exercice par code et par mois, vus d'une nomenclature. Un code partagé ne donne
     * que ses montants de ce sens ; les autres codes n'ont qu'une ligne SROT, quel que soit le sens.
     *
     * @param list<OrigineMontantMensuel> $origines
     *
     * @return array<string, array<int, string>>
     */
    public function index(int $exerciceAnnee, SensMontantCompte $sens, array $origines): array
    {
        $out = [];
        foreach ($this->listerParExercice($exerciceAnnee) as $m) {
            $code = $m->getRubriqueCode();
            if (!in_array($m->getOrigine(), $origines, true) || ($m->getSens() !== $sens && SensRubrique::partage($code))) {
                continue;
            }
            $out[$code][$m->getMois()] = bcadd($out[$code][$m->getMois()] ?? '0.00', $m->getMontant(), 2);
        }

        return $out;
    }

    public function supprimerParExerciceEtOrigine(int $exerciceAnnee, OrigineMontantMensuel $origine): int
    {
        return $this->createQueryBuilder('m')
            ->delete()
            ->andWhere('m.exerciceAnnee = :annee')
            ->andWhere('m.origine = :origine')
            ->setParameter('annee', $exerciceAnnee)
            ->setParameter('origine', $origine)
            ->getQuery()
            ->execute();
    }
}
