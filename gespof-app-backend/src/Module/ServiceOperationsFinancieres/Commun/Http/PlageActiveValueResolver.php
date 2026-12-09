<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Http;

use App\Module\ServiceOperationsFinancieres\Commun\Http\Attribute\PlageActive;
use App\Module\ServiceOperationsFinancieres\Commun\Periode\Repository\PeriodeRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Shared\Exception\DonneesInvalidesException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

/**
 * Lot 18 — résout la plage topbar (dates + période).
 */
final class PlageActiveValueResolver implements ValueResolverInterface
{
    public const HEADER_DEBUT = 'X-SOF-Date-Debut';
    public const HEADER_FIN = 'X-SOF-Date-Fin';

    public function __construct(
        private readonly PeriodeActiveValueResolver $periodeResolver,
        private readonly PeriodeRepository $periodeRepository,
    ) {
    }

    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        if ($argument->getType() !== PlageDates::class) {
            return [];
        }
        $attrs = $argument->getAttributes(PlageActive::class, ArgumentMetadata::IS_INSTANCEOF);
        if ($attrs === []) {
            return [];
        }

        $plage = $this->resoudre($request);
        if ($plage === null) {
            if ($argument->isNullable()) {
                return [null];
            }
            throw new DonneesInvalidesException(
                'Plage SOF manquante. Indiquez X-SOF-Date-Debut et X-SOF-Date-Fin (AAAA-MM-JJ).',
            );
        }

        return [$plage];
    }

    public function resoudre(Request $request): ?PlageDates
    {
        $debutBrut = $request->headers->get(self::HEADER_DEBUT)
            ?? $request->query->get('date_debut');
        $finBrut = $request->headers->get(self::HEADER_FIN)
            ?? $request->query->get('date_fin');

        $datesAbsentes = (!is_string($debutBrut) || trim($debutBrut) === '')
            && (!is_string($finBrut) || trim($finBrut) === '');

        if ($datesAbsentes) {
            $periode = $this->resoudrePeriodeSouple($request);
            if ($periode === null) {
                return null;
            }
            // Repli : mois de la période.
            $annee = $periode->getExercice()->getAnnee();
            $mois = $periode->getMois();
            $debut = new \DateTimeImmutable(sprintf('%04d-%02d-01', $annee, $mois));
            $fin = $periode->getDateSituation()
                ?? $debut->modify('last day of this month');

            return new PlageDates($debut, $fin, $periode);
        }

        if (!is_string($debutBrut) || !is_string($finBrut)
            || !preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($debutBrut))
            || !preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($finBrut))
        ) {
            throw new DonneesInvalidesException(
                'Dates invalides : X-SOF-Date-Debut et X-SOF-Date-Fin doivent être AAAA-MM-JJ.',
            );
        }

        $debut = new \DateTimeImmutable(trim($debutBrut));
        $fin = new \DateTimeImmutable(trim($finBrut));
        if ($debut > $fin) {
            throw new DonneesInvalidesException(sprintf(
                'Plage invalide : début (%s) après fin (%s).',
                $debut->format('Y-m-d'),
                $fin->format('Y-m-d'),
            ));
        }

        // Avec dates topbar : la période SROT = mois de la date de fin (Dev 2022, etc.).
        // Ne jamais garder l'exercice « courant » API (ex. 2026) qui écraserait la plage.
        $periode = $this->periodeRepository->trouver(
            (int) $fin->format('Y'),
            (int) $fin->format('n'),
        );

        return new PlageDates($debut, $fin, $periode);
    }

    /**
     * Comme {@see PeriodeActiveValueResolver::resoudre}, mais sans 500 si la clé
     * AAAA-MM n'existe pas encore en base (extraction en aperçu possible).
     */
    private function resoudrePeriodeSouple(Request $request): ?Periode
    {
        try {
            return $this->periodeResolver->resoudre($request);
        } catch (DonneesInvalidesException) {
            return null;
        }
    }
}
