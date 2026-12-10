<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Srot\Service;

use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\MontantMensuel;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\RubriqueDepense;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\RubriqueRecette;
use App\Module\ServiceOperationsFinancieres\Enum\OrigineMontantMensuel;
use App\Module\ServiceOperationsFinancieres\Commun\Consolidation\LigneFlecheeRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Consolidation\MontantMensuelRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Periode\Repository\PeriodeRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\RubriqueDepenseRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\RubriqueRecetteRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\CompositionNomenclature;
use App\Module\ServiceOperationsFinancieres\Srot\Support\NomenclatureSrotLoader;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Cumul montant_mensuel AUTO et états RD Model / RD Synthèse (SPEC §6.6 / §8.1).
 *
 * mode=auto  → RD Model : AUTO + MANUEL
 * mode=srot  → Synthèse consolidée : AUTO + MANUEL + AJUSTEMENT (hors N1)
 *
 * Totaux AGREGAT/TOTAL : composition signée (jamais l'arbre d'affichage).
 */
class RdModelCumulService
{
    public function __construct(
        private readonly LigneFlecheeRepository $ligneFlecheeRepository,
        private readonly MontantMensuelRepository $montantMensuelRepository,
        private readonly RubriqueDepenseRepository $rubriqueDepenseRepository,
        private readonly RubriqueRecetteRepository $rubriqueRecetteRepository,
        private readonly PeriodeRepository $periodeRepository,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /**
     * Reconstruit sof_montant_mensuel (origine AUTO) depuis sof_ligne_flechee.
     *
     * @return array{exercice: int, nb_cellules: int, nb_codes: int, total: string}
     */
    public function recalculerAuto(int $exerciceAnnee): array
    {
        if ($exerciceAnnee < 2000 || $exerciceAnnee > 2100) {
            throw new DonneesInvalidesException('Exercice invalide.');
        }

        $agregats = $this->ligneFlecheeRepository->agregatsParExercice($exerciceAnnee);
        $nomenclature = $this->codesNomenclature();
        $this->montantMensuelRepository->supprimerParExerciceEtOrigine(
            $exerciceAnnee,
            OrigineMontantMensuel::AUTO,
        );
        $this->em->flush();

        $codes = [];
        $total = '0.00';
        $ignores = 0;
        foreach ($agregats as $a) {
            $code = trim((string) $a['rubrique_code']);
            $mois = $a['mois'];
            $montant = $a['montant'];
            if ($mois < 1 || $mois > 12 || $code === '') {
                continue;
            }
            // E-19 : exclure NONE et comptes parasites (4784-…) hors nomenclature.
            if (strtoupper($code) === 'NONE' || !isset($nomenclature[$code])) {
                ++$ignores;
                continue;
            }
            $this->em->persist(new MontantMensuel(
                $exerciceAnnee,
                $code,
                $mois,
                OrigineMontantMensuel::AUTO,
                $montant,
            ));
            $codes[$code] = true;
            $total = bcadd($total, $montant, 2);
        }
        $this->em->flush();

        return [
            'exercice' => $exerciceAnnee,
            'nb_cellules' => \count($codes) > 0 ? \count($agregats) - $ignores : 0,
            'nb_codes' => \count($codes),
            'nb_ignores' => $ignores,
            'total' => $total,
        ];
    }

    /**
     * @return array<string, true>
     */
    private function codesNomenclature(): array
    {
        $out = [];
        foreach ($this->rubriqueRecetteRepository->listerAPlat() as $r) {
            if ($r instanceof RubriqueRecette && $r->isActif()) {
                $out[$r->getCode()] = true;
            }
        }
        foreach ($this->rubriqueDepenseRepository->listerAPlat() as $r) {
            if ($r instanceof RubriqueDepense && $r->isActif()) {
                $out[$r->getCode()] = true;
            }
        }
        // Codes feuilles CSV (complément si DB incomplète).
        foreach (['RECETTE', 'DEPENSE'] as $sens) {
            foreach (NomenclatureSrotLoader::charger($sens) as $l) {
                if ($l['code'] !== '') {
                    $out[$l['code']] = true;
                }
            }
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    public function etatDepenses(?int $periodeId = null, string $mode = 'auto'): array
    {
        return $this->construireEtat('DEPENSE', $periodeId, $mode);
    }

    /**
     * @return array<string, mixed>
     */
    public function etatRecettes(?int $periodeId = null, string $mode = 'auto'): array
    {
        return $this->construireEtat('RECETTE', $periodeId, $mode);
    }

    /**
     * Drill AUTO / MANUEL / AJUSTEMENT pour un code × mois (SPEC §13).
     *
     * @return array<string, mixed>
     */
    public function drill(string $sens, string $code, ?int $periodeId = null, ?int $mois = null): array
    {
        [$annee, $moisPeriode] = $this->resoudreAnneeMois($periodeId);
        $moisCible = $mois !== null && $mois >= 1 && $mois <= 12 ? $mois : $moisPeriode;
        $code = trim($code);
        if ($code === '') {
            throw new DonneesInvalidesException('Code rubrique requis.');
        }

        $parts = [
            OrigineMontantMensuel::AUTO->value => '0.00',
            OrigineMontantMensuel::MANUEL->value => '0.00',
            OrigineMontantMensuel::AJUSTEMENT->value => '0.00',
        ];
        foreach ($this->montantMensuelRepository->listerParExercice($annee) as $m) {
            if ($m->getRubriqueCode() !== $code || $m->getMois() !== $moisCible) {
                continue;
            }
            if ($m->getOrigine() === OrigineMontantMensuel::N1) {
                continue;
            }
            $o = $m->getOrigine()->value;
            if (!isset($parts[$o])) {
                continue;
            }
            $parts[$o] = bcadd($parts[$o], $m->getMontant(), 2);
        }

        $total = '0.00';
        foreach ($parts as $v) {
            $total = bcadd($total, $v, 2);
        }

        $ligneRd = NomenclatureSrotLoader::indexCodeVersLigneRd(strtoupper($sens) === 'DEPENSE' ? 'DEPENSE' : 'RECETTE')[$code] ?? null;

        return [
            'exercice' => $annee,
            'mois' => $moisCible,
            'sens' => strtoupper($sens) === 'DEPENSE' ? 'DEPENSE' : 'RECETTE',
            'code' => $code,
            'ligne_rd' => $ligneRd,
            'parts' => [
                'AUTO' => $parts[OrigineMontantMensuel::AUTO->value],
                'MANUEL' => $parts[OrigineMontantMensuel::MANUEL->value],
                'AJUSTEMENT' => $parts[OrigineMontantMensuel::AJUSTEMENT->value],
            ],
            'total' => $total,
            'millions' => [
                'AUTO' => $this->enMillions($parts[OrigineMontantMensuel::AUTO->value]),
                'MANUEL' => $this->enMillions($parts[OrigineMontantMensuel::MANUEL->value]),
                'AJUSTEMENT' => $this->enMillions($parts[OrigineMontantMensuel::AJUSTEMENT->value]),
                'total' => $this->enMillions($total),
            ],
            'drill' => [
                'auto' => sprintf('/api/v1/sof/rd-model/%s/drill?code=%s&mois=%d', strtolower($sens) === 'depense' ? 'depenses' : 'recettes', rawurlencode($code), $moisCible),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function construireEtat(string $sens, ?int $periodeId, string $mode): array
    {
        [$annee, $mois] = $this->resoudreAnneeMois($periodeId);
        $consolide = strtolower($mode) === 'srot';
        $index = $consolide
            ? $this->indexMontantsConsolides($annee)
            : $this->indexMontantsRdModel($annee);

        $nomen = NomenclatureSrotLoader::charger($sens);
        $parLigneMois = [];
        $parLigneCumul = [];
        $lignes = [];
        $totalMois = '0.00';
        $totalCumul = '0.00';

        // 1) Feuilles : montants depuis montant_mensuel (par code).
        foreach ($nomen as $meta) {
            if ($meta['type'] !== 'FEUILLE' || $meta['code'] === '') {
                continue;
            }
            $moisMt = $index[$meta['code']][$mois] ?? '0.00';
            $cumulMt = $this->cumulJusqua($index[$meta['code']] ?? [], $mois);
            $parLigneMois[$meta['ligne_rd']] = $moisMt;
            $parLigneCumul[$meta['ligne_rd']] = $cumulMt;
        }

        // 2) Ordre croissant : AGREGAT/TOTAL via composition (composants déjà connus).
        usort($nomen, static fn (array $a, array $b): int => $a['ligne_rd'] <=> $b['ligne_rd']);

        foreach ($nomen as $meta) {
            $type = $meta['type'];
            if (\in_array($type, ['DONT', 'CONTROLE'], true)) {
                $lignes[] = $this->serialiserLigne(
                    $meta,
                    '0.00',
                    '0.00',
                    $sens,
                    exclusTotaux: true,
                );
                continue;
            }

            if (\in_array($type, ['AGREGAT', 'TOTAL'], true) && $meta['composition'] !== '') {
                $moisMt = CompositionNomenclature::evaluer($meta['composition'], $parLigneMois, 2);
                $cumulMt = CompositionNomenclature::evaluer($meta['composition'], $parLigneCumul, 2);
                $parLigneMois[$meta['ligne_rd']] = $moisMt;
                $parLigneCumul[$meta['ligne_rd']] = $cumulMt;
            } elseif ($type === 'FEUILLE' && $meta['code'] !== '') {
                $moisMt = $parLigneMois[$meta['ligne_rd']] ?? '0.00';
                $cumulMt = $parLigneCumul[$meta['ligne_rd']] ?? '0.00';
            } else {
                $moisMt = $parLigneMois[$meta['ligne_rd']] ?? '0.00';
                $cumulMt = $parLigneCumul[$meta['ligne_rd']] ?? '0.00';
            }

            $lignes[] = $this->serialiserLigne($meta, $moisMt, $cumulMt, $sens);

            // Totaux d'affichage : feuilles uniquement (évite double-comptage des AGREGAT).
            if ($type === 'FEUILLE' && $meta['code'] !== '') {
                $totalMois = bcadd($totalMois, $moisMt, 2);
                $totalCumul = bcadd($totalCumul, $cumulMt, 2);
            }
        }

        return [
            'exercice' => $annee,
            'mois' => $mois,
            'origine' => $consolide ? 'AUTO+MANUEL+AJUSTEMENT' : 'AUTO+MANUEL',
            'mode' => $consolide ? 'srot' : 'auto',
            'unite' => 'FCFA',
            'formule' => $consolide
                ? 'SROT §8.1 : RD Model (AUTO+MANUEL) + ajustements — totaux via composition'
                : ($sens === 'DEPENSE'
                    ? 'Correspondants_D + Manuelles + Règlements + Avances — RD Model (composition)'
                    : 'PETROLE + HORS PETROLE — RD Model AUTO+MANUEL (composition)'),
            'lignes' => $lignes,
            'totaux' => [
                'mois' => $totalMois,
                'cumul' => $totalCumul,
                'millions_mois' => $this->enMillions($totalMois),
                'millions_cumul' => $this->enMillions($totalCumul),
            ],
        ];
    }

    /**
     * @param array{ligne_rd: int, code: string, libelle: string, type: string, composition: string, code_tofe: string, parent_ligne_rd?: int|null, niveau?: int} $meta
     *
     * @return array<string, mixed>
     */
    private function serialiserLigne(
        array $meta,
        string $moisMt,
        string $cumulMt,
        string $sens,
        bool $exclusTotaux = false,
    ): array {
        $code = $meta['code'];
        // Profondeur arbre (parent_ligne_rd) si dispo ; sinon repli type TOTAL/AGREGAT/FEUILLE.
        $niveau = isset($meta['niveau']) && is_int($meta['niveau'])
            ? $meta['niveau']
            : match ($meta['type']) {
                'TOTAL' => 0,
                'AGREGAT' => 1,
                'FEUILLE' => 2,
                default => 3,
            };
        $codeAffiche = $code !== ''
            ? $code
            : sprintf($sens === 'DEPENSE' ? 'D%03d' : 'R%03d', $meta['ligne_rd']);

        return [
            'ligne_rd' => $meta['ligne_rd'],
            'code' => $codeAffiche,
            'code_source' => $code,
            'libelle' => $meta['libelle'],
            'type' => $meta['type'],
            'niveau' => $niveau,
            'parent_ligne_rd' => $meta['parent_ligne_rd'] ?? null,
            'code_synthetique' => $code === '',
            'code_tofe' => $meta['code_tofe'] !== '' ? $meta['code_tofe'] : null,
            'composition' => $meta['composition'] !== '' ? $meta['composition'] : null,
            'exclus_totaux' => $exclusTotaux,
            'mois' => $moisMt,
            'cumul' => $cumulMt,
            'millions_mois' => $this->enMillions($moisMt),
            'millions_cumul' => $this->enMillions($cumulMt),
            'drill' => $code !== ''
                ? sprintf(
                    '/api/v1/sof/rd-model/%s/drill?code=%s',
                    $sens === 'DEPENSE' ? 'depenses' : 'recettes',
                    rawurlencode($code),
                )
                : null,
        ];
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function resoudreAnneeMois(?int $periodeId): array
    {
        if ($periodeId !== null && $periodeId > 0) {
            $p = $this->periodeRepository->find($periodeId);
            if ($p === null) {
                throw new DonneesInvalidesException('Période introuvable.');
            }

            return [$p->getExercice()->getAnnee(), $p->getMois()];
        }

        /** @var list<\App\Module\ServiceOperationsFinancieres\Entite\Periode> $periodes */
        $periodes = $this->periodeRepository->createQueryBuilder('p')
            ->leftJoin('p.exercice', 'e')
            ->addSelect('e')
            ->orderBy('e.annee', 'DESC')
            ->addOrderBy('p.mois', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getResult();
        if ($periodes === []) {
            throw new DonneesInvalidesException('Aucune période SROT.');
        }
        $p = $periodes[0];

        return [$p->getExercice()->getAnnee(), $p->getMois()];
    }

    /**
     * RD Model : AUTO + MANUEL (§6.6 manuelles incluses).
     *
     * @return array<string, array<int, string>>
     */
    private function indexMontantsRdModel(int $annee): array
    {
        $out = [];
        foreach ($this->montantMensuelRepository->listerParExercice($annee) as $m) {
            if (!\in_array($m->getOrigine(), [OrigineMontantMensuel::AUTO, OrigineMontantMensuel::MANUEL], true)) {
                continue;
            }
            $code = $m->getRubriqueCode();
            $mois = $m->getMois();
            $out[$code][$mois] = bcadd($out[$code][$mois] ?? '0.00', $m->getMontant(), 2);
        }

        return $out;
    }

    /**
     * Σ origines SROT (AUTO + MANUEL + AJUSTEMENT) — §8.1 ; hors N1 (E-24).
     *
     * @return array<string, array<int, string>>
     */
    private function indexMontantsConsolides(int $annee): array
    {
        $out = [];
        foreach ($this->montantMensuelRepository->listerParExercice($annee) as $m) {
            if ($m->getOrigine() === OrigineMontantMensuel::N1) {
                continue;
            }
            $code = $m->getRubriqueCode();
            $mois = $m->getMois();
            $out[$code][$mois] = bcadd($out[$code][$mois] ?? '0.00', $m->getMontant(), 2);
        }

        return $out;
    }

    /**
     * @param array<int, string> $parMois
     */
    private function cumulJusqua(array $parMois, int $mois): string
    {
        $s = '0.00';
        for ($i = 1; $i <= $mois; ++$i) {
            $s = bcadd($s, $parMois[$i] ?? '0.00', 2);
        }

        return $s;
    }

    private function enMillions(string $fcfa): string
    {
        return bcdiv($fcfa, '1000000', 6);
    }
}
