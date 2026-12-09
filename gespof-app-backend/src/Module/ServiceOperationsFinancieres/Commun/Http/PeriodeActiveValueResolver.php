<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Http;

use App\Module\ServiceOperationsFinancieres\Commun\Http\Attribute\PeriodeActive;
use App\Module\ServiceOperationsFinancieres\Commun\Periode\Repository\PeriodeRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Periode\Service\PeriodeService;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Shared\Exception\DonneesInvalidesException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

/**
 * Résolveur unique de la période active du cycle mensuel SOF (lot 5).
 */
final class PeriodeActiveValueResolver implements ValueResolverInterface
{
    public const HEADER = 'X-SOF-Periode';

    public function __construct(
        private readonly PeriodeRepository $periodeRepository,
        private readonly PeriodeService $periodeService,
    ) {
    }

    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        if ($argument->getType() !== Periode::class) {
            return [];
        }
        $attrs = $argument->getAttributes(PeriodeActive::class, ArgumentMetadata::IS_INSTANCEOF);
        if ($attrs === []) {
            return [];
        }

        $periode = $this->resoudre($request);
        if ($periode === null) {
            if ($argument->isNullable()) {
                return [null];
            }
            throw new DonneesInvalidesException(
                'Aucune période SOF active. Indiquez X-SOF-Periode (AAAA-MM) ou le paramètre periode.',
            );
        }

        return [$periode];
    }

    public function resoudre(Request $request): ?Periode
    {
        $cle = $request->headers->get(self::HEADER)
            ?? $request->query->get('periode')
            ?? $request->request->get('periode');

        if (\is_string($cle) && preg_match('/^(\d{4})-(\d{1,2})$/', trim($cle), $m) === 1) {
            $periode = $this->periodeRepository->trouver((int) $m[1], (int) $m[2]);
            if ($periode instanceof Periode) {
                return $periode;
            }
            throw new DonneesInvalidesException(sprintf('Période %s introuvable.', trim($cle)));
        }

        $periodeId = $request->query->get('periode_id')
            ?? $request->request->get('periode_id');
        if ($periodeId !== null && $periodeId !== '' && is_numeric($periodeId)) {
            $periode = $this->periodeRepository->find((int) $periodeId);
            if ($periode instanceof Periode) {
                return $periode;
            }
            throw new DonneesInvalidesException(sprintf('Période id=%s introuvable.', $periodeId));
        }

        $courante = $this->periodeService->periodeCourante();
        $id = $courante['periode_id'] ?? null;
        if ($id !== null) {
            $periode = $this->periodeRepository->find((int) $id);
            if ($periode instanceof Periode) {
                return $periode;
            }
        }

        return null;
    }
}
