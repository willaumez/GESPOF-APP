<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Service;

use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Repository\PeriodeRepository;
use App\Module\ServiceOperationsFinancieres\Repository\ScriptPoolSof;
use App\Module\ServiceOperationsFinancieres\Support\LigneImportUtilitaire;
use App\Module\ServiceOperationsFinancieres\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Support\SofOracleLignesCache;
use App\Shared\Exception\DonneesInvalidesException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Situation des RAP — lecture Oracle directe (sans lots).
 */
class RapExtractionsApercuService
{
    /** @var list<string> */
    public const COLONNES_BOP = [
        'ECHÉANCE', 'TYPE', 'EX', 'ORDONNANCE', 'N_LIG', 'D_EMIS', 'MIN', 'MINISTÈRE',
        'MIS', 'MISSION', 'PROG', 'PROGRAMME', 'ACT', 'TIT', 'TITRE', 'BOP', 'UO', 'LIB_UO',
        'PC', 'LIB_PC', 'NAT', 'NATURE', 'MDR', 'MATRIC', 'NOM', 'M_BRUT', 'RAP', 'D_VISA',
        'OBJET', 'C_BLOCAG', 'L_BLOCAG', 'C_CATEG', 'ORIG',
    ];

    /** @var list<string> */
    public const COLONNES_CDEL = [
        'AAGEST', 'C_PCB', 'L_PCB', 'N_AD', 'C_MIN', 'C_MIS', 'L_MIS', 'C_PROG', 'C_ACT',
        'C_TITR', 'C_BOP', 'C_UO', 'L_UO', 'M_DEL', 'M_REGL', 'RAP',
    ];

    /** @var array<string, list<array<string, string|null>>> */
    private array $cacheLignes = [];

    public function __construct(
        private readonly PeriodeRepository $periodeRepository,
        private readonly ScriptPoolSof $scriptPoolSof,
        private readonly SofOracleLignesCache $oracleCache,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function apercuBop(
        ?int $periodeId,
        int $page = 1,
        int $pageSize = 50,
        ?PlageDates $plage = null,
        bool $force = false,
    ): array {
        $this->preparerRuntime();
        $page = max(1, $page);
        $pageSize = min(200, max(1, $pageSize));
        $periode = $plage?->periode ?? $this->exigerPeriode($periodeId);
        [$debut, $fin] = $this->bornesTopbar($periode, $plage);

        try {
            $lignes = $this->lignesBopOracle($debut, $fin, $force);
        } catch (\Throwable $e) {
            return $this->videBop(
                $periode,
                $page,
                $pageSize,
                'Lecture Oracle XRAV impossible : '.$e->getMessage(),
                $plage,
            );
        }

        $kpisOracle = $this->kpisBopOracle($debut, $fin, $force);

        return $this->paginer(
            bloc: 'bop',
            preset: 'dc-xrav',
            sourceLot: 'dc-rap-bop',
            periode: $periode,
            plage: $plage,
            colonnes: self::COLONNES_BOP,
            lignes: $lignes,
            page: $page,
            pageSize: $pageSize,
            kpisDepuisLignes: static function (array $toutes) use ($kpisOracle): array {
                if ($kpisOracle !== null) {
                    return $kpisOracle;
                }
                $totalRap = '0.00';
                $totalBrut = '0.00';
                foreach ($toutes as $l) {
                    $totalRap = bcadd($totalRap, LigneImportUtilitaire::montant($l['RAP'] ?? '0'), 2);
                    $totalBrut = bcadd($totalBrut, LigneImportUtilitaire::montant($l['M_BRUT'] ?? '0'), 2);
                }

                return [
                    'nb_lignes' => \count($toutes),
                    'total_rap' => $totalRap,
                    'total_m_brut' => $totalBrut,
                ];
            },
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function apercuCdel(
        ?int $periodeId,
        int $page = 1,
        int $pageSize = 50,
        ?PlageDates $plage = null,
        bool $force = false,
    ): array {
        $this->preparerRuntime();
        $page = max(1, $page);
        $pageSize = min(200, max(1, $pageSize));
        $periode = $plage?->periode ?? $this->exigerPeriode($periodeId);
        [$debut, $fin] = $this->bornesTopbar($periode, $plage);
        $exercice = (int) $fin->format('Y');

        try {
            $lignes = $this->lignesCdelOracle($exercice, $force);
        } catch (\Throwable $e) {
            return $this->videCdel(
                $periode,
                $page,
                $pageSize,
                'Lecture Oracle CDEL impossible : '.$e->getMessage(),
                $plage,
            );
        }

        $params = $this->parametresCdel($periode, $plage);
        $kpisOracle = $this->kpisCdelOracle($exercice, $force);

        $out = $this->paginer(
            bloc: 'cdel',
            preset: 'dc-cdel',
            sourceLot: 'dc-cdel',
            periode: $periode,
            plage: $plage,
            colonnes: self::COLONNES_CDEL,
            lignes: $lignes,
            page: $page,
            pageSize: $pageSize,
            kpisDepuisLignes: static function (array $toutes) use ($kpisOracle): array {
                if ($kpisOracle !== null) {
                    return $kpisOracle;
                }
                $mDel = '0.00';
                $mRegl = '0.00';
                $rap = '0.00';
                foreach ($toutes as $l) {
                    $mDel = bcadd($mDel, LigneImportUtilitaire::montant($l['M_DEL'] ?? '0'), 2);
                    $mRegl = bcadd($mRegl, LigneImportUtilitaire::montant($l['M_REGL'] ?? '0'), 2);
                    $rap = bcadd($rap, LigneImportUtilitaire::montant($l['RAP'] ?? '0'), 2);
                }

                return [
                    'nb_lignes' => \count($toutes),
                    'total_m_del' => $mDel,
                    'total_m_regl' => $mRegl,
                    'total_rap' => $rap,
                ];
            },
        );
        $out['parametres'] = $params;
        $out['exercice'] = $params['exercice'];

        return $out;
    }

    /**
     * @return array{chemin: string, nom: string}
     */
    public function exporterBopXlsx(?int $periodeId, ?PlageDates $plage = null): array
    {
        $this->preparerRuntime();
        $periode = $plage?->periode ?? $this->exigerPeriode($periodeId);
        [$debut, $fin] = $this->bornesTopbar($periode, $plage);
        $lignes = $this->lignesBopOracle($debut, $fin);

        return $this->ecrireXlsx(self::COLONNES_BOP, $lignes, 'RAP mode BOP', sprintf('RAP mode BOP - %s.xlsx', $fin->format('Y-m-d')));
    }

    /**
     * @return array{chemin: string, nom: string}
     */
    public function exporterCdelXlsx(?int $periodeId, ?PlageDates $plage = null): array
    {
        $this->preparerRuntime();
        $periode = $plage?->periode ?? $this->exigerPeriode($periodeId);
        [, $fin] = $this->bornesTopbar($periode, $plage);
        $exercice = (int) $fin->format('Y');
        $lignes = $this->lignesCdelOracle($exercice);

        return $this->ecrireXlsx(self::COLONNES_CDEL, $lignes, 'CDEL', sprintf('CDEL - %d.xlsx', $exercice));
    }

    /**
     * @return list<array<string, string|null>>
     */
    public function toutesLignesBop(\DateTimeImmutable $debut, \DateTimeImmutable $fin, bool $force = false): array
    {
        return $this->lignesBopOracle($debut, $fin, $force);
    }

    /**
     * @return list<array<string, string|null>>
     */
    public function toutesLignesCdel(int $exercice, bool $force = false): array
    {
        return $this->lignesCdelOracle($exercice, $force);
    }

    /**
     * @return list<array<string, string|null>>
     */
    private function lignesBopOracle(
        \DateTimeImmutable $debut,
        \DateTimeImmutable $fin,
        bool $force = false,
    ): array {
        $cleMemoire = 'bop|'.$debut->format('Y-m-d').'|'.$fin->format('Y-m-d');
        $cleCache = 'sof.rap.apercu.bop.'.$debut->format('Ymd').'.'.$fin->format('Ymd');

        if (!$force && isset($this->cacheLignes[$cleMemoire])) {
            return $this->cacheLignes[$cleMemoire];
        }

        if ($force) {
            unset($this->cacheLignes[$cleMemoire]);
        }

        /** @var list<array<string, string|null>> $out */
        $out = $this->oracleCache->obtenir($cleCache, function () use ($debut, $fin): array {
            $brutes = $this->scriptPoolSof->extraireDcRapModeBop(
                $debut->format('d/m/Y'),
                $fin->format('d/m/Y'),
            );
            $serialisees = [];
            foreach ($brutes as $brut) {
                $serialisees[] = $this->serialiserBrut(self::COLONNES_BOP, $brut, [
                    'ECHÉANCE' => ['ECHÉANCE', 'ECHEANCE', 'D_ECHE'],
                    'ORDONNANCE' => ['ORDONNANCE', 'N_ORDO'],
                    'MINISTÈRE' => ['MINISTÈRE', 'MINISTERE'],
                    'N_LIG' => ['N_LIG', 'N_LIG_R'],
                ]);
            }
            unset($brutes);

            return $serialisees;
        }, $force);

        return $this->cacheLignes[$cleMemoire] = $out;
    }

    /**
     * @return list<array<string, string|null>>
     */
    private function lignesCdelOracle(int $exercice, bool $force = false): array
    {
        $cleMemoire = 'cdel|'.$exercice;
        $cleCache = 'sof.rap.apercu.cdel.'.$exercice;

        if (!$force && isset($this->cacheLignes[$cleMemoire])) {
            return $this->cacheLignes[$cleMemoire];
        }

        if ($force) {
            unset($this->cacheLignes[$cleMemoire]);
        }

        /** @var list<array<string, string|null>> $out */
        $out = $this->oracleCache->obtenir($cleCache, function () use ($exercice): array {
            // Affichage = requête Navicat / Forms CDEL (toutes lignes, RAP≥0 inclus).
            // Le filtre RAP>0 ne s’applique qu’au fléchage SROT (ExecutionRapService), pas à la grille.
            $brutes = $this->scriptPoolSof->extraireDcSituationCreditsDelegues($exercice, null);
            $serialisees = [];
            foreach ($brutes as $brut) {
                $ligne = $this->serialiserBrut(self::COLONNES_CDEL, $brut);
                $ligne['RAP'] = LigneImportUtilitaire::montant($ligne['RAP'] ?? '0');
                $serialisees[] = $ligne;
            }
            unset($brutes);

            return $serialisees;
        }, $force);

        return $this->cacheLignes[$cleMemoire] = $out;
    }

    /**
     * @return array{nb_lignes: int, total_rap: string, total_m_brut: string}|null
     */
    private function kpisBopOracle(
        \DateTimeImmutable $debut,
        \DateTimeImmutable $fin,
        bool $force = false,
    ): ?array {
        $cle = 'sof.rap.apercu.bop.kpis.'.$debut->format('Ymd').'.'.$fin->format('Ymd');
        try {
            /** @var array{nb_lignes: int, total_rap: string, total_m_brut: string} $kpis */
            $kpis = $this->oracleCache->obtenir(
                $cle,
                fn (): array => $this->scriptPoolSof->extraireDcRapModeBopKpis(
                    $debut->format('d/m/Y'),
                    $fin->format('d/m/Y'),
                ),
                $force,
            );

            return $kpis;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return array{nb_lignes: int, total_m_del: string, total_m_regl: string, total_rap: string}|null
     */
    private function kpisCdelOracle(int $exercice, bool $force = false): ?array
    {
        $cle = 'sof.rap.apercu.cdel.kpis.'.$exercice;
        try {
            /** @var array{nb_lignes: int, total_m_del: string, total_m_regl: string, total_rap: string} $kpis */
            $kpis = $this->oracleCache->obtenir(
                $cle,
                fn (): array => $this->scriptPoolSof->extraireDcSituationCreditsDeleguesKpis($exercice),
                $force,
            );

            return $kpis;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param list<string>                         $colonnes
     * @param array<string, mixed>                 $brut
     * @param array<string, list<string>>          $aliases
     *
     * @return array<string, string|null>
     */
    private function serialiserBrut(array $colonnes, array $brut, array $aliases = []): array
    {
        $out = [];
        foreach ($colonnes as $col) {
            $cles = $aliases[$col] ?? [$col];
            $val = null;
            foreach ($cles as $cle) {
                $v = LigneImportUtilitaire::cellule($brut, $cle);
                if ($v !== null && $v !== '') {
                    $val = $this->formaterCellule($v);
                    break;
                }
            }
            $out[$col] = $val;
        }

        return $out;
    }

    /**
     * @param list<string>                              $colonnes
     * @param list<array<string, string|null>>          $lignes
     * @param callable(list<array<string, string|null>>): array<string, mixed> $kpisDepuisLignes
     *
     * @return array<string, mixed>
     */
    private function paginer(
        string $bloc,
        string $preset,
        string $sourceLot,
        Periode $periode,
        ?PlageDates $plage,
        array $colonnes,
        array $lignes,
        int $page,
        int $pageSize,
        callable $kpisDepuisLignes,
    ): array {
        $nombre = \count($lignes);
        $pages = $nombre > 0 ? (int) ceil($nombre / $pageSize) : 0;
        if ($pages > 0 && $page > $pages) {
            $page = $pages;
        }
        $offset = ($page - 1) * $pageSize;
        $slice = $nombre > 0 ? \array_slice($lignes, $offset, $pageSize) : [];

        return [
            'bloc' => $bloc,
            'preset' => $preset,
            'source_lot' => $sourceLot,
            'periode' => $this->metaPeriode($periode),
            'parametres' => $bloc === 'bop'
                ? $this->parametresBop($periode, $plage)
                : $this->parametresCdel($periode, $plage),
            'lot' => [
                'id' => null,
                'nb_lignes' => $nombre,
                'montant_total' => null,
                'importe_le' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
                'date_debut' => ($plage?->debut ?? $this->bornesTopbar($periode, $plage)[0])->format('Y-m-d'),
                'date_fin' => ($plage?->fin ?? $this->bornesTopbar($periode, $plage)[1])->format('Y-m-d'),
                'mode' => 'oracle_live',
            ],
            'colonnes' => $colonnes,
            'kpis' => $kpisDepuisLignes($lignes),
            'page' => $page,
            'page_size' => $pageSize,
            'pages' => $pages,
            'nombre' => $nombre,
            'lignes' => $slice,
            'message' => null,
            'source' => 'oracle_live',
        ];
    }

    private function formaterCellule(mixed $v): string
    {
        if ($v instanceof \DateTimeInterface) {
            return $v->format('Y-m-d');
        }
        if (\is_float($v) || \is_int($v)) {
            if (\is_float($v) && abs($v - round($v)) < 0.0000001) {
                return (string) (int) round($v);
            }

            return (string) $v;
        }

        return trim((string) $v);
    }

    /**
     * @param list<string>                     $colonnes
     * @param list<array<string, string|null>> $lignes
     *
     * @return array{chemin: string, nom: string}
     */
    private function ecrireXlsx(array $colonnes, array $lignes, string $titreFeuille, string $nom): array
    {
        $ss = new Spreadsheet();
        $sheet = $ss->getActiveSheet();
        $sheet->setTitle(mb_substr($titreFeuille, 0, 31));
        foreach ($colonnes as $i => $col) {
            $sheet->setCellValue([$i + 1, 1], $col);
        }
        $row = 2;
        foreach ($lignes as $ligne) {
            foreach ($colonnes as $i => $col) {
                $sheet->setCellValue([$i + 1, $row], $ligne[$col] ?? null);
            }
            ++$row;
        }

        $tmp = tempnam(sys_get_temp_dir(), 'sof_rap_');
        if ($tmp === false) {
            throw new DonneesInvalidesException('Impossible de créer le fichier temporaire.');
        }
        $chemin = $tmp.'.xlsx';
        @unlink($tmp);
        (new Xlsx($ss))->save($chemin);
        $ss->disconnectWorksheets();

        return ['chemin' => $chemin, 'nom' => $nom];
    }

    /**
     * @return array{d_debut: string, d_fin: string, c_typ: string, c_nop: string, c_categ: string, libelle: string}
     */
    private function parametresBop(Periode $periode, ?PlageDates $plage = null): array
    {
        [$debut, $fin] = $this->bornesTopbar($periode, $plage);

        return [
            'd_debut' => $debut->format('d/m/Y'),
            'd_fin' => $fin->format('d/m/Y'),
            'c_typ' => 'TOUT',
            'c_nop' => 'X',
            'c_categ' => 'TOUT',
            'libelle' => sprintf(
                'd_debut = %s · d_fin = %s · c_typ = TOUT · c_nop = X · c_categ = TOUT',
                $debut->format('d/m/Y'),
                $fin->format('d/m/Y'),
            ),
        ];
    }

    /**
     * @return array{exercice: int, libelle: string}
     */
    private function parametresCdel(Periode $periode, ?PlageDates $plage = null): array
    {
        [, $fin] = $this->bornesTopbar($periode, $plage);
        $ex = (int) $fin->format('Y');

        return [
            'exercice' => $ex,
            'libelle' => sprintf('exercice = %d · tous les postes comptables', $ex),
        ];
    }

    /**
     * @return array{0: \DateTimeImmutable, 1: \DateTimeImmutable}
     */
    private function bornesTopbar(Periode $periode, ?PlageDates $plage): array
    {
        if ($plage instanceof PlageDates) {
            return [$plage->debut, $plage->fin];
        }
        $annee = $periode->getExercice()->getAnnee();
        $mois = $periode->getMois();
        $debut = new \DateTimeImmutable(sprintf('%04d-%02d-01', $annee, $mois));
        $fin = $periode->getDateSituation()
            ?? $debut->modify('last day of this month');

        return [$debut, $fin];
    }

    /**
     * @return array<string, mixed>
     */
    private function metaPeriode(Periode $periode): array
    {
        $fin = $periode->getDateSituation()
            ?? new \DateTimeImmutable(sprintf(
                '%d-%02d-%02d',
                $periode->getExercice()->getAnnee(),
                $periode->getMois(),
                1,
            ))->modify('last day of this month');

        return [
            'id' => $periode->getId(),
            'exercice_annee' => $periode->getExercice()->getAnnee(),
            'mois' => $periode->getMois(),
            'date_valeur' => $fin->format('Y-m-d'),
        ];
    }

    private function videBop(
        Periode $periode,
        int $page,
        int $pageSize,
        string $message,
        ?PlageDates $plage = null,
    ): array {
        return [
            'bloc' => 'bop',
            'preset' => 'dc-xrav',
            'source_lot' => 'dc-rap-bop',
            'periode' => $this->metaPeriode($periode),
            'parametres' => $this->parametresBop($periode, $plage),
            'lot' => null,
            'colonnes' => self::COLONNES_BOP,
            'kpis' => ['nb_lignes' => 0, 'total_rap' => '0.00', 'total_m_brut' => '0.00'],
            'page' => $page,
            'page_size' => $pageSize,
            'pages' => 0,
            'nombre' => 0,
            'lignes' => [],
            'message' => $message,
            'source' => 'oracle_live',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function videCdel(
        Periode $periode,
        int $page,
        int $pageSize,
        string $message,
        ?PlageDates $plage = null,
    ): array {
        $params = $this->parametresCdel($periode, $plage);

        return [
            'bloc' => 'cdel',
            'preset' => 'dc-cdel',
            'source_lot' => 'dc-cdel',
            'periode' => $this->metaPeriode($periode),
            'parametres' => $params,
            'lot' => null,
            'exercice' => $params['exercice'],
            'colonnes' => self::COLONNES_CDEL,
            'kpis' => [
                'nb_lignes' => 0,
                'total_m_del' => '0.00',
                'total_m_regl' => '0.00',
                'total_rap' => '0.00',
            ],
            'page' => $page,
            'page_size' => $pageSize,
            'pages' => 0,
            'nombre' => 0,
            'lignes' => [],
            'message' => $message,
            'source' => 'oracle_live',
        ];
    }

    private function exigerPeriode(?int $periodeId): Periode
    {
        if ($periodeId !== null && $periodeId > 0) {
            $p = $this->periodeRepository->find($periodeId);
            if (!$p instanceof Periode) {
                throw new DonneesInvalidesException(sprintf('Période #%d introuvable.', $periodeId));
            }

            return $p;
        }
        $periodes = $this->periodeRepository->createQueryBuilder('p')
            ->leftJoin('p.exercice', 'e')->addSelect('e')
            ->orderBy('e.annee', 'DESC')->addOrderBy('p.mois', 'DESC')
            ->setMaxResults(1)->getQuery()->getResult();
        if ($periodes === []) {
            throw new DonneesInvalidesException('Aucune période SROT.');
        }

        return $periodes[0];
    }

    /** Libère le cache Oracle en mémoire (après production RAP). */
    public function viderCacheLignes(): void
    {
        $this->cacheLignes = [];
    }

    private function preparerRuntime(): void
    {
        if (\function_exists('ini_set')) {
            @ini_set('memory_limit', '2048M');
            @ini_set('max_execution_time', '0');
        }
        @set_time_limit(0);
    }
}
