<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Service;

use App\Module\ServiceOperationsFinancieres\Service\Parametrable\ReferentielLecteur;
use App\Module\ServiceOperationsFinancieres\Support\ExecutionDepensesContexte;
use App\Module\ServiceOperationsFinancieres\Support\ExecutionDotations;

/**
 * Charge le contexte d'exécution depuis les référentiels paramétrables (v3).
 */
final class ExecutionDepensesContexteFactory
{
    public function __construct(
        private readonly ReferentielLecteur $lecteur,
    ) {
    }

    public function charger(\DateTimeImmutable $date): ExecutionDepensesContexte
    {
        $base = ExecutionDepensesContexte::defaut();
        $versions = [];

        $parametres = $base->parametres;
        try {
            foreach ($this->lecteur->lignesValeurs('PARAMETRES_EXERCICE', $date) as $row) {
                $nom = trim((string) ($row['PARAMETRE'] ?? ''));
                if ($nom === '') {
                    continue;
                }
                $parametres[$nom] = (string) ($row['VALEUR'] ?? '');
            }
            $versions['PARAMETRES_EXERCICE'] = $this->metaVersion('PARAMETRES_EXERCICE', $date);
        } catch (\Throwable) {
            // repli défaut
        }

        $compat = $this->boolVal($parametres['compat_excel'] ?? 'true');

        $titres = $this->chargerTitres($date, $base->titres, $versions);
        $gn = $this->chargerGrandesNatures($date, $base->grandesNatures, $versions);
        $missions = $this->chargerMissions($date, $versions);
        $imputations = $this->chargerImputations($date, $base->imputations, $versions);
        $blocs = $this->chargerBlocs($date, $base->blocs, $versions);
        $naturesRegles = $this->chargerNaturesRegles($date, $base->naturesRegles, $versions);
        $categoriesRegles = $this->chargerCategoriesRegles($date, $base->categoriesRegles, $versions);

        return new ExecutionDepensesContexte(
            $titres,
            $gn,
            $missions,
            $imputations,
            $blocs,
            $naturesRegles,
            $categoriesRegles,
            $base->colonnes,
            $base->controles,
            $parametres,
            $versions,
            [],
            $compat,
        );
    }

    /**
     * @param array<string, array{titre: string, libelle: string, ordre: int, type_depense: string}> $defaut
     * @param array<string, array{version: ?int, empreinte: ?string}> $versions
     *
     * @return array<string, array{titre: string, libelle: string, ordre: int, type_depense: string}>
     */
    private function chargerTitres(\DateTimeImmutable $date, array $defaut, array &$versions): array
    {
        try {
            $rows = $this->lecteur->lignesValeurs('EXEC_TITRES', $date);
            $versions['EXEC_TITRES'] = $this->metaVersion('EXEC_TITRES', $date);
            if ($rows === []) {
                return $defaut;
            }
            $out = [];
            foreach ($rows as $row) {
                $t = ExecutionDotations::normaliserTitre((string) ($row['TITRE'] ?? ''));
                if ($t === '') {
                    continue;
                }
                $td = strtoupper(trim((string) ($row['TYPE_DEPENSE'] ?? '')));
                if ($td !== 'FCT' && $td !== 'INV') {
                    $td = $t === '5' ? 'INV' : 'FCT';
                }
                $out[$t] = [
                    'titre' => $t,
                    'libelle' => trim((string) ($row['LIBELLE'] ?? '')) ?: '(libellé à paramétrer)',
                    'ordre' => (int) ($row['ORDRE'] ?? 0),
                    'type_depense' => $td,
                ];
            }
            uasort($out, static fn (array $a, array $b): int => $a['ordre'] <=> $b['ordre']);

            return $out !== [] ? $out : $defaut;
        } catch (\Throwable) {
            return $defaut;
        }
    }

    /**
     * @param array<string, list<array{titre: string, g_nat: int, libelle: string, ordre: int}>> $defaut
     * @param array<string, array{version: ?int, empreinte: ?string}> $versions
     *
     * @return array<string, list<array{titre: string, g_nat: int, libelle: string, ordre: int}>>
     */
    private function chargerGrandesNatures(\DateTimeImmutable $date, array $defaut, array &$versions): array
    {
        try {
            $rows = $this->lecteur->lignesValeurs('EXEC_GRANDES_NATURES', $date);
            $versions['EXEC_GRANDES_NATURES'] = $this->metaVersion('EXEC_GRANDES_NATURES', $date);
            if ($rows === []) {
                return $defaut;
            }
            $out = [];
            foreach ($rows as $row) {
                $t = ExecutionDotations::normaliserTitre((string) ($row['TITRE'] ?? ''));
                $gn = (int) ($row['G_NAT'] ?? -1);
                if ($t === '' || $gn < 0) {
                    continue;
                }
                $out[$t][] = [
                    'titre' => $t,
                    'g_nat' => $gn,
                    'libelle' => trim((string) ($row['LIBELLE'] ?? '')),
                    'ordre' => (int) ($row['ORDRE'] ?? 0),
                ];
            }
            foreach ($out as $t => $liste) {
                usort($liste, static fn (array $a, array $b): int => $a['ordre'] <=> $b['ordre']);
                $out[$t] = $liste;
            }

            return $out !== [] ? $out : $defaut;
        } catch (\Throwable) {
            return $defaut;
        }
    }

    /**
     * @param array<string, array{version: ?int, empreinte: ?string}> $versions
     *
     * @return array<string, array{mission: string, prog: string, libelle: string, ordre: int, afficher: bool}>
     */
    private function chargerMissions(\DateTimeImmutable $date, array &$versions): array
    {
        try {
            $rows = $this->lecteur->lignesValeurs('EXEC_MISSIONS', $date);
            $versions['EXEC_MISSIONS'] = $this->metaVersion('EXEC_MISSIONS', $date);
            $out = [];
            foreach ($rows as $row) {
                $mis = trim((string) ($row['MISSION'] ?? ''));
                $prog = trim((string) ($row['PROG'] ?? '0'));
                if ($mis === '') {
                    continue;
                }
                $cle = $mis.'|'.$prog;
                $out[$cle] = [
                    'mission' => $mis,
                    'prog' => $prog,
                    'libelle' => trim((string) ($row['LIBELLE'] ?? '')),
                    'ordre' => (int) ($row['ORDRE'] ?? 0),
                    'afficher' => $this->boolVal((string) ($row['AFFICHER'] ?? 'vrai')),
                ];
            }

            return $out;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @param list<array<string, string>> $defaut
     * @param array<string, array{version: ?int, empreinte: ?string}> $versions
     *
     * @return list<array<string, string>>
     */
    private function chargerImputations(\DateTimeImmutable $date, array $defaut, array &$versions): array
    {
        try {
            $rows = $this->lecteur->lignesValeurs('EXEC_IMPUTATIONS_MANUELLES', $date);
            $versions['EXEC_IMPUTATIONS_MANUELLES'] = $this->metaVersion('EXEC_IMPUTATIONS_MANUELLES', $date);
            if ($rows === []) {
                return $defaut;
            }
            $out = [];
            foreach ($rows as $row) {
                $code = trim((string) ($row['CODE'] ?? ''));
                if ($code === '') {
                    continue;
                }
                $out[] = [
                    'code' => $code,
                    'role_grille' => trim((string) ($row['ROLE_GRILLE'] ?? $code)),
                    'parametre_jour' => trim((string) ($row['PARAMETRE_JOUR'] ?? '')),
                    'mode' => strtoupper(trim((string) ($row['MODE'] ?? 'FIXE'))),
                    'min' => trim((string) ($row['MIN'] ?? '')),
                    'mission' => trim((string) ($row['MISSION'] ?? '')),
                    'prog' => trim((string) ($row['PROG'] ?? '')),
                    'titre' => trim((string) ($row['TITRE'] ?? '')),
                    'nat' => trim((string) ($row['NAT'] ?? '')),
                    'l_min' => trim((string) ($row['L_MIN'] ?? '')),
                    'l_mis' => trim((string) ($row['L_MIS'] ?? '')),
                    'l_prog' => trim((string) ($row['L_PROG'] ?? '')),
                    'l_nat' => trim((string) ($row['L_NAT'] ?? '')),
                ];
            }

            return $out !== [] ? $out : $defaut;
        } catch (\Throwable) {
            return $defaut;
        }
    }

    /**
     * @param list<array<string, mixed>> $defaut
     * @param array<string, array{version: ?int, empreinte: ?string}> $versions
     *
     * @return list<array<string, mixed>>
     */
    private function chargerBlocs(\DateTimeImmutable $date, array $defaut, array &$versions): array
    {
        try {
            $rows = $this->lecteur->lignesValeurs('EXEC_BLOCS', $date);
            $versions['EXEC_BLOCS'] = $this->metaVersion('EXEC_BLOCS', $date);
            if ($rows === []) {
                return $defaut;
            }
            $out = [];
            foreach ($rows as $row) {
                $ligne = trim((string) ($row['LIGNE'] ?? ''));
                if ($ligne === '') {
                    continue;
                }
                $out[] = [
                    'ligne' => $ligne,
                    'bloc' => trim((string) ($row['BLOC'] ?? '')),
                    'parent' => trim((string) ($row['PARENT'] ?? '')),
                    'libelle' => trim((string) ($row['LIBELLE'] ?? '')),
                    'role' => strtoupper(trim((string) ($row['ROLE'] ?? 'DETAIL'))),
                    'source' => strtoupper(trim((string) ($row['SOURCE'] ?? 'SROT'))),
                    'codes_ex' => $this->splitCodes((string) ($row['CODES_EX'] ?? '')),
                    'codes_ant' => $this->splitCodes((string) ($row['CODES_ANT'] ?? '')),
                    'codes_ex_compat' => $this->splitCodes((string) ($row['CODES_EX_COMPAT'] ?? '')),
                    'titre' => trim((string) ($row['TITRE'] ?? '')),
                    'code_lf_financement' => trim((string) ($row['CODE_LF_FINANCEMENT'] ?? '')),
                    'ordre' => (int) ($row['ORDRE'] ?? 0),
                ];
            }
            usort($out, static fn (array $a, array $b): int => $a['ordre'] <=> $b['ordre']);

            return $out !== [] ? $out : $defaut;
        } catch (\Throwable) {
            return $defaut;
        }
    }

    /**
     * @param list<array{nature: int, regle: string, libelle: string}> $defaut
     * @param array<string, array{version: ?int, empreinte: ?string}> $versions
     *
     * @return list<array{nature: int, regle: string, libelle: string}>
     */
    private function chargerNaturesRegles(\DateTimeImmutable $date, array $defaut, array &$versions): array
    {
        try {
            $rows = $this->lecteur->lignesValeurs('EXEC_NATURES_REGLES', $date);
            $versions['EXEC_NATURES_REGLES'] = $this->metaVersion('EXEC_NATURES_REGLES', $date);
            if ($rows === []) {
                return $defaut;
            }
            $out = [];
            foreach ($rows as $row) {
                $nature = (int) preg_replace('/\D+/', '', (string) ($row['NATURE'] ?? ''));
                $regle = strtoupper(trim((string) ($row['REGLE'] ?? '')));
                if ($nature <= 0 || $regle === '') {
                    continue;
                }
                $out[] = [
                    'nature' => $nature,
                    'regle' => $regle,
                    'libelle' => trim((string) ($row['LIBELLE'] ?? '')),
                ];
            }

            return $out !== [] ? $out : $defaut;
        } catch (\Throwable) {
            return $defaut;
        }
    }

    /**
     * @param array<string, array{code: string, libelle: string, valeurs: list<int>, requetes: string}> $defaut
     * @param array<string, array{version: ?int, empreinte: ?string}> $versions
     *
     * @return array<string, array{code: string, libelle: string, valeurs: list<int>, requetes: string}>
     */
    private function chargerCategoriesRegles(\DateTimeImmutable $date, array $defaut, array &$versions): array
    {
        try {
            $rows = $this->lecteur->lignesValeurs('EXEC_CATEGORIES_REGLES', $date);
            $versions['EXEC_CATEGORIES_REGLES'] = $this->metaVersion('EXEC_CATEGORIES_REGLES', $date);
            if ($rows === []) {
                return $defaut;
            }
            $out = [];
            foreach ($rows as $row) {
                $code = strtoupper(trim((string) ($row['CODE'] ?? '')));
                if ($code === '') {
                    continue;
                }
                $valeurs = [];
                foreach (preg_split('/[,;|]/', (string) ($row['VALEURS'] ?? '')) ?: [] as $p) {
                    $p = trim($p);
                    if ($p === '' || !ctype_digit($p)) {
                        continue;
                    }
                    $valeurs[] = (int) $p;
                }
                $out[$code] = [
                    'code' => $code,
                    'libelle' => trim((string) ($row['LIBELLE'] ?? $code)),
                    'valeurs' => $valeurs,
                    'requetes' => trim((string) ($row['REQUETES'] ?? '')),
                ];
            }

            return $out !== [] ? $out : $defaut;
        } catch (\Throwable) {
            return $defaut;
        }
    }

    /**
     * @return array{version: ?int, empreinte: ?string}
     */
    private function metaVersion(string $code, \DateTimeImmutable $date): array
    {
        try {
            $version = $this->lecteur->versionEnVigueur($code, $date);
            if ($version === null) {
                return ['version' => null, 'empreinte' => null];
            }

            return [
                'version' => $version->getNumero(),
                'empreinte' => $version->getEmpreinte(),
            ];
        } catch (\Throwable) {
            return ['version' => null, 'empreinte' => null];
        }
    }

    /** @return list<string> */
    private function splitCodes(string $raw): array
    {
        $raw = str_replace(['+', ';'], ',', $raw);
        $out = [];
        foreach (explode(',', $raw) as $p) {
            $c = trim($p);
            if ($c !== '') {
                $out[] = $c;
            }
        }

        return $out;
    }

    private function boolVal(string $v): bool
    {
        return \in_array(mb_strtolower(trim($v)), ['1', 'true', 'vrai', 'oui', 'yes', 'o'], true);
    }
}
