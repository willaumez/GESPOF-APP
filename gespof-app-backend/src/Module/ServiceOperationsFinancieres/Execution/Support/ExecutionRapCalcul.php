<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Execution\Support;

use App\Module\ServiceOperationsFinancieres\Depenses\Support\ClassementCreditDelegue;

/**
 * Calculs ligne RAP / exécution — SPEC §10.1–§10.2.
 */
final class ExecutionRapCalcul
{
    /**
     * TYPE = INV si TIT = 5, sinon FCT.
     */
    public static function typeTitre(?string $titre): string
    {
        $t = trim((string) $titre);

        return $t === '5' || $t === '05' ? 'INV' : 'FCT';
    }

    /**
     * EXERCICE = CRN si EX = année(date_valeur), sinon ANT.
     */
    public static function exerciceCrnAnt(int $exerciceLigne, int $anneeValeur): string
    {
        return $exerciceLigne === $anneeValeur ? 'CRN' : 'ANT';
    }

    /**
     * Invest = Investissement si floor(NAT / 100000) = 2.
     */
    public static function estInvestissement(?string $nat): bool
    {
        $n = (int) preg_replace('/\D+/', '', (string) $nat);

        return $n > 0 && intdiv($n, 100000) === 2;
    }

    /**
     * Grande nature = floor(NAT / 10000).
     */
    public static function grandeNature(?string $nat): ?int
    {
        $n = (int) preg_replace('/\D+/', '', (string) $nat);
        if ($n <= 0) {
            return null;
        }

        return intdiv($n, 10000);
    }

    /**
     * Découpage historique (ExecutionRapService legacy).
     *
     * @return array{
     *   arrieres: string,
     *   instances: string,
     *   statut: string,
     *   time_to_rap: ?int
     * }
     */
    public static function decouperRap(
        string $rap,
        ?\DateTimeInterface $echeance,
        \DateTimeInterface $dateValeur,
        int $delaiJours,
    ): array {
        // E-08 : conserver le signe du RAP (les négatifs sont signalés en KPI).
        $rap = bcadd($rap, '0', 2);
        if ($echeance === null) {
            return [
                'arrieres' => '0.00',
                'instances' => $rap,
                'statut' => 'INSTANCE',
                'time_to_rap' => null,
            ];
        }
        $arriere = ClassementCreditDelegue::estArriereRap($echeance, $dateValeur, $delaiJours);
        if ($arriere) {
            return [
                'arrieres' => $rap,
                'instances' => '0.00',
                'statut' => 'ARRIERE',
                'time_to_rap' => 0,
            ];
        }
        $limite = \DateTimeImmutable::createFromInterface($echeance)
            ->setTime(0, 0, 0)
            ->modify(sprintf('+%d days', $delaiJours));
        $valeur = \DateTimeImmutable::createFromInterface($dateValeur)->setTime(0, 0, 0);
        $diff = (int) $valeur->diff($limite)->format('%r%a');

        return [
            'arrieres' => '0.00',
            'instances' => $rap,
            'statut' => 'INSTANCE',
            'time_to_rap' => max(0, $diff),
        ];
    }

    /**
     * Découpage Methods.donnees_rap (SPEC-RAP-production §4 étape 11).
     * STATUT = « Arriérés » si Instances = 0, sinon « Instances ».
     * Échéance vide → Arriérés = Instances = 0, STATUT = Arriérés.
     *
     * @return array{
     *   arrieres: string,
     *   instances: string,
     *   statut: string,
     *   time_to_rap: int
     * }
     */
    public static function decouperRapProduction(
        string $rap,
        ?\DateTimeInterface $echeance,
        \DateTimeInterface $dateValeur,
        int $delaiJours,
    ): array {
        $rap = bcadd($rap, '0', 2);
        $dv = \DateTimeImmutable::createFromInterface($dateValeur)->setTime(0, 0, 0);

        if ($echeance === null) {
            return [
                'arrieres' => '0.00',
                'instances' => '0.00',
                'statut' => 'Arriérés',
                'time_to_rap' => 0,
            ];
        }

        $ech = \DateTimeImmutable::createFromInterface($echeance)->setTime(0, 0, 0);
        $limite = $ech->modify(sprintf('+%d days', $delaiJours));

        // Arriérés si ÉCHÉANCE + d ≤ dv
        if ($limite <= $dv) {
            $arrieres = $rap;
            $instances = '0.00';
        } else {
            $arrieres = '0.00';
            $instances = $rap;
        }

        // time_to_RAP = (ÉCHÉANCE − dv + d) si dv < ÉCHÉANCE+d et dv > ÉCHÉANCE
        $timeToRap = 0;
        if ($dv < $limite && $dv > $ech) {
            $joursEchDv = (int) $ech->diff($dv)->format('%r%a');
            $timeToRap = -$joursEchDv + $delaiJours;
        }

        $statut = bccomp($instances, '0.00', 2) === 0 ? 'Arriérés' : 'Instances';

        return [
            'arrieres' => $arrieres,
            'instances' => $instances,
            'statut' => $statut,
            'time_to_rap' => $timeToRap,
        ];
    }

    /**
     * Invest = Investissement selon P12 (nature | titre).
     */
    public static function libelleInvest(?string $nat, ?string $tit, string $regleP12, array $titresP11 = ['5']): string
    {
        if ($regleP12 === 'titre') {
            $t = trim((string) $tit);

            return in_array($t, $titresP11, true) || in_array(ltrim($t, '0') ?: '0', $titresP11, true)
                ? 'Investissement'
                : 'Fonctionnement';
        }

        return self::estInvestissement($nat) ? 'Investissement' : 'Fonctionnement';
    }

    public static function etiquetteCodeLibelle(mixed $code, mixed $libelle): string
    {
        $c = trim((string) $code);
        if ($c !== '' && is_numeric($c)) {
            $c = (string) (int) (float) $c;
        }
        $l = trim((string) $libelle);

        return $c === '' ? $l : ($l === '' ? $c.':' : $c.':'.$l);
    }

    public static function cleVue(string $exerciceCrnAnt, string $cCateg): string
    {
        return strtoupper($exerciceCrnAnt).'-'.strtoupper($cCateg);
    }
}
