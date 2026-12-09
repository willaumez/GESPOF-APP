<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service;

use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\Referentiel;
use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\ReferentielVersion;
use App\Module\ServiceOperationsFinancieres\Enum\VarianteRegle;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\TableDecision;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\Valeur;
use Doctrine\DBAL\Connection;

/**
 * Non-régression sur les cas de test en base (lecture DBAL flux).
 */
class NonRegressionService
{
    private const MAX_ECARTS_AFFICHES = 200;

    public function __construct(
        private readonly Connection $connection,
        private readonly ReferentielLecteur $lecteur,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function executer(ReferentielVersion $version, ?TableDecision $table = null): array
    {
        $ref = $version->getReferentiel();
        $table ??= $this->lecteur->compiler($version);

        $prioritesCouvertes = [];
        $parOrigine = [];
        $ecarts = [];
        $ecartsIds = [];
        $total = 0;
        $identiques = 0;

        $sql = <<<'SQL'
            SELECT id, entrees, sortie_attendue, parametres, variante, origine
            FROM sof_referentiel_cas_test
            WHERE referentiel_id = :ref
            ORDER BY id
        SQL;
        $stmt = $this->connection->executeQuery($sql, ['ref' => $ref->getId()]);

        while ($row = $stmt->fetchAssociative()) {
            ++$total;
            $entrees = json_decode((string) $row['entrees'], true, 512, JSON_THROW_ON_ERROR);
            $attendu = json_decode((string) $row['sortie_attendue'], true, 512, JSON_THROW_ON_ERROR);
            $params = $row['parametres'] !== null
                ? json_decode((string) $row['parametres'], true, 512, JSON_THROW_ON_ERROR)
                : [];
            $variante = VarianteRegle::from((string) $row['variante']);
            $origine = (string) $row['origine'];

            $res = $table->appliquer($entrees, $variante, is_array($params) ? $params : []);
            if ($res->priorite !== null) {
                $prioritesCouvertes[$res->priorite] = true;
            }

            $ecart = false;
            foreach ($attendu as $col => $att) {
                $obtenu = $res->sorties[$col] ?? '';
                if (Valeur::normaliser($obtenu) !== Valeur::normaliser((string) $att)) {
                    $ecart = true;
                    break;
                }
            }

            if ($ecart) {
                $ecartsIds[] = (int) $row['id'];
                if (\count($ecarts) < self::MAX_ECARTS_AFFICHES) {
                    $ecarts[] = [
                        'id' => (int) $row['id'],
                        'origine' => $origine,
                        'entrees' => $entrees,
                        'obtenu' => $res->sorties,
                        'attendu' => $attendu,
                        'priorite' => $res->priorite,
                    ];
                }
                $parOrigine[$origine]['ecarts'] = ($parOrigine[$origine]['ecarts'] ?? 0) + 1;
            } else {
                ++$identiques;
                $parOrigine[$origine]['identiques'] = ($parOrigine[$origine]['identiques'] ?? 0) + 1;
            }
        }

        $reglesJamaisDeclenchees = $this->reglesNonCouvertes($table, $prioritesCouvertes);

        return [
            'total' => $total,
            'identiques' => $identiques,
            'ecarts' => $total - $identiques,
            'par_origine' => $parOrigine,
            'regles_non_couvertes' => $reglesJamaisDeclenchees,
            'ecarts_detail' => $ecarts,
            'ecarts_ids' => $ecartsIds,
        ];
    }

    /**
     * Rejoue les cas de test d'une table avec deux versions (« avant », « après ») : nombre de
     * cas dont une sortie change, et les premiers exemples.
     *
     * @return array{total: int, changent: int, exemples: list<array{entrees: array<string, mixed>, avant: array<string, string>, apres: array<string, string>}>}
     */
    public function comparer(Referentiel $referentiel, TableDecision $avant, TableDecision $apres, int $maxExemples = 6): array
    {
        $sql = <<<'SQL'
            SELECT entrees, parametres, variante
            FROM sof_referentiel_cas_test
            WHERE referentiel_id = :ref
            ORDER BY id
        SQL;
        $stmt = $this->connection->executeQuery($sql, ['ref' => $referentiel->getId()]);

        $total = 0;
        $changent = 0;
        $exemples = [];
        while ($row = $stmt->fetchAssociative()) {
            ++$total;
            $entrees = json_decode((string) $row['entrees'], true, 512, JSON_THROW_ON_ERROR);
            $params = $row['parametres'] !== null
                ? json_decode((string) $row['parametres'], true, 512, JSON_THROW_ON_ERROR)
                : [];
            $variante = VarianteRegle::from((string) $row['variante']);
            $params = is_array($params) ? $params : [];

            $a = $avant->appliquer($entrees, $variante, $params)->sorties;
            $b = $apres->appliquer($entrees, $variante, $params)->sorties;
            if (self::memesSorties($a, $b)) {
                continue;
            }
            ++$changent;
            if (\count($exemples) < $maxExemples) {
                $exemples[] = ['entrees' => $entrees, 'avant' => $a, 'apres' => $b];
            }
        }

        return ['total' => $total, 'changent' => $changent, 'exemples' => $exemples];
    }

    /**
     * @param array<string, mixed> $a
     * @param array<string, mixed> $b
     */
    private static function memesSorties(array $a, array $b): bool
    {
        foreach ($a + $b as $col => $_) {
            if (Valeur::normaliser($a[$col] ?? '') !== Valeur::normaliser($b[$col] ?? '')) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<int, true> $couvertes
     *
     * @return list<int>
     */
    private function reglesNonCouvertes(TableDecision $table, array $couvertes): array
    {
        $manquantes = [];
        foreach ($table->regles as $regle) {
            if (!isset($couvertes[$regle->priorite])) {
                $manquantes[] = $regle->priorite;
            }
        }
        sort($manquantes);

        return $manquantes;
    }

    /**
     * Met à jour les sorties attendues des cas en écart (DBAL).
     *
     * @param list<int> $idsCas
     */
    public function accepterEcarts(Referentiel $referentiel, array $idsCas, string $motif, TableDecision $table): int
    {
        if ($idsCas === []) {
            return 0;
        }
        $maj = 0;
        foreach ($idsCas as $id) {
            $row = $this->connection->fetchAssociative(
                'SELECT entrees, parametres, variante FROM sof_referentiel_cas_test WHERE id = :id AND referentiel_id = :ref',
                ['id' => $id, 'ref' => $referentiel->getId()],
            );
            if ($row === false) {
                continue;
            }
            $entrees = json_decode((string) $row['entrees'], true, 512, JSON_THROW_ON_ERROR);
            $params = $row['parametres'] !== null
                ? json_decode((string) $row['parametres'], true, 512, JSON_THROW_ON_ERROR)
                : [];
            $variante = VarianteRegle::from((string) $row['variante']);
            $res = $table->appliquer($entrees, $variante, is_array($params) ? $params : []);

            $this->connection->executeStatement(
                'UPDATE sof_referentiel_cas_test SET sortie_attendue = :sortie, motif = :motif WHERE id = :id',
                [
                    'sortie' => json_encode($res->sorties, JSON_THROW_ON_ERROR),
                    'motif' => $motif,
                    'id' => $id,
                ],
            );
            ++$maj;
        }

        return $maj;
    }

    /**
     * @return list<int>
     */
    public function idsEcarts(Referentiel $referentiel, ReferentielVersion $version): array
    {
        $rapport = $this->executer($version);

        return array_map(static fn (array $e): int => (int) $e['id'], $rapport['ecarts_detail']);
    }
}