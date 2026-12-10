<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Petrole\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Consolidation\LigneFlecheeRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Consolidation\MontantMensuelRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Periode\Repository\PeriodeRepository;
use App\Module\ServiceOperationsFinancieres\Entite\Import\IgOperation;
use App\Module\ServiceOperationsFinancieres\Entite\Import\LotImport;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\QualificationTransfert;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\CompteSuivi;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\LigneFlechee;
use App\Module\ServiceOperationsFinancieres\Enum\FamilleCompteExtraction;
use App\Module\ServiceOperationsFinancieres\Enum\FamilleCompteSuivi;
use App\Module\ServiceOperationsFinancieres\Enum\FormatImport;
use App\Module\ServiceOperationsFinancieres\Enum\Mois;
use App\Module\ServiceOperationsFinancieres\Enum\OrigineMontantMensuel;
use App\Module\ServiceOperationsFinancieres\Enum\StatutLotImport;
use App\Module\ServiceOperationsFinancieres\Enum\TypeRecetteTransfert;
use App\Module\ServiceOperationsFinancieres\Imports\Repository\IgOperationRepository;
use App\Module\ServiceOperationsFinancieres\Imports\Repository\LotImportRepository;
use App\Module\ServiceOperationsFinancieres\Recettes\Petrole\Repository\QualificationTransfertRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\CompteSuiviRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ComptesExtractionProvider;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\ComptesPetroleReferentiel;
use App\Module\ServiceOperationsFinancieres\Srot\Service\RdModelCumulService;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Consolidation pétrolière par type (ligne_flechee + montant_mensuel) — E-11.
 * Sources : qualifications 1812-201 + lots ig-petrole (comptes suivis).
 */
class ConsolidationPetroleService
{
    private const SOURCE = 'qualification_transfert';
    private const SOURCE_COMPTES = 'compte_suivi_petrole';

    /** @var list<TypeRecetteTransfert> */
    private const TYPES_AFFICHES = [
        TypeRecetteTransfert::IS,
        TypeRecetteTransfert::DIVIDENDES,
        TypeRecetteTransfert::RMP,
        TypeRecetteTransfert::RMP_GAZ,
        TypeRecetteTransfert::GAZ,
        TypeRecetteTransfert::REDEVANCE_SUP,
        TypeRecetteTransfert::PROFIT_OIL,
        TypeRecetteTransfert::DISCOUNT_BONI,
        TypeRecetteTransfert::PIPES,
    ];

    public function __construct(
        private readonly PeriodeRepository $periodeRepository,
        private readonly LotImportRepository $lotImportRepository,
        private readonly IgOperationRepository $igOperationRepository,
        private readonly QualificationTransfertRepository $qualificationRepository,
        private readonly LigneFlecheeRepository $ligneFlecheeRepository,
        private readonly MontantMensuelRepository $montantMensuelRepository,
        private readonly CompteSuiviRepository $compteSuiviRepository,
        private readonly ComptesExtractionProvider $comptesExtractionProvider,
        private readonly RdModelCumulService $rdModelCumulService,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function synthetiser(?int $periodeId = null): array
    {
        $periode = $this->resoudrePeriode($periodeId);
        if (!$periode instanceof Periode || $periode->getId() === null) {
            return [
                'periode' => null,
                'lignes' => [],
                'alertes' => [],
                'message' => 'Aucune période SROT.',
            ];
        }

        $annee = $periode->getExercice()->getAnnee();
        $mois = $periode->getMois();
        $montants = $this->montantMensuelRepository->listerParExercice($annee, OrigineMontantMensuel::AUTO);

        /** @var array<string, string> $parRubrique */
        $parRubrique = [];
        foreach ($montants as $m) {
            if ($m->getMois() !== $mois) {
                continue;
            }
            $parRubrique[$m->getRubriqueCode()] = bcadd(
                $parRubrique[$m->getRubriqueCode()] ?? '0.00',
                $m->getMontant(),
                2,
            );
        }

        $lignes = [];
        $total = '0.00';
        $vusCodes = [];
        foreach (self::TYPES_AFFICHES as $type) {
            $code = $type->rubriqueCode() ?? '';
            // RMP_GAZ et GAZ partagent 265 — n'afficher le montant qu'une fois.
            if ($code !== '' && isset($vusCodes[$code])) {
                $lignes[] = [
                    'type' => $type->value,
                    'type_libelle' => $type->libelle(),
                    'rubrique_code' => $code,
                    'montant' => '0.00',
                    'inclus_dans' => $vusCodes[$code],
                ];
                continue;
            }
            $montant = $this->sommeLignesType($periode->getId(), $type);
            if (0 === bccomp($montant, '0.00', 2) && $code !== '') {
                $montant = $parRubrique[$code] ?? '0.00';
            }
            if ($code !== '') {
                $vusCodes[$code] = $type->value;
            }
            $lignes[] = [
                'type' => $type->value,
                'type_libelle' => $type->libelle(),
                'rubrique_code' => $code,
                'montant' => $montant,
            ];
            $total = bcadd($total, $montant, 2);
        }

        return [
            'periode' => $this->serialiserPeriode($periode),
            'lignes' => $lignes,
            'total' => $total,
            'alertes' => $this->alertes($periode),
            'message' => null,
        ];
    }

    /**
     * Recalcule ligne_flechee + montant_mensuel AUTO depuis :
     *  - qualifications 1812-201 ;
     *  - lots ig-petrole (type depuis compte_suivi / libellé feuille).
     * Mois = mois de D_CPTA (E-11), pas le mois de la période.
     *
     * @return array<string, mixed>
     */
    public function recalculer(?int $periodeId = null): array
    {
        $periode = $this->resoudrePeriode($periodeId);
        if (!$periode instanceof Periode || $periode->getId() === null) {
            throw new DonneesInvalidesException('Aucune période SROT.');
        }

        $this->ligneFlecheeRepository->supprimerParPeriodeEtSource($periode->getId(), self::SOURCE);
        $this->ligneFlecheeRepository->supprimerParPeriodeEtSource($periode->getId(), self::SOURCE_COMPTES);
        $this->em->flush();

        $nb = 0;
        $nb += $this->flecherQualifications1812($periode);
        $nb += $this->flecherComptesSuivis($periode);

        $this->em->flush();
        $this->rdModelCumulService->recalculerAuto($periode->getExercice()->getAnnee());

        $synth = $this->synthetiser($periode->getId());
        $synth['nb_lignes_flechees'] = $nb;

        return $synth;
    }

    private function flecherQualifications1812(Periode $periode): int
    {
        $lot = $this->trouverLot1812201($periode->getId() ?? 0);
        if (!$lot instanceof LotImport || $lot->getId() === null) {
            return 0;
        }

        $ops = $this->igOperationRepository->listerParLot($lot->getId());
        $ids = array_values(array_filter(array_map(
            static fn (IgOperation $o): ?int => $o->getId(),
            $ops,
        )));
        $qualifs = $this->qualificationRepository->indexerParOperations($ids);
        $nb = 0;
        foreach ($ops as $op) {
            $id = $op->getId();
            if ($id === null) {
                continue;
            }
            $q = $qualifs[$id] ?? null;
            if (!$q instanceof QualificationTransfert || $q->isExclu()) {
                continue;
            }
            $type = $q->getTypeRecette();
            if (!$type->consolider()) {
                continue;
            }
            $code = $type->rubriqueCode();
            if ($code === null) {
                continue;
            }
            $this->em->persist(new LigneFlechee(
                self::SOURCE,
                (string) $id,
                $periode,
                $code,
                $this->moisOperation($op, $periode),
                $op->getMRegl() ?? '0.00',
            ));
            ++$nb;
        }

        return $nb;
    }

    private function flecherComptesSuivis(Periode $periode): int
    {
        $indexType = $this->indexTypeParCompteNature();
        $nb = 0;
        foreach ($this->listerLotsPetroleComptes($periode->getId() ?? 0) as $lot) {
            $compte = (string) ($lot->getParametres()['compte'] ?? '');
            $nature = isset($lot->getParametres()['nature'])
                ? (string) $lot->getParametres()['nature']
                : '';
            if ($compte === '1812-201') {
                continue; // déjà via qualifications
            }
            $type = $indexType[$compte.'|'.$nature]
                ?? $indexType[$compte.'|']
                ?? TypeRecetteTransfert::depuisLibelleCompte((string) ($lot->getParametres()['source_libelle'] ?? ''))
                ?? TypeRecetteTransfert::depuisLibelleCompte((string) ($lot->getParametres()['libelle'] ?? ''));
            if (!$type instanceof TypeRecetteTransfert || !$type->consolider()) {
                continue;
            }
            $code = $type->rubriqueCode();
            if ($code === null || $lot->getId() === null) {
                continue;
            }
            foreach ($this->igOperationRepository->listerParLot($lot->getId()) as $op) {
                $id = $op->getId();
                if ($id === null) {
                    continue;
                }
                // Filtre nature si le lot est multi-natures
                if ($nature !== '' && trim((string) $op->getCNat()) !== ''
                    && trim((string) $op->getCNat()) !== $nature
                    && (string) (int) $op->getCNat() !== $nature
                ) {
                    continue;
                }
                $this->em->persist(new LigneFlechee(
                    self::SOURCE_COMPTES,
                    (string) $id,
                    $periode,
                    $code,
                    $this->moisOperation($op, $periode),
                    $op->getMRegl() ?? '0.00',
                ));
                ++$nb;
            }
        }

        return $nb;
    }

    /**
     * @return array<string, TypeRecetteTransfert> clé compte|nature
     */
    private function indexTypeParCompteNature(): array
    {
        $out = [];
        $date = new \DateTimeImmutable();
        $extractions = $this->comptesExtractionProvider->actifs(FamilleCompteExtraction::PETROLE, $date);
        if ($extractions !== []) {
            foreach ($extractions as $c) {
                $type = TypeRecetteTransfert::tryFrom(strtoupper(trim((string) $c->getType())))
                    ?? TypeRecetteTransfert::depuisLibelleCompte((string) $c->getType())
                    ?? TypeRecetteTransfert::depuisLibelleCompte($c->getLibelle())
                    ?? ComptesPetroleReferentiel::typePourCompteNature($c->getCompte(), $c->getNature())
                    ?? ComptesPetroleReferentiel::typePourLibelle($c->getLibelle());
                if (!$type instanceof TypeRecetteTransfert) {
                    continue;
                }
                $out[$c->getCompte().'|'.($c->getNature() ?? '')] = $type;
            }

            return $out;
        }

        // Repli legacy : compte_suivi puis seed feuille.
        foreach ($this->compteSuiviRepository->listerParOrdre() as $c) {
            if (!$c instanceof CompteSuivi || $c->getFamille() !== FamilleCompteSuivi::PETROLE) {
                continue;
            }
            $type = TypeRecetteTransfert::depuisLibelleCompte($c->getType())
                ?? TypeRecetteTransfert::depuisLibelleCompte($c->getLibelle());
            if ($type instanceof TypeRecetteTransfert) {
                $out[$c->getCompte().'|'.$c->getNature()] = $type;
            }
        }
        foreach (ComptesPetroleReferentiel::couplesAutresComptes() as $def) {
            $type = ComptesPetroleReferentiel::typePourLibelle($def['libelle']);
            if (!$type instanceof TypeRecetteTransfert) {
                continue;
            }
            $nat = $def['nature'] ?? '';
            $out[$def['compte'].'|'.$nat] = $type;
        }

        return $out;
    }

    /**
     * @return list<LotImport>
     */
    private function listerLotsPetroleComptes(int $periodeId): array
    {
        /** @var list<LotImport> $candidats */
        $candidats = $this->lotImportRepository->createQueryBuilder('l')
            ->andWhere('l.periode = :pid')
            ->andWhere('l.format = :format')
            ->andWhere('l.statut = :actif')
            ->setParameter('pid', $periodeId)
            ->setParameter('format', FormatImport::F1)
            ->setParameter('actif', StatutLotImport::ACTIF)
            ->orderBy('l.importeLe', 'DESC')
            ->getQuery()
            ->getResult();

        $out = [];
        foreach ($candidats as $lot) {
            $src = (string) ($lot->getParametres()['source'] ?? '');
            if ($src === 'ig-petrole' || str_starts_with($src, 'ig-petrole')) {
                $out[] = $lot;
            }
        }

        return $out;
    }

    private function moisOperation(IgOperation $op, Periode $periode): int
    {
        $d = $op->getDCpta();
        if ($d instanceof \DateTimeInterface) {
            $m = (int) $d->format('n');
            if ($m >= 1 && $m <= 12) {
                return $m;
            }
        }

        return $periode->getMois();
    }

    private function sommeLignesType(int $periodeId, TypeRecetteTransfert $type): string
    {
        $code = $type->rubriqueCode() ?? '';
        if ($code === '') {
            return '0.00';
        }
        $lignes = $this->ligneFlecheeRepository->createQueryBuilder('f')
            ->andWhere('f.periode = :pid')
            ->andWhere('f.sourceTable IN (:sources)')
            ->andWhere('f.rubriqueCode = :code')
            ->setParameter('pid', $periodeId)
            ->setParameter('sources', [self::SOURCE, self::SOURCE_COMPTES])
            ->setParameter('code', $code)
            ->getQuery()
            ->getResult();

        // Affinage : pour 1812 on a le type via qualification ; pour comptes la rubrique suffit.
        // Somme sur les ligne_flechee de la période (FK), sans refiltrer le mois D_CPTA —
        // sinon un import période N avec D_CPTA voisin restait à 0 à l'écran.
        $total = '0.00';
        foreach ($lignes as $l) {
            if (!$l instanceof LigneFlechee) {
                continue;
            }
            $total = bcadd($total, $l->getMontant(), 2);
        }

        // Ventilation GAZ vs RMP_GAZ : si même code, on ne double pas dans synthetiser (vusCodes).
        return $total;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function alertes(Periode $periode): array
    {
        $lot = $this->trouverLot1812201($periode->getId() ?? 0);
        if (!$lot instanceof LotImport || $lot->getId() === null) {
            return [];
        }
        $ops = $this->igOperationRepository->listerParLot($lot->getId());
        $ids = array_values(array_filter(array_map(
            static fn (IgOperation $o): ?int => $o->getId(),
            $ops,
        )));
        $qualifs = $this->qualificationRepository->indexerParOperations($ids);

        $alertes = [];
        $vus = [];
        foreach ($ops as $op) {
            $id = $op->getId();
            if ($id === null) {
                continue;
            }
            $q = $qualifs[$id] ?? null;
            if ($q?->isExclu()) {
                continue;
            }
            $type = $q?->getTypeRecette() ?? TypeRecetteTransfert::NON_QUALIFIE;
            $cle = ($op->getNMattir() ?? '').'|'.($op->getMRegl() ?? '').'|'.($op->getDCpta()?->format('Y-m-d') ?? '');
            if (isset($vus[$cle]) && $type->consolider()) {
                $alertes[] = [
                    'titre' => 'Doublon détecté',
                    'detail' => sprintf(
                        '%s · %s · %s FCFA le %s',
                        $type->libelle(),
                        $op->getLTiers() ?? $op->getNMattir() ?? '—',
                        $op->getMRegl() ?? '0',
                        $op->getDCpta()?->format('d/m/Y') ?? '—',
                    ),
                    'ig_operation_id' => $id,
                    'exclu' => false,
                ];
            }
            $vus[$cle] = true;

            if ($type->consolider() && !($q?->isVerifieBgfi() ?? false)) {
                $alertes[] = [
                    'titre' => 'Sans justificatif BEAC ni BGFI',
                    'detail' => sprintf(
                        '%s · %s · %s FCFA le %s',
                        $type->libelle(),
                        $op->getLTiers() ?? $op->getNMattir() ?? '—',
                        $op->getMRegl() ?? '0',
                        $op->getDCpta()?->format('d/m/Y') ?? '—',
                    ),
                    'ig_operation_id' => $id,
                    'exclu' => false,
                ];
            }
        }

        return array_slice($alertes, 0, 20);
    }

    private function trouverLot1812201(int $periodeId): ?LotImport
    {
        /** @var list<LotImport> $candidats */
        $candidats = $this->lotImportRepository->createQueryBuilder('l')
            ->andWhere('l.periode = :pid')
            ->andWhere('l.format = :format')
            ->andWhere('l.statut = :actif')
            ->setParameter('pid', $periodeId)
            ->setParameter('format', FormatImport::F1)
            ->setParameter('actif', StatutLotImport::ACTIF)
            ->orderBy('l.importeLe', 'DESC')
            ->getQuery()
            ->getResult();

        foreach ($candidats as $lot) {
            $p = $lot->getParametres();
            if (($p['compte'] ?? null) === '1812-201'
                && (($p['etape'] ?? null) === 'ig_operation' || ($p['source'] ?? null) === 'ig-petrole')
            ) {
                return $lot;
            }
        }

        return null;
    }

    private function resoudrePeriode(?int $periodeId): ?Periode
    {
        if ($periodeId !== null) {
            $p = $this->periodeRepository->find($periodeId);

            return $p instanceof Periode ? $p : null;
        }

        /** @var list<Periode> $periodes */
        $periodes = $this->periodeRepository->createQueryBuilder('p')
            ->leftJoin('p.exercice', 'e')->addSelect('e')
            ->orderBy('e.annee', 'DESC')
            ->addOrderBy('p.mois', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getResult();

        return ($periodes[0] ?? null) instanceof Periode ? $periodes[0] : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function serialiserPeriode(Periode $p): array
    {
        $mois = Mois::tryFrom($p->getMois());

        return [
            'id' => $p->getId(),
            'exercice_annee' => $p->getExercice()->getAnnee(),
            'mois' => $p->getMois(),
            'mois_libelle' => $mois?->libelle(),
            'date_situation' => $p->getDateSituation()?->format('Y-m-d'),
        ];
    }
}
