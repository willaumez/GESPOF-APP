<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Oracle\LectureOracleException;
use App\Module\ServiceOperationsFinancieres\Commun\Page\Service\SynchronisationAutomatiquePageService as Synchronisation;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Recettes\Correspondants\TraitementCorrespondantsRepository;
use App\Module\ServiceOperationsFinancieres\Recettes\Correspondants\TraitementCorrespondantsService;
use App\Module\ServiceOperationsFinancieres\Recettes\Douanes\TraitementDouaneRepository;
use App\Module\ServiceOperationsFinancieres\Recettes\Douanes\TraitementDouaneService;
use App\Module\ServiceOperationsFinancieres\Recettes\Fiscales\TraitementFiscalRepository;
use App\Module\ServiceOperationsFinancieres\Recettes\Fiscales\TraitementFiscalService;
use App\Module\ServiceOperationsFinancieres\Recettes\Petrole\TraitementPetroleRepository;
use App\Module\ServiceOperationsFinancieres\Recettes\Petrole\TraitementPetroleService;
use App\Module\ServiceOperationsFinancieres\Recettes\Tva\TraitementTvaRepository;
use App\Module\ServiceOperationsFinancieres\Recettes\Tva\TraitementTvaService;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\ExecutionCorrespondant;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\ExecutionTva;
use App\Shared\Exception\DonneesInvalidesException;

/**
 * Extraction des « Traitement du mois » en arrière-plan, écrite dans PostgreSQL : la première, puis
 * une relance à chaque cycle, comme le bouton « Relancer ». Les décisions de l'utilisateur sont
 * conservées, et une période clôturée n'est plus relue.
 */
final class PrechargeurTraitementsMois
{
    public const DOUANES = 'traitement-douanes';
    public const PETROLE = 'traitement-petrole';
    public const FISCAL = 'traitement-fiscal';
    public const TVA = 'traitement-tva';
    public const CORRESPONDANTS = 'traitement-correspondants';

    /** @var list<string> */
    public const CIBLES = [self::DOUANES, self::PETROLE, self::FISCAL, self::TVA, self::CORRESPONDANTS];

    public function __construct(
        private readonly TraitementDouaneService $douanes,
        private readonly TraitementDouaneRepository $douanesRepository,
        private readonly TraitementPetroleService $petrole,
        private readonly TraitementPetroleRepository $petroleRepository,
        private readonly TraitementFiscalService $fiscal,
        private readonly TraitementFiscalRepository $fiscalRepository,
        private readonly TraitementTvaService $tva,
        private readonly TraitementTvaRepository $tvaRepository,
        private readonly TraitementCorrespondantsService $correspondants,
        private readonly TraitementCorrespondantsRepository $correspondantsRepository,
    ) {
    }

    /**
     * @return array{statut: string, message: string}
     */
    public function precharger(string $cible, PlageDates $plage): array
    {
        $execution = match ($cible) {
            self::DOUANES => $this->douanesRepository->trouverExecution($plage->debut, $plage->fin),
            self::PETROLE => $this->petroleRepository->trouverExecution($plage->debut, $plage->fin),
            self::FISCAL => $this->fiscalRepository->trouverExecution($plage->debut, $plage->fin),
            self::TVA => $this->tvaRepository->trouverExecution((int) $plage->fin->format('Y')),
            self::CORRESPONDANTS => $this->correspondantsRepository->trouverExecution((int) $plage->fin->format('Y')),
            default => throw new DonneesInvalidesException(sprintf('Traitement du mois inconnu : %s', $cible)),
        };
        $mois = (int) $plage->fin->format('n');
        $cloture = match (true) {
            $execution instanceof ExecutionTva, $execution instanceof ExecutionCorrespondant => $mois <= $execution->getMoisCloture(),
            $execution !== null => $execution->estCloturee(),
            default => false,
        };
        if ($cloture) {
            return ['statut' => Synchronisation::A_JOUR, 'message' => sprintf('Clôturé le %s : n’est plus relu.', $execution?->getClotureLe()?->format('d/m/Y') ?? '—')];
        }
        $relance = $execution !== null && ($cible !== self::CORRESPONDANTS || $this->correspondants->moisDejaLu($plage));

        try {
            $resultat = match ($cible) {
                self::DOUANES => $this->douanes->extraire($plage),
                self::PETROLE => $this->petrole->extraire($plage),
                self::FISCAL => $this->fiscal->extraire($plage),
                self::TVA => $this->tva->extraire($plage),
                self::CORRESPONDANTS => $this->correspondants->extraire($plage),
            };
        } catch (LectureOracleException $e) {
            throw $e;
        } catch (DonneesInvalidesException $e) {
            // Référentiel vide, plage qui recoupe une autre extraction… : à régler par l'utilisateur.
            return ['statut' => Synchronisation::SAUTE, 'message' => $e->getMessage()];
        }
        $nombre = $resultat['extraction']['operations'] ?? $resultat['extraction']['mandats'] ?? null;

        return [
            'statut' => Synchronisation::ENREGISTRE,
            'message' => ($nombre !== null ? sprintf('%s ligne(s) enregistrée(s).', number_format((int) $nombre, 0, ',', ' ')) : 'Extraction enregistrée.')
                .($relance ? ' Relu, décisions conservées.' : ''),
        ];
    }
}
