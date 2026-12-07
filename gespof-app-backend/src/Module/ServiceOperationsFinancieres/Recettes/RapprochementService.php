<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes;

use App\Module\ServiceOperationsFinancieres\Commun\Oracle\OracleLectureDirecteService;
use App\Module\ServiceOperationsFinancieres\Commun\Periode\Repository\PeriodeRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Entite\Import\IgOperation;
use App\Module\ServiceOperationsFinancieres\Entite\Import\LotImport;
use App\Module\ServiceOperationsFinancieres\Entite\Import\MontantSaisiCompte;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\CompteDouane;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\QualificationTransfert;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\Rapprochement;
use App\Module\ServiceOperationsFinancieres\Enum\DomaineRapprochement;
use App\Module\ServiceOperationsFinancieres\Enum\FormatImport;
use App\Module\ServiceOperationsFinancieres\Enum\SensMontantCompte;
use App\Module\ServiceOperationsFinancieres\Enum\StatutLotImport;
use App\Module\ServiceOperationsFinancieres\Enum\TypeCompteDouane;
use App\Module\ServiceOperationsFinancieres\Enum\TypeRecetteTransfert;
use App\Module\ServiceOperationsFinancieres\Imports\Repository\IgOperationRepository;
use App\Module\ServiceOperationsFinancieres\Imports\Repository\LotImportRepository;
use App\Module\ServiceOperationsFinancieres\Imports\Repository\MontantSaisiCompteRepository;
use App\Module\ServiceOperationsFinancieres\Recettes\Douanes\CompteDouaneRepository;
use App\Module\ServiceOperationsFinancieres\Recettes\Douanes\RecettesDouanieresService;
use App\Module\ServiceOperationsFinancieres\Recettes\Petrole\Repository\QualificationTransfertRepository;
use App\Shared\Entite\Utilisateur;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Rapprochement DOMF / DRPHP (Recettes › Pétrolières / Douanières).
 */
class RapprochementService
{
    /** Types affichés côté pétrole (maquette pet-rapprochement). */
    private const TYPES_PETROLE = [
        TypeRecetteTransfert::IS,
        TypeRecetteTransfert::DIVIDENDES,
        TypeRecetteTransfert::RMP,
        TypeRecetteTransfert::REDEVANCE_SUP,
        TypeRecetteTransfert::PROFIT_OIL,
        TypeRecetteTransfert::DISCOUNT_BONI,
    ];

    private const SOURCE_DOUANE = 'ig-douanes';
    private const COMPTE_RUSID = '4663-218';

    /** Libellés de groupe maquette dou-mois. */
    private const GROUPES_LIBELLES = [
        'DOUANE_A_CREDIT' => 'À crédit',
        'DOUANE_AU_COMPTANT' => 'Au comptant',
        'DOUANE_MANUELLE' => 'Manuelle',
        'RUSID' => 'RUSID',
        'COMPTE_DE_TRANSFERT' => 'Compte de transfert',
    ];

    public function __construct(
        private readonly PeriodeRepository $periodeRepository,
        private readonly LotImportRepository $lotImportRepository,
        private readonly IgOperationRepository $igOperationRepository,
        private readonly QualificationTransfertRepository $qualificationRepository,
        private readonly MontantSaisiCompteRepository $montantSaisiCompteRepository,
        private readonly RapprochementRepository $rapprochementRepository,
        private readonly CompteDouaneRepository $compteDouaneRepository,
        private readonly RecettesDouanieresService $recettesDouanieresService,
        private readonly OracleLectureDirecteService $oracleLecture,
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function listerPetrole(?int $periodeId = null): array
    {
        return $this->lister(DomaineRapprochement::PETROLE, $periodeId);
    }

    /**
     * @return array<string, mixed>
     */
    public function listerDouane(
        ?int $periodeId = null,
        ?PlageDates $plage = null,
        bool $rafraichirDomf = false,
    ): array {
        $base = $this->lister(DomaineRapprochement::DOUANE, $periodeId, $plage, $rafraichirDomf);
        /** @var array<string, array<string, mixed>> $parCle */
        $parCle = [];
        foreach ($base['lignes'] as $ligne) {
            if (\is_array($ligne) && isset($ligne['cle'])) {
                $parCle[(string) $ligne['cle']] = $ligne;
            }
        }
        $groupes = [];
        foreach ($this->groupesDouaneReferentiel() as $groupeLibelle => $comptes) {
            $lignes = [];
            foreach (array_keys($comptes) as $cle) {
                if (isset($parCle[$cle])) {
                    $lignes[] = $parCle[$cle];
                }
            }
            if ($lignes === []) {
                continue;
            }
            $groupes[] = [
                'libelle' => $groupeLibelle,
                'lignes' => $lignes,
            ];
        }
        $base['groupes'] = $groupes;

        return $base;
    }

    /**
     * @return array<string, mixed>
     */
    public function lister(
        DomaineRapprochement $domaine,
        ?int $periodeId = null,
        ?PlageDates $plage = null,
        bool $rafraichirDomf = false,
    ): array {
        $periode = $plage?->periode ?? $this->resoudrePeriode($periodeId);
        if (!$periode instanceof Periode || $periode->getId() === null) {
            return [
                'periode' => null,
                'domaine' => $domaine->value,
                'lignes' => [],
                'ecart_total' => '0.00',
                'ecarts_commentes' => true,
                'valide' => false,
                'mode' => 'enregistre',
                'message' => 'Aucune période SROT.',
            ];
        }

        $prefererApercu = $plage instanceof PlageDates
            && !$plage->estPlageMoisEnregistrable(
                \App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support\PeriodeParDefaut::MOIS,
            );

        $cles = $this->clesDomaine($domaine);

        /** @var array<string, Rapprochement> $existants */
        $existants = [];
        foreach ($this->rapprochementRepository->listerParPeriodeDomaine($periode->getId(), $domaine) as $r) {
            $existants[$r->getCle()] = $r;
        }

        // GET : sof_rapprochement en direct. Actualiser (rafraichir) : maj DOMF depuis snapshot puis flush.
        $domfParCle = $domaine === DomaineRapprochement::PETROLE
            ? $this->montantsDomf($domaine, $periode->getId(), $plage, $prefererApercu, false)
            : ($rafraichirDomf
                ? $this->montantsDomfDepuisSnapshotOracle($periode->getId(), $plage)
                : []);

        return $this->assemblerLignesRapprochement(
            $domaine,
            $periode,
            $cles,
            $existants,
            $domfParCle,
            $prefererApercu,
            $plage,
            persister: true,
            appliquerDomf: $rafraichirDomf,
        );
    }

    /**
     * Aperçu douanes après extract Oracle — sans écriture sof_rapprochement (validation manuelle).
     *
     * @return array<string, mixed>
     */
    public function apercuDouaneDepuisSnapshot(?int $periodeId = null, ?PlageDates $plage = null): array
    {
        $domaine = DomaineRapprochement::DOUANE;
        $periode = $plage?->periode ?? $this->resoudrePeriode($periodeId);
        if (!$periode instanceof Periode || $periode->getId() === null) {
            return [
                'periode' => null,
                'domaine' => $domaine->value,
                'lignes' => [],
                'ecart_total' => '0.00',
                'ecarts_commentes' => true,
                'valide' => false,
                'mode' => 'apercu',
                'message' => 'Aucune période SROT.',
            ];
        }

        $prefererApercu = $plage instanceof PlageDates
            && !$plage->estPlageMoisEnregistrable(
                \App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support\PeriodeParDefaut::MOIS,
            );

        $cles = $this->clesDomaine($domaine);
        /** @var array<string, Rapprochement> $existants */
        $existants = [];
        foreach ($this->rapprochementRepository->listerParPeriodeDomaine($periode->getId(), $domaine) as $r) {
            $existants[$r->getCle()] = $r;
        }

        $domfParCle = $this->montantsDomfDepuisSnapshotOracle($periode->getId(), $plage);

        return $this->assemblerLignesRapprochement(
            $domaine,
            $periode,
            $cles,
            $existants,
            $domfParCle,
            $prefererApercu,
            $plage,
            persister: false,
            appliquerDomf: true,
        );
    }

    /**
     * @param array<string, string>              $cles
     * @param array<string, Rapprochement>       $existants
     * @param array<string, string>              $domfParCle
     *
     * @return array<string, mixed>
     */
    private function assemblerLignesRapprochement(
        DomaineRapprochement $domaine,
        Periode $periode,
        array $cles,
        array $existants,
        array $domfParCle,
        bool $prefererApercu,
        ?PlageDates $plage,
        bool $persister,
        bool $appliquerDomf,
    ): array {
        $lignes = [];
        $ecartTotal = '0.00';
        $ecartsCommentes = true;
        $valide = true;

        foreach ($cles as $cle => $libelle) {
            $row = $existants[$cle] ?? null;
            if ($persister) {
                if (!$row instanceof Rapprochement) {
                    $domf = $domfParCle[$cle] ?? '0.00';
                    $row = new Rapprochement($periode, $domaine, $cle, $domf, '0.00');
                    $this->em->persist($row);
                    $existants[$cle] = $row;
                } elseif ($appliquerDomf && isset($domfParCle[$cle])) {
                    $row->setMontantDomf($domfParCle[$cle]);
                }

                $ecart = $row->ecart();
                $ecartTotal = bcadd($ecartTotal, $ecart, 2);
                if (bccomp($ecart, '0.00', 2) !== 0 && ($row->getCommentaire() === null || $row->getCommentaire() === '')) {
                    $ecartsCommentes = false;
                }
                if (!$row->estValide()) {
                    $valide = false;
                }

                $lignes[] = $this->serialiserLigne($row, $libelle);
                continue;
            }

            // Aperçu mémoire : DOMF snapshot + externe / commentaire déjà en base.
            $domf = $appliquerDomf && isset($domfParCle[$cle])
                ? $domfParCle[$cle]
                : ($row instanceof Rapprochement ? $row->getMontantDomf() : '0.00');
            $externe = $row instanceof Rapprochement ? $row->getMontantExterne() : '0.00';
            $commentaire = $row instanceof Rapprochement ? $row->getCommentaire() : null;
            $ecart = bcsub($domf, $externe, 2);
            $ecartTotal = bcadd($ecartTotal, $ecart, 2);
            if (bccomp($ecart, '0.00', 2) !== 0 && ($commentaire === null || $commentaire === '')) {
                $ecartsCommentes = false;
            }
            $estValide = $row instanceof Rapprochement ? $row->estValide() : false;
            if (!$estValide) {
                $valide = false;
            }

            $lignes[] = [
                'cle' => $cle,
                'libelle' => $libelle,
                'montant_domf' => $domf,
                'montant_externe' => $externe,
                'ecart' => $ecart,
                'commentaire' => $commentaire,
                'valide' => $estValide,
                'apercu' => true,
            ];
        }

        if ($persister) {
            $this->em->flush();
        }

        return [
            'periode' => $this->serialiserPeriode($periode),
            'domaine' => $domaine->value,
            'lignes' => $lignes,
            'ecart_total' => $ecartTotal,
            'ecarts_commentes' => $ecartsCommentes,
            'valide' => $valide && $ecartsCommentes,
            'mode' => $persister ? ($prefererApercu ? 'apercu' : 'enregistre') : 'apercu',
            'plage' => $plage instanceof PlageDates
                ? ['debut' => $plage->debutIso(), 'fin' => $plage->finIso()]
                : null,
            'message' => $persister ? null : 'Aperçu — validez pour enregistrer les montants DOMF.',
        ];
    }

    /**
     * @param array{cle?: string, montant_externe?: string|float|int, commentaire?: string|null} $donnees
     *
     * @return array<string, mixed>
     */
    public function enregistrerLigne(
        DomaineRapprochement $domaine,
        int $periodeId,
        array $donnees,
    ): array {
        $periode = $this->periodeRepository->find($periodeId);
        if (!$periode instanceof Periode || $periode->getId() === null) {
            throw new DonneesInvalidesException('Période introuvable.');
        }

        $cle = trim((string) ($donnees['cle'] ?? ''));
        $cles = $this->clesDomaine($domaine);
        if ($cle === '' || !isset($cles[$cle])) {
            throw new DonneesInvalidesException('Clé de rapprochement invalide.');
        }

        $row = $this->rapprochementRepository->trouver($periodeId, $domaine, $cle);
        if (!$row instanceof Rapprochement) {
            $domf = '0.00';
            if ($domaine === DomaineRapprochement::PETROLE) {
                $domf = $this->montantsDomf($domaine, $periodeId)[$cle] ?? '0.00';
            }
            $row = new Rapprochement($periode, $domaine, $cle, $domf, '0.00');
            $this->em->persist($row);
        }

        if (array_key_exists('montant_externe', $donnees)) {
            $row->setMontantExterne($this->normaliserMontant($donnees['montant_externe']));
            $row->invalider();
        }
        if (array_key_exists('commentaire', $donnees)) {
            $c = $donnees['commentaire'];
            $row->setCommentaire($c === null ? null : (string) $c);
            $row->invalider();
        }

        $this->em->flush();

        return $this->serialiserLigne($row, $cles[$cle]);
    }

    /**
     * @return array<string, mixed>
     */
    public function valider(DomaineRapprochement $domaine, ?int $periodeId = null, ?PlageDates $plage = null): array
    {
        $etat = $this->lister($domaine, $periodeId, $plage);
        if (($etat['periode']['id'] ?? null) === null) {
            throw new DonneesInvalidesException('Aucune période SROT.');
        }
        if (($etat['mode'] ?? 'enregistre') === 'apercu') {
            throw new DonneesInvalidesException(
                'Validation refusée : la page est en aperçu (plage partielle). Ajustez la topbar au 1er du mois.',
            );
        }
        if (!($etat['ecarts_commentes'] ?? false)) {
            throw new DonneesInvalidesException(
                'Commentez d\'abord tous les écarts non nuls avant de valider.',
            );
        }

        $periode = $this->periodeRepository->find((int) $etat['periode']['id']);
        if (!$periode instanceof Periode || $periode->getId() === null) {
            throw new DonneesInvalidesException('Période introuvable.');
        }

        $user = $this->security->getUser();
        $par = $user instanceof Utilisateur
            ? ($user->getUserIdentifier() ?: 'chef')
            : 'chef';

        foreach ($this->rapprochementRepository->listerParPeriodeDomaine($periode->getId(), $domaine) as $row) {
            $row->valider($par);
        }
        $this->em->flush();

        return $this->lister($domaine, $periode->getId());
    }

    /**
     * @return array<string, string> cle => libelle
     */
    private function clesDomaine(DomaineRapprochement $domaine): array
    {
        if ($domaine === DomaineRapprochement::PETROLE) {
            $out = [];
            foreach (self::TYPES_PETROLE as $t) {
                $out[$t->value] = $t->libelle();
            }

            return $out;
        }

        $out = [];
        foreach ($this->groupesDouaneReferentiel() as $comptes) {
            foreach ($comptes as $cle => $libelle) {
                $out[$cle] = $libelle;
            }
        }

        return $out;
    }

    /**
     * Tous les comptes douanes actifs du référentiel, groupés (ordre TypeCompteDouane).
     *
     * @return array<string, array<string, string>> groupeLibelle => [compte => libellé]
     */
    private function groupesDouaneReferentiel(): array
    {
        /** @var array<string, list<CompteDouane>> $parType */
        $parType = [];
        foreach ($this->compteDouaneRepository->listerTous() as $c) {
            if (!$c->isActif()) {
                continue;
            }
            $parType[$c->getType()->value][] = $c;
        }

        $out = [];
        foreach (TypeCompteDouane::cases() as $type) {
            $liste = $parType[$type->value] ?? [];
            if ($liste === []) {
                continue;
            }
            usort(
                $liste,
                static fn (CompteDouane $a, CompteDouane $b): int => strcmp($a->getCompte(), $b->getCompte()),
            );
            $groupe = self::GROUPES_LIBELLES[$type->value] ?? $type->libelle();
            $comptes = [];
            foreach ($liste as $c) {
                $comptes[$c->getCompte()] = $c->getLibelleCompte();
            }
            $out[$groupe] = $comptes;
        }

        return $out;
    }

    /**
     * @return array<string, string>
     */
    private function montantsDomf(
        DomaineRapprochement $domaine,
        int $periodeId,
        ?PlageDates $plage = null,
        bool $prefererApercu = false,
    ): array {
        unset($plage, $prefererApercu);
        if ($domaine !== DomaineRapprochement::PETROLE) {
            return [];
        }

        $out = [];
        foreach (self::TYPES_PETROLE as $type) {
            $out[$type->value] = $this->sommeLignesType($periodeId, $type);
        }

        return $out;
    }

    /**
     * Après Actualiser : lit sof_oracle_snapshot (copie Oracle), pas sof_rapprochement.
     *
     * @return array<string, string>
     */
    private function montantsDomfDepuisSnapshotOracle(int $periodeId, ?PlageDates $plage): array
    {
        $debut = $plage?->debut;
        $fin = $plage?->fin;
        if (!$debut instanceof \DateTimeImmutable || !$fin instanceof \DateTimeImmutable) {
            $periode = $this->periodeRepository->find($periodeId);
            if ($periode instanceof Periode) {
                $annee = $periode->getExercice()->getAnnee();
                $debut = new \DateTimeImmutable(sprintf('%d-%02d-01', $annee, $periode->getMois()));
                $fin = $debut->modify('last day of this month');
            }
        }

        $parCompte = [];
        if ($debut instanceof \DateTimeImmutable && $fin instanceof \DateTimeImmutable) {
            $plageMois = new PlageDates($debut, $fin, $plage?->periode);
            try {
                $douanes = $this->oracleLecture->lireToutes('ig-douanes', $plageMois, false);
                $rusid = $this->oracleLecture->lireToutes('ig-rusid', $plageMois, false);
                $parCompte = $this->agregerMontantsSnapshot(
                    array_merge($douanes['lignes'] ?? [], $rusid['lignes'] ?? []),
                );
            } catch (\Throwable) {
                $parCompte = [];
            }
        }

        $out = [];
        foreach (array_keys($this->clesDomaine(DomaineRapprochement::DOUANE)) as $compte) {
            $out[$compte] = $parCompte[$compte] ?? '0.00';
        }

        return $out;
    }

    /**
     * @param list<array<string, mixed>> $lignes
     *
     * @return array<string, string>
     */
    private function agregerMontantsSnapshot(array $lignes): array
    {
        $out = [];
        foreach ($lignes as $op) {
            $compte = (string) ($op['_compte'] ?? $op['compte'] ?? '');
            if ($compte === '') {
                continue;
            }
            $mt = (string) ($op['m_regl'] ?? $op['m_oper'] ?? '0');
            $out[$compte] = bcadd($out[$compte] ?? '0.00', $mt, 2);
        }

        return $out;
    }

    private function montantRusid(int $periodeId, ?PlageDates $plage, bool $prefererApercu): string
    {
        if ($prefererApercu && $plage instanceof PlageDates) {
            $lot = $this->trouverLotRusid($periodeId, $plage, true);
            if ($lot instanceof LotImport) {
                return $lot->getMontantTotal() ?? '0.00';
            }
        }

        $row = $this->montantSaisiCompteRepository->trouver(
            $periodeId,
            self::COMPTE_RUSID,
            SensMontantCompte::RECETTE,
        );

        return $row instanceof MontantSaisiCompte ? $row->getMontant() : '0.00';
    }

    private function trouverLotRusid(int $periodeId, PlageDates $plage, bool $apercu): ?LotImport
    {
        foreach ($this->lotImportRepository->listerActifsParPeriode($periodeId) as $lot) {
            $p = $lot->getParametres();
            if (($p['source'] ?? null) !== self::SOURCE_DOUANE) {
                continue;
            }
            if (($p['compte'] ?? null) !== self::COMPTE_RUSID) {
                continue;
            }
            if ((bool) ($p['apercu'] ?? false) !== $apercu) {
                continue;
            }
            if (($p['date_debut'] ?? $p['plage_debut'] ?? null) !== $plage->debutIso()
                || ($p['date_fin'] ?? $p['plage_fin'] ?? null) !== $plage->finIso()
            ) {
                continue;
            }

            return $lot;
        }

        return null;
    }

    private function trouverLotDouaneCompte(
        int $periodeId,
        string $compte,
        ?PlageDates $plage = null,
        bool $prefererApercu = false,
    ): ?LotImport {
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

        $debut = $plage?->debutIso();
        $fin = $plage?->finIso();

        foreach ($candidats as $lot) {
            $p = $lot->getParametres();
            if (($p['source'] ?? null) !== self::SOURCE_DOUANE
                || ($p['etape'] ?? null) !== 'ig_operation'
                || ($p['compte'] ?? null) !== $compte
            ) {
                continue;
            }
            $estApercu = (bool) ($p['apercu'] ?? false);
            if ($prefererApercu) {
                if (!$estApercu) {
                    continue;
                }
                if ($debut !== null && ($p['date_debut'] ?? $p['plage_debut'] ?? null) !== $debut) {
                    continue;
                }
                if ($fin !== null && ($p['date_fin'] ?? $p['plage_fin'] ?? null) !== $fin) {
                    continue;
                }

                return $lot;
            }
            if ($estApercu) {
                continue;
            }
            if ($debut !== null && $fin !== null
                && isset($p['date_debut'], $p['date_fin'])
                && (($p['date_debut'] !== $debut) || ($p['date_fin'] !== $fin))
            ) {
                // Garde le lot si aucune correspondance exacte plus bas.
                continue;
            }

            return $lot;
        }

        // Repli : dernier lot enregistré sans filtre de dates (période figée).
        if (!$prefererApercu) {
            foreach ($candidats as $lot) {
                $p = $lot->getParametres();
                if (($p['source'] ?? null) === self::SOURCE_DOUANE
                    && ($p['etape'] ?? null) === 'ig_operation'
                    && ($p['compte'] ?? null) === $compte
                    && !($p['apercu'] ?? false)
                ) {
                    return $lot;
                }
            }
        }

        return null;
    }

    private function sommeLignesType(int $periodeId, TypeRecetteTransfert $type): string
    {
        $lot = $this->trouverLot1812201($periodeId);
        if (!$lot instanceof LotImport || $lot->getId() === null) {
            return '0.00';
        }
        $ops = $this->igOperationRepository->listerParLot($lot->getId());
        $ids = array_values(array_filter(array_map(
            static fn (IgOperation $o): ?int => $o->getId(),
            $ops,
        )));
        $qualifs = $this->qualificationRepository->indexerParOperations($ids);
        $total = '0.00';
        foreach ($ops as $op) {
            $id = $op->getId();
            if ($id === null) {
                continue;
            }
            $q = $qualifs[$id] ?? null;
            if (!$q instanceof QualificationTransfert || $q->isExclu()) {
                continue;
            }
            if ($q->getTypeRecette() !== $type) {
                continue;
            }
            $total = bcadd($total, $op->getMRegl() ?? '0.00', 2);
        }

        return $total;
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
                && ($p['etape'] ?? null) === 'ig_operation'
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
            if ($p instanceof Periode) {
                return $p;
            }
        }

        /** @var list<Periode> $periodes */
        $periodes = $this->periodeRepository->createQueryBuilder('p')
            ->orderBy('p.exercice', 'DESC')
            ->addOrderBy('p.mois', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getResult();

        return ($periodes[0] ?? null) instanceof Periode ? $periodes[0] : null;
    }

    private function normaliserMontant(mixed $v): string
    {
        if (\is_int($v) || \is_float($v)) {
            return number_format((float) $v, 2, '.', '');
        }
        $s = preg_replace('/[\s\x{00A0}\x{202F}\']+/u', '', (string) $v) ?? '';
        $s = str_replace(',', '.', $s);
        if ($s === '' || !is_numeric($s)) {
            throw new DonneesInvalidesException('Montant DRPHP invalide.');
        }

        return number_format((float) $s, 2, '.', '');
    }

    /**
     * @return array<string, mixed>
     */
    private function serialiserLigne(Rapprochement $r, string $libelle): array
    {
        $ecart = $r->ecart();

        return [
            'id' => $r->getId(),
            'cle' => $r->getCle(),
            'libelle' => $libelle,
            'montant_domf' => $r->getMontantDomf(),
            'montant_externe' => $r->getMontantExterne(),
            'ecart' => $ecart,
            'commentaire' => $r->getCommentaire(),
            'valide' => $r->estValide(),
            'valide_par' => $r->getValidePar(),
            'valide_le' => $r->getValideLe()?->format(\DateTimeInterface::ATOM),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serialiserPeriode(Periode $p): array
    {
        $mois = $p->getMois();

        return [
            'id' => $p->getId(),
            'mois' => $mois,
            'exercice_annee' => $p->getExercice()->getAnnee(),
            'mois_libelle' => match ($mois) {
                1 => 'janvier', 2 => 'février', 3 => 'mars', 4 => 'avril',
                5 => 'mai', 6 => 'juin', 7 => 'juillet', 8 => 'août',
                9 => 'septembre', 10 => 'octobre', 11 => 'novembre', 12 => 'décembre',
                default => null,
            },
        ];
    }
}
