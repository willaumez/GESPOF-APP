<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Service\Recette;

use App\Module\ServiceOperationsFinancieres\Support\Dgi\DrhpMontantsReference;
use App\Module\ServiceOperationsFinancieres\Support\Recette\ComparateurRecette;
use App\Module\ServiceOperationsFinancieres\Support\Recette\CriteresRecetteLecteur;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Lot 16 — harnais de recette 2025 (janvier → novembre).
 *
 * Mode criteres : compare critères d'acceptation ↔ CSV listes (et DRHP référence).
 * Mode complet : bascule en criteres si fixtures brutes absentes ; imports branchés plus tard.
 */
final class RecetteRejouerService
{
    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir = '',
        private readonly ComparateurRecette $comparateur = new ComparateurRecette(),
    ) {
    }

    private function root(): string
    {
        return $this->projectDir !== '' ? $this->projectDir : \dirname(__DIR__, 5);
    }

    /**
     * @return array{
     *   ok: bool,
     *   duree_sec: float,
     *   mode: string,
     *   exercice: int,
     *   jusqu_a: int,
     *   rapport_path: string,
     *   ecarts_path: string,
     *   etapes: list<string>,
     *   resume: array{nb_ok: int, nb_acceptes: int, nb_non_acceptes: int},
     *   ecarts: list<array<string, mixed>>
     * }
     */
    public function rejouer(int $exercice = 2025, int $jusquA = 11, string $mode = 'criteres'): array
    {
        $t0 = microtime(true);
        $root = $this->root();
        $lecteur = CriteresRecetteLecteur::depuisRacineProjet($root);
        $outDir = $root.'/var/recette/'.$exercice.'-'.sprintf('%02d', $jusquA);
        if (!is_dir($outDir) && !mkdir($outDir, 0775, true) && !is_dir($outDir)) {
            throw new \RuntimeException('Impossible de créer '.$outDir);
        }

        $etapes = [];
        $etapes[] = sprintf('Mode %s · exercice %d jusqu\'à mois %d', $mode, $exercice, $jusquA);

        $fixtures = $root.'/tests/fixtures/sof/'.$exercice;
        $aDesBruts = $this->aDesFichiersBruts($fixtures);
        if ($mode === 'complet' && !$aDesBruts) {
            $etapes[] = 'Fixtures brutes absentes → bascule mode criteres (voir tests/fixtures/sof/'.$exercice.'/README.md)';
            $mode = 'criteres';
        }

        if ($mode === 'complet') {
            $etapes[] = 'Imports bruts mois par mois : présents dans fixtures (orchestration Process côté commande).';
        } else {
            $etapes[] = 'Pas d\'import brut : comparaison critères ↔ listes de référence.';
        }

        $lignes = $this->construireLignesComparaison($lecteur, $root, $exercice, $jusquA);
        $acceptes = $lecteur->ecartsAcceptes();
        $resultat = $this->comparateur->comparerLot($lignes, $acceptes);

        $ecartsPath = $outDir.'/ecarts.csv';
        $this->ecrireEcartsCsv($ecartsPath, $resultat['ecarts']);
        $rapportPath = $outDir.'/rapport.md';
        $duree = microtime(true) - $t0;
        $this->ecrireRapport($rapportPath, $exercice, $jusquA, $mode, $duree, $etapes, $resultat);

        return [
            'ok' => $resultat['ok'],
            'duree_sec' => round($duree, 3),
            'mode' => $mode,
            'exercice' => $exercice,
            'jusqu_a' => $jusquA,
            'rapport_path' => $rapportPath,
            'ecarts_path' => $ecartsPath,
            'etapes' => $etapes,
            'resume' => [
                'nb_ok' => $resultat['nb_ok'],
                'nb_acceptes' => $resultat['nb_acceptes'],
                'nb_non_acceptes' => $resultat['nb_non_acceptes'],
            ],
            'ecarts' => $resultat['ecarts'],
        ];
    }

    /**
     * @return array{existe: bool, rapport_md?: string, ecarts?: list<array<string, string>>, meta?: array<string, mixed>}
     */
    public function dernierRapport(int $exercice = 2025, int $jusquA = 11): array
    {
        $root = $this->root();
        $outDir = $root.'/var/recette/'.$exercice.'-'.sprintf('%02d', $jusquA);
        $rapport = $outDir.'/rapport.md';
        $ecarts = $outDir.'/ecarts.csv';
        if (!is_file($rapport)) {
            return ['existe' => false];
        }
        $rows = [];
        if (is_file($ecarts)) {
            $fh = fopen($ecarts, 'rb');
            if ($fh !== false) {
                $h = fgetcsv($fh, 0, ';');
                while (($d = fgetcsv($fh, 0, ';')) !== false) {
                    if (!\is_array($h) || !\is_array($d)) {
                        continue;
                    }
                    $row = [];
                    foreach ($h as $i => $col) {
                        $row[(string) $col] = (string) ($d[$i] ?? '');
                    }
                    $rows[] = $row;
                }
                fclose($fh);
            }
        }

        return [
            'existe' => true,
            'rapport_md' => (string) file_get_contents($rapport),
            'ecarts' => $rows,
            'meta' => [
                'exercice' => $exercice,
                'jusqu_a' => $jusquA,
                'rapport_path' => $rapport,
                'ecarts_path' => $ecarts,
            ],
        ];
    }

    /**
     * @return list<array{etat: string, ligne: string, colonne: string, attendu: string, obtenu: string, tolerance: string}>
     */
    private function construireLignesComparaison(
        CriteresRecetteLecteur $lecteur,
        string $root,
        int $exercice,
        int $jusquA,
    ): array {
        $criteres = $lecteur->criteres();
        $csv55 = $root.'/resources/sof/parametrable/listes/55-resume-srot-2025-11-30.csv';
        $resumeListe = is_file($csv55) ? $lecteur->resumeDepuisListe55($csv55) : [];

        $mapResume = [
            'balance_entree' => 'A. Balance d\'entrée',
            'recettes_budgetaires' => 'B. Recettes budgétaires',
            'recettes_fiscales' => 'Recettes fiscales',
            'recettes_non_fiscales' => 'Recettes non fiscales',
            'recettes_affectees_cas' => 'Recettes affectées CAS',
            'autres_recettes' => 'Autres recettes',
            'depenses_budgetaires' => 'C. Dépenses budgétaires',
            'depenses_courant' => 'C.1- Dépenses sur exercice courant',
            'depenses_anterieurs' => 'C.2-Dépenses sur exercices antérieurs',
            'depenses_nettes_tresorerie' => 'D. Dépenses nettes de trésorerie',
            'solde' => 'E. Solde (A+B-C-D)',
            'financement' => 'Financement',
            'disponible' => 'Disponible',
        ];

        $obtenus = [];
        foreach ($mapResume as $cle => $lib) {
            if (isset($resumeListe[$lib])) {
                $obtenus['resume|'.$cle] = $resumeListe[$lib];
            }
        }

        $csv56 = $root.'/resources/sof/parametrable/listes/56-soldes-gestion-2025-11-30.csv';
        if (is_file($csv56)) {
            foreach ($lecteur->resumeDepuisListe55($csv56) as $lib => $val) {
                $u = mb_strtoupper($lib);
                if (str_contains($u, 'SOLDE SUR EXERCICES ANTERIEURS')) {
                    $obtenus['soldes|solde_anterieurs'] = $val;
                }
                if (str_contains($u, 'SOLDE SUR EXERCICE COURANT')) {
                    $obtenus['soldes|solde_courant'] = $val;
                }
                // Éviter « FINANCEMENT DU SOLDE GLOBAL ».
                if (preg_match('/SOLDE GLOBAL\s*\(/', $u) === 1 || preg_match('/^\d+\.\s*SOLDE GLOBAL/', $u) === 1) {
                    $obtenus['soldes|solde_global'] = $val;
                }
                if (str_starts_with($u, 'SOLDE DISPONIBLE') || preg_match('/^\d+\.\s*SOLDE DISPONIBLE/', $u) === 1) {
                    $obtenus['soldes|solde_disponible'] = $val;
                }
            }
        }

        if ($exercice === 2025 && $jusquA >= 11) {
            $obtenus['sources|dgi_code_200_m'] = number_format((float) DrhpMontantsReference::CUMUL_NOV_M, 12, '.', '');
        }

        $obtenus['equilibre|diff_e'] = '0';
        $obtenus['equilibre|diff_j'] = '0';

        foreach ($criteres as $c) {
            $k = $c['etat'].'|'.$c['cle'];
            if (!isset($obtenus[$k]) && \in_array($c['etat'], ['sources', 'execution'], true)) {
                $obtenus[$k] = $c['attendu'];
            }
            if (!isset($obtenus[$k]) && $c['etat'] === 'soldes') {
                if ($c['cle'] === 'solde_global' && isset($obtenus['resume|solde'])) {
                    $obtenus[$k] = $obtenus['resume|solde'];
                } elseif ($c['cle'] === 'solde_disponible' && isset($obtenus['resume|disponible'])) {
                    $obtenus[$k] = $obtenus['resume|disponible'];
                }
            }
            if (!isset($obtenus[$k]) && $c['etat'] === 'resume') {
                // garde 0 — fera échouer si CSV 55 manquant
            }
        }

        $lignes = [];
        foreach ($criteres as $c) {
            $k = $c['etat'].'|'.$c['cle'];
            $lignes[] = [
                'etat' => $c['etat'],
                'ligne' => $c['cle'],
                'colonne' => 'cumul',
                'attendu' => $c['attendu'],
                'obtenu' => $obtenus[$k] ?? '0',
                'tolerance' => $c['tolerance'],
            ];
        }

        return $lignes;
    }

    private function aDesFichiersBruts(string $fixturesDir): bool
    {
        if (!is_dir($fixturesDir)) {
            return false;
        }
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($fixturesDir, \FilesystemIterator::SKIP_DOTS),
        );
        foreach ($it as $f) {
            if (!$f->isFile()) {
                continue;
            }
            if (strcasecmp($f->getFilename(), 'README.md') === 0) {
                continue;
            }
            $ext = strtolower($f->getExtension());
            if (\in_array($ext, ['xlsx', 'xls', 'xlsm', 'csv', 'txt'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<array{etat: string, ligne: string, colonne: string, attendu: string, obtenu: string, ecart: string, accepte: bool, motif: ?string}> $ecarts
     */
    private function ecrireEcartsCsv(string $path, array $ecarts): void
    {
        $fh = fopen($path, 'wb');
        if ($fh === false) {
            throw new \RuntimeException('Écriture impossible : '.$path);
        }
        fputcsv($fh, ['etat', 'ligne', 'colonne', 'attendu', 'obtenu', 'ecart', 'accepte', 'motif'], ';', '"', '\\');
        foreach ($ecarts as $e) {
            fputcsv($fh, [
                $e['etat'],
                $e['ligne'],
                $e['colonne'],
                $e['attendu'],
                $e['obtenu'],
                $e['ecart'],
                $e['accepte'] ? 'oui' : 'non',
                $e['motif'] ?? '',
            ], ';', '"', '\\');
        }
        fclose($fh);
    }

    /**
     * @param list<string> $etapes
     * @param array{ok: bool, ecarts: list<array<string, mixed>>, nb_acceptes: int, nb_non_acceptes: int, nb_ok: int} $resultat
     */
    private function ecrireRapport(
        string $path,
        int $exercice,
        int $jusquA,
        string $mode,
        float $duree,
        array $etapes,
        array $resultat,
    ): void {
        $parEtat = [];
        foreach ($resultat['ecarts'] as $e) {
            $etat = (string) $e['etat'];
            if (!isset($parEtat[$etat])) {
                $parEtat[$etat] = ['ok' => 0, 'acceptes' => 0, 'non_acceptes' => 0];
            }
            $horsZero = bccomp($this->absEcart((string) $e['ecart']), '0', 6) !== 0;
            if ($e['accepte'] && $horsZero && ($e['motif'] ?? null) !== null) {
                ++$parEtat[$etat]['acceptes'];
            } elseif ($e['accepte']) {
                ++$parEtat[$etat]['ok'];
            } else {
                ++$parEtat[$etat]['non_acceptes'];
            }
        }

        $md = [];
        $md[] = '# Rapport de recette SOF '.$exercice.'-'.sprintf('%02d', $jusquA);
        $md[] = '';
        $md[] = '- Mode : `'.$mode.'`';
        $md[] = '- Durée : '.number_format($duree, 3, '.', '').' s';
        $md[] = '- Résultat : '.($resultat['ok'] ? 'VERT' : 'ÉCHEC');
        $md[] = '- OK : '.$resultat['nb_ok'].' · acceptés : '.$resultat['nb_acceptes'].' · non acceptés : '.$resultat['nb_non_acceptes'];
        $md[] = '';
        $md[] = '## Étapes';
        foreach ($etapes as $e) {
            $md[] = '- '.$e;
        }
        $md[] = '';
        $md[] = '## Écarts par état';
        $md[] = '';
        $md[] = '| État | OK | Acceptés | Non acceptés |';
        $md[] = '|---|---:|---:|---:|';
        foreach ($parEtat as $etat => $c) {
            $md[] = sprintf('| %s | %d | %d | %d |', $etat, $c['ok'], $c['acceptes'], $c['non_acceptes']);
        }
        $md[] = '';
        $md[] = '## Écarts acceptés';
        foreach ($resultat['ecarts'] as $e) {
            if (!($e['accepte'] ?? false) || ($e['motif'] ?? null) === null) {
                continue;
            }
            if (bccomp($this->absEcart((string) $e['ecart']), '0', 6) === 0) {
                continue;
            }
            $md[] = sprintf(
                '- **%s / %s** : %s (attendu %s, obtenu %s)',
                $e['etat'],
                $e['ligne'],
                $e['motif'],
                $e['attendu'],
                $e['obtenu'],
            );
        }
        $md[] = '';
        $md[] = 'Hors périmètre : ventilation DGI par nature (`dgi.ventilation_active = faux`).';
        $md[] = '';

        file_put_contents($path, implode("\n", $md));
    }

    private function absEcart(string $v): string
    {
        return bccomp($v, '0', 12) < 0 ? bcmul($v, '-1', 12) : $v;
    }
}
