<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Format;

use App\Module\ServiceOperationsFinancieres\Imports\Format\Enum\ModeFeuilleImport;
use App\Module\ServiceOperationsFinancieres\Imports\Format\Enum\TypeColonneImport;
use App\Shared\Exception\DonneesInvalidesException;

final class LecteurFichierExcelImport
{
    public function __construct(
        private readonly ControleEnTetesImport $controleEnTetesImport,
        private readonly LecteurExcelEnContinu $lecteurExcel,
    ) {
    }

    /**
     * Contrôle des en-têtes, nombre de lignes, aperçu, anomalies et total des montants, en une seule
     * lecture du fichier (en continu).
     *
     * @return array{
     *   controle: array<string, mixed>,
     *   nb_lignes: int,
     *   apercu: list<array<string, mixed>>,
     *   anomalies: list<array<string, mixed>>,
     *   montant_total: string
     * }
     */
    public function analyser(string $cheminFichier, FormatImportDefinition $format): array
    {
        $controle = null;
        $nb = 0;
        $apercu = [];
        $anomalies = [];
        $total = '0.00';
        foreach ($this->lignesFormat($cheminFichier, $format, $controle) as $ligne) {
            $illisibles = $ligne['_dates_illisibles'] ?? [];
            unset($ligne['_dates_illisibles']);
            foreach ($illisibles as $d) {
                if (\count($anomalies) < 200) {
                    $anomalies[] = ['ligne' => $ligne['_ligne'], 'colonne' => $d['colonne'], 'severite' => 'erreur', 'message' => sprintf('Date illisible « %s ».', $d['valeur'])];
                }
            }
            ++$nb;
            if (\count($apercu) < 20) {
                $apercu[] = $ligne;
            }
            if (\count($anomalies) < 200) {
                $anomalies = array_merge($anomalies, $this->anomaliesLigne($format, $ligne));
            }
            $total = bcadd($total, $this->montantsLigne($format, $ligne), 2);
        }
        if ($controle === null) {
            throw new DonneesInvalidesException('Aucune feuille exploitable dans le fichier.');
        }

        if (!$controle['valide']) {
            return [
                'controle' => $controle,
                'nb_lignes' => 0,
                'apercu' => [],
                'anomalies' => [],
                'montant_total' => '0.00',
            ];
        }

        return [
            'controle' => $controle,
            'nb_lignes' => $nb,
            'apercu' => $apercu,
            'anomalies' => \array_slice($anomalies, 0, 200),
            'montant_total' => $total,
        ];
    }

    /**
     * Lecture complète (validation import métier, hors jeton d'aperçu), en une seule lecture du fichier.
     * Une date illisible fait refuser l'import (n° de ligne, colonne, valeur), sauf pour un appelant qui
     * rejette lui-même ces lignes ($datesIllisiblesGardees : la valeur lue est rendue telle quelle).
     *
     * @return list<array<string, mixed>>
     */
    public function lireComplet(string $cheminFichier, FormatImportDefinition $format, bool $datesIllisiblesGardees = false): array
    {
        $controle = null;
        $lignes = [];
        $illisibles = [];
        foreach ($this->lignesFormat($cheminFichier, $format, $controle) as $ligne) {
            foreach ($ligne['_dates_illisibles'] ?? [] as $d) {
                $illisibles[] = sprintf('ligne %d, %s « %s »', $ligne['_ligne'], $d['colonne'], $d['valeur']);
            }
            unset($ligne['_dates_illisibles']);
            $lignes[] = $ligne;
        }
        if ($controle === null) {
            throw new DonneesInvalidesException('Aucune feuille exploitable dans le fichier.');
        }
        if (!($controle['valide'] ?? false)) {
            throw new DonneesInvalidesException(
                'Colonnes obligatoires manquantes : '.implode(', ', (array) ($controle['manquantes'] ?? [])),
            );
        }
        if ($illisibles !== [] && !$datesIllisiblesGardees) {
            throw new DonneesInvalidesException(sprintf(
                '%d date(s) illisible(s) (format attendu %s ou AAAA-MM-JJ) : %s%s.',
                \count($illisibles),
                $this->formatLisible($format->formatDateTexte()),
                implode(' ; ', \array_slice($illisibles, 0, 10)),
                \count($illisibles) > 10 ? ' ; …' : '',
            ));
        }

        return $lignes;
    }

    /**
     * Lignes des feuilles retenues par le format, sous les en-têtes, avec leur n° (« _ligne »). Une
     * feuille dont les en-têtes ne sont pas valides est sautée. $controle reçoit le contrôle des
     * en-têtes de la dernière feuille lue (null si aucune).
     *
     * @param array<string, mixed>|null $controle
     *
     * @return \Generator<int, array<string, mixed>>
     */
    private function lignesFormat(string $cheminFichier, FormatImportDefinition $format, ?array &$controle): \Generator
    {
        $nomVoulu = $format->modeFeuille() === ModeFeuilleImport::NOM_EXACT ? $format->nomFeuille() : null;
        $feuilles = $nomVoulu !== null ? iterator_to_array($this->nomsFeuilles($cheminFichier), false) : [];
        $nomTrouve = $nomVoulu !== null && \in_array(true, array_map(static fn (array $f): bool => strcasecmp(trim($f['nom']), $nomVoulu) === 0, $feuilles), true);
        $ligneEnTete = max(1, $format->ligneEnTete());
        $colonnesDate = [];
        foreach ($format->colonnes() as $col) {
            if ($col->type === TypeColonneImport::DATE) {
                $colonnesDate[$col->nomCanonique] = true;
            }
        }

        foreach ($this->lecteurExcel->feuilles($cheminFichier) as $feuille) {
            $retenue = match ($format->modeFeuille()) {
                ModeFeuilleImport::TOUTES, ModeFeuilleImport::PAR_MOIS => true,
                ModeFeuilleImport::NOM_EXACT => $nomTrouve ? strcasecmp(trim($feuille['nom']), (string) $nomVoulu) === 0 : $feuille['active'],
                default => $feuille['active'],
            };
            if (!$retenue) {
                continue;
            }

            $map = null;
            foreach ($feuille['lignes'] as $numero => $row) {
                // Par mois : une feuille dont la première ligne est vide n'est pas lue.
                if ($numero === 1 && $format->modeFeuille() === ModeFeuilleImport::PAR_MOIS && $this->ligneVide($row)) {
                    break;
                }
                if ($numero < $ligneEnTete) {
                    continue;
                }
                if ($numero === $ligneEnTete) {
                    $controle = $this->controleEnTetesImport->controler($format, array_map(static fn ($c) => (string) ($c ?? ''), $row));
                    if (!$controle['valide']) {
                        break;
                    }
                    $map = $controle['map'];
                    continue;
                }
                if ($map === null || $this->ligneVide($row)) {
                    continue;
                }
                $assoc = [];
                foreach ($map as $col => $idx) {
                    $valeur = $row[$idx] ?? null;
                    if (!isset($colonnesDate[$col])) {
                        $assoc[$col] = self::texteCellule($valeur);
                        continue;
                    }
                    // Colonne de date : « AAAA-MM-JJ » (voir DateCellule) ; une valeur illisible est gardée et signalée.
                    try {
                        $assoc[$col] = DateCellule::lire($valeur, $format->formatDateTexte())?->format('Y-m-d');
                    } catch (DateIllisibleException $e) {
                        $assoc[$col] = self::texteCellule($valeur);
                        $assoc['_dates_illisibles'][] = ['colonne' => $col, 'valeur' => $e->valeur];
                    }
                }
                $assoc['_ligne'] = $numero;
                yield $assoc;
            }
        }
    }

    /**
     * Valeur rendue aux imports : du texte comme avant (ou null pour une cellule vide), mais écrit
     * simplement à partir de la valeur brute (« 2983402924 », pas « 2,983,402,924 » ; date
     * « AAAA-MM-JJ », pas « 2/28/2025 » ou « 28/02/2025 » selon le format d'affichage).
     */
    private static function texteCellule(string|int|float|bool|null $valeur): ?string
    {
        return match (true) {
            $valeur === null, $valeur === '' => null,
            \is_bool($valeur) => $valeur ? 'TRUE' : 'FALSE',
            \is_int($valeur) => (string) $valeur,
            \is_float($valeur) => self::decimal($valeur),
            default => $valeur,
        };
    }

    /** « d/m/Y » → « JJ/MM/AAAA ». */
    private function formatLisible(string $format): string
    {
        return strtr($format, ['d' => 'JJ', 'm' => 'MM', 'Y' => 'AAAA', 'j' => 'J', 'n' => 'M']);
    }

    /** Décimal sans notation scientifique ni zéros inutiles (« 1234.5 », « 2983402924 »). */
    private static function decimal(float $valeur): string
    {
        if (floor($valeur) === $valeur && abs($valeur) < 1e15) {
            return sprintf('%.0F', $valeur);
        }

        return rtrim(rtrim(sprintf('%.10F', $valeur), '0'), '.');
    }

    /**
     * Noms des feuilles (pour le mode « nom exact », qui retombe sur la feuille active si le nom
     * n'existe pas).
     *
     * @return \Generator<int, array{nom: string, active: bool}>
     */
    private function nomsFeuilles(string $cheminFichier): \Generator
    {
        foreach ($this->lecteurExcel->feuilles($cheminFichier) as $feuille) {
            yield ['nom' => $feuille['nom'], 'active' => $feuille['active']];
        }
    }

    /**
     * @param list<mixed> $row
     */
    private function ligneVide(array $row): bool
    {
        foreach ($row as $c) {
            if (trim((string) ($c ?? '')) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<string, mixed> $ligne
     *
     * @return list<array<string, mixed>>
     */
    private function anomaliesLigne(FormatImportDefinition $format, array $ligne): array
    {
        $out = [];
        $no = (int) ($ligne['_ligne'] ?? 0);
        foreach ($format->colonnes() as $col) {
            if (!\array_key_exists($col->nomCanonique, $ligne)) {
                continue;
            }
            $v = $ligne[$col->nomCanonique];
            if ($v === null || $v === '') {
                continue;
            }
            if ($col->type === TypeColonneImport::MONTANT && !$this->estMontantValide($v)) {
                $out[] = [
                    'ligne' => $no,
                    'colonne' => $col->nomCanonique,
                    'severite' => 'erreur',
                    'message' => 'Montant non numérique.',
                ];
            }
        }

        if ($format->code() === 'FICHE-COMPTE') {
            $deb = trim((string) ($ligne['DEBIT'] ?? ''));
            $cred = trim((string) ($ligne['CREDIT'] ?? ''));
            if ($deb === '' && $cred === '') {
                $out[] = [
                    'ligne' => $no,
                    'colonne' => 'DEBIT/CREDIT',
                    'severite' => 'erreur',
                    'message' => 'Débit ou crédit requis.',
                ];
            }
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $ligne
     */
    private function montantsLigne(FormatImportDefinition $format, array $ligne): string
    {
        $total = '0.00';
        foreach ($format->colonnes() as $col) {
            if ($col->type !== TypeColonneImport::MONTANT) {
                continue;
            }
            $v = $ligne[$col->nomCanonique] ?? null;
            if ($this->estMontantValide($v)) {
                $total = bcadd($total, $this->normaliserMontant($v), 2);
            }
        }

        return $total;
    }

    private function estMontantValide(mixed $v): bool
    {
        if (is_int($v) || is_float($v)) {
            return true;
        }
        $s = str_replace([' ', "\xc2\xa0"], '', (string) $v);
        $s = str_replace(',', '.', $s);

        return $s !== '' && is_numeric($s);
    }

    private function normaliserMontant(mixed $v): string
    {
        if (is_int($v) || is_float($v)) {
            return number_format((float) $v, 2, '.', '');
        }
        $s = str_replace([' ', "\xc2\xa0"], '', (string) $v);
        $s = str_replace(',', '.', $s);

        return number_format((float) $s, 2, '.', '');
    }
}