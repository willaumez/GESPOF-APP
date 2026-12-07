<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support;

use App\Module\ServiceOperationsFinancieres\Commun\Periode\Repository\PeriodeRepository;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Enum\Mois;
use App\Shared\Exception\DonneesInvalidesException;

final class PeriodeImportResolver
{
    public function __construct(private readonly PeriodeRepository $periodeRepository)
    {
    }

    /**
     * @return array{0: \DateTimeImmutable, 1: \DateTimeImmutable}
     */
    public function validerDates(string $debut, string $fin): array
    {
        $d1 = $this->parser($debut);
        $d2 = $this->parser($fin);
        if (!$d1 || !$d2) {
            throw new DonneesInvalidesException('Dates invalides (attendu JJ/MM/AAAA ou AAAA-MM-JJ).');
        }
        if ($d1 > $d2) {
            throw new DonneesInvalidesException('La date de début doit être antérieure à la date de fin.');
        }

        return [$d1, $d2];
    }

    public function resoudre(?int $periodeId, ?\DateTimeImmutable $dateFin = null): Periode
    {
        if ($periodeId !== null) {
            $p = $this->periodeRepository->find($periodeId);
            if ($p instanceof Periode && $p->getId() !== null) {
                return $p;
            }
        }
        if ($dateFin instanceof \DateTimeImmutable) {
            $p = $this->periodeRepository->trouver((int) $dateFin->format('Y'), (int) $dateFin->format('n'));
            if ($p instanceof Periode && $p->getId() !== null) {
                return $p;
            }
        }
        /** @var list<Periode> $candidats */
        $candidats = $this->periodeRepository->createQueryBuilder('p')
            ->innerJoin('p.exercice', 'e')
            ->orderBy('e.annee', 'DESC')
            ->addOrderBy('p.mois', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getResult();
        $courante = $candidats[0] ?? null;
        if (!$courante instanceof Periode || $courante->getId() === null) {
            throw new DonneesInvalidesException('Aucune période SROT.');
        }

        return $courante;
    }

    public function exigerMessagePeriode(\DateTimeImmutable $fin): string
    {
        return sprintf(
            'Aucune période SROT pour %s %d.',
            Mois::tryFrom((int) $fin->format('n'))?->libelle() ?? $fin->format('m'),
            (int) $fin->format('Y'),
        );
    }

    private function parser(string $valeur): ?\DateTimeImmutable
    {
        $valeur = trim($valeur);
        if ($valeur === '') {
            return null;
        }
        foreach (['d/m/Y', 'Y-m-d', 'd-m-Y'] as $fmt) {
            $d = \DateTimeImmutable::createFromFormat($fmt, $valeur);
            if ($d instanceof \DateTimeImmutable) {
                return $d;
            }
        }

        return null;
    }
}