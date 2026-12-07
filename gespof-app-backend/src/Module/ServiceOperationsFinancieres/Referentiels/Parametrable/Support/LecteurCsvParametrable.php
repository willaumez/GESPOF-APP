<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support;

use App\Module\ServiceOperationsFinancieres\Enum\OrigineCasTest;
use App\Module\ServiceOperationsFinancieres\Enum\RoleColonneReferentiel;
use App\Module\ServiceOperationsFinancieres\Enum\TypeColonneReferentiel;
use App\Module\ServiceOperationsFinancieres\Enum\VarianteRegle;
use App\Shared\Exception\DonneesInvalidesException;

/**
 * Lecture des CSV du paquet `resources/sof/parametrable/`.
 */
final class LecteurCsvParametrable
{
    /** @var array<string, list<DefinitionColonne>>|null */
    private ?array $definitionsCache = null;

    public function __construct(
        private readonly string $dossier,
    ) {
    }

    public static function depuisRacineProjet(?string $dossier = null): self
    {
        $base = $dossier ?? \dirname(__DIR__, 6).'/resources/sof/parametrable';

        return new self($base);
    }

    /**
     * @return array<string, list<DefinitionColonne>>
     */
    public function definitions(): array
    {
        if ($this->definitionsCache !== null) {
            return $this->definitionsCache;
        }
        $lignes = $this->lire('definitions.csv');
        $parTable = [];
        $meta = [];
        foreach ($lignes as $l) {
            $table = strtoupper(trim((string) ($l['table'] ?? '')));
            if ($table === '') {
                continue;
            }
            if (!isset($meta[$table])) {
                $meta[$table] = [
                    'libelle' => trim((string) ($l['libelle'] ?? $table)),
                    'source_macro' => trim((string) ($l['source_macro'] ?? '')),
                ];
            } elseif (trim((string) ($l['libelle'] ?? '')) !== '') {
                $meta[$table]['libelle'] = trim((string) $l['libelle']);
            }
            $colonne = trim((string) ($l['colonne'] ?? ''));
            if ($colonne === '') {
                continue;
            }
            $role = RoleColonneReferentiel::from(strtoupper(trim((string) ($l['role'] ?? 'ENTREE'))));
            $type = TypeColonneReferentiel::from(strtolower(trim((string) ($l['type'] ?? 'texte'))));
            $expr = trim((string) ($l['expression'] ?? ''));
            $parTable[$table][] = new DefinitionColonne(
                code: $colonne,
                role: $role,
                type: $type,
                expression: $expr !== '' ? $expr : null,
                ordre: (int) ($l['ordre'] ?? 0),
            );
        }
        $this->metaTables = $meta;
        $this->definitionsCache = $parTable;

        return $parTable;
    }

    /** @var array<string, array{libelle: string, source_macro: string}> */
    private array $metaTables = [];

    /**
     * @return array{libelle: string, source_macro: string}
     */
    public function metaTable(string $code): array
    {
        if ($this->metaTables === []) {
            $this->definitions();
        }

        return $this->metaTables[strtoupper($code)] ?? ['libelle' => $code, 'source_macro' => ''];
    }

    /**
     * @return list<RegleDecision>
     */
    public function regles(string $table): array
    {
        $defs = $this->definitions()[strtoupper($table)] ?? [];
        $codesCols = array_map(static fn (DefinitionColonne $c): string => $c->code, $defs);
        $lignes = $this->lire(sprintf('tables/%s.csv', strtoupper($table)));
        $regles = [];
        foreach ($lignes as $l) {
            $cellules = [];
            foreach ($codesCols as $code) {
                $cellules[$code] = (string) ($l[$code] ?? '');
            }
            $priorite = (int) ($l['priorite'] ?? 0);
            $regles[] = new RegleDecision(
                priorite: $priorite,
                variante: VarianteRegle::from(strtoupper(trim((string) ($l['variante'] ?? 'TOUTES')))),
                cellules: $cellules,
                motif: ($l['motif'] ?? '') !== '' ? (string) $l['motif'] : null,
                cle: sprintf('%05d', $priorite),
            );
        }
        usort($regles, static fn (RegleDecision $a, RegleDecision $b): int => $a->priorite <=> $b->priorite);

        return $regles;
    }

    public function compilerTable(string $table): TableDecision
    {
        $code = strtoupper($table);
        $defs = $this->definitions()[$code] ?? throw new DonneesInvalidesException("Table inconnue : $code");

        return new TableDecision($code, $defs, $this->regles($code));
    }

    /**
     * @return list<array{origine: OrigineCasTest, variante: VarianteRegle, entrees: array<string, mixed>, attendu: array<string, string>}>
     */
    public function casTest(string $table): array
    {
        $code = strtoupper($table);
        $defs = $this->definitions()[$code] ?? [];
        $entreesCols = [];
        $sortiesCols = [];
        foreach ($defs as $d) {
            if ($d->role === RoleColonneReferentiel::ENTREE) {
                $entreesCols[] = $d->code;
            }
            if ($d->role === RoleColonneReferentiel::SORTIE) {
                $sortiesCols[] = $d->code;
            }
        }
        $lignes = $this->lire(sprintf('cas-test/%s.csv', $code));
        $cas = [];
        foreach ($lignes as $l) {
            $entrees = [];
            foreach ($entreesCols as $c) {
                $entrees[$c] = $this->casterEntree($l[$c] ?? '', $defs, $c);
            }
            $attendu = [];
            foreach ($sortiesCols as $s) {
                $cle = 'attendu_'.$s;
                $attendu[$s] = (string) ($l[$cle] ?? '');
            }
            $cas[] = [
                'origine' => OrigineCasTest::from(strtoupper(trim((string) ($l['origine'] ?? 'GENERE')))),
                'variante' => VarianteRegle::from(strtoupper(trim((string) ($l['variante'] ?? 'COMPAT')))),
                'entrees' => $entrees,
                'attendu' => $attendu,
            ];
        }

        return $cas;
    }

    /**
     * @return list<EtapeChaine>
     */
    public function chaines(?string $nom = null): array
    {
        $lignes = $this->lire('chaines.csv');
        $etapes = [];
        foreach ($lignes as $l) {
            $chaine = trim((string) ($l['chaine'] ?? ''));
            if ($chaine === '' || ($nom !== null && $chaine !== $nom)) {
                continue;
            }
            $etapes[] = new EtapeChaine(
                etape: (int) ($l['etape'] ?? 0),
                table: strtoupper(trim((string) ($l['table'] ?? ''))),
                mappingEntrees: ChaineFlechageMoteur::parserMapping((string) ($l['entrees'] ?? '')),
                sortie: trim((string) ($l['sortie'] ?? '')),
                condition: ($l['condition'] ?? '') !== '' ? trim((string) $l['condition']) : null,
            );
        }

        return $etapes;
    }

    /**
     * @return list<string>
     */
    public function nomsChaines(): array
    {
        $noms = [];
        foreach ($this->lire('chaines.csv') as $l) {
            $c = trim((string) ($l['chaine'] ?? ''));
            if ($c !== '') {
                $noms[$c] = true;
            }
        }

        return array_keys($noms);
    }

    /**
     * @return list<array<string, string>>
     */
    public function chaine2025(string $fichier): array
    {
        return $this->lire(sprintf('chaines-2025/%s.csv', $fichier));
    }

    public function dossier(): string
    {
        return $this->dossier;
    }

    /**
     * @param list<DefinitionColonne> $defs
     */
    private function casterEntree(mixed $brut, array $defs, string $code): mixed
    {
        $type = TypeColonneReferentiel::TEXTE;
        foreach ($defs as $d) {
            if ($d->code === $code) {
                $type = $d->type;
                break;
            }
        }
        $s = trim((string) $brut);
        if ($s === '') {
            return match ($type) {
                TypeColonneReferentiel::ENTIER, TypeColonneReferentiel::DECIMAL, TypeColonneReferentiel::MONTANT => '',
                TypeColonneReferentiel::BOOLEEN => '',
                default => '',
            };
        }

        return match ($type) {
            TypeColonneReferentiel::ENTIER => is_numeric($s) ? (int) $s : $s,
            TypeColonneReferentiel::DECIMAL, TypeColonneReferentiel::MONTANT => is_numeric($s) ? (float) $s : $s,
            TypeColonneReferentiel::BOOLEEN => \in_array(mb_strtolower($s), ['1', 'true', 'vrai', 'oui'], true),
            default => $s,
        };
    }

    /**
     * @return list<array<string, string|null>>
     */
    private function lire(string $relatif): array
    {
        $chemin = $this->dossier.\DIRECTORY_SEPARATOR.str_replace('/', \DIRECTORY_SEPARATOR, $relatif);
        if (!is_file($chemin)) {
            throw new DonneesInvalidesException(sprintf('Fichier introuvable : %s', $chemin));
        }
        $fh = fopen($chemin, 'rb');
        if ($fh === false) {
            throw new DonneesInvalidesException(sprintf('Impossible d\'ouvrir %s', $chemin));
        }
        try {
            $entete = fgetcsv($fh, 0, ';', '"', '\\');
            if ($entete === false) {
                return [];
            }
            $entete = array_map(static fn ($h) => trim((string) $h), $entete);
            $lignes = [];
            while (($row = fgetcsv($fh, 0, ';', '"', '\\')) !== false) {
                if ($row === [null] || $row === false) {
                    continue;
                }
                $assoc = [];
                foreach ($entete as $i => $cle) {
                    $assoc[$cle] = $row[$i] ?? null;
                }
                $lignes[] = $assoc;
            }

            return $lignes;
        } finally {
            fclose($fh);
        }
    }
}
