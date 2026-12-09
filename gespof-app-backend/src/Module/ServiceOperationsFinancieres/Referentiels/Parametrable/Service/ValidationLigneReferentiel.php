<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service;

use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\Referentiel;
use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\ReferentielColonne;
use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\ReferentielLigne;
use App\Module\ServiceOperationsFinancieres\Enum\NatureReferentiel;
use App\Module\ServiceOperationsFinancieres\Enum\RoleColonneReferentiel;
use App\Module\ServiceOperationsFinancieres\Enum\TypeColonneReferentiel;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository\ReferentielLigneRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository\ReferentielRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\CelluleCondition;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\ExpressionDerivee;
use App\Shared\Exception\DonneesInvalidesException;

/**
 * Validation structurelle des lignes de référentiel paramétrable.
 */
class ValidationLigneReferentiel
{
    public function __construct(
        private readonly ReferentielRepository $referentielRepository,
        private readonly ReferentielLigneRepository $ligneRepository,
    ) {
    }

    /**
     * @param list<ReferentielColonne> $colonnes
     * @param array<string, mixed>     $valeurs
     */
    public function validerLigne(Referentiel $referentiel, array $colonnes, array $valeurs, ?ReferentielLigne $ligne = null): string
    {
        $codesDeclares = [];
        foreach ($colonnes as $col) {
            $codesDeclares[$col->getCode()] = $col;
        }

        $meta = ['priorite' => true, 'variante' => true, 'motif' => true, 'libelle' => true, 'actif' => true, 'ordre' => true];
        foreach (array_keys($valeurs) as $cle) {
            if (isset($meta[$cle])) {
                continue;
            }
            if (!isset($codesDeclares[$cle])) {
                throw new DonneesInvalidesException(sprintf(
                    'Colonne « %s » non déclarée. Ajoutez-la dans la structure du référentiel.',
                    $cle,
                ));
            }
        }

        return match ($referentiel->getNature()) {
            NatureReferentiel::TABLE_DECISION => $this->validerLigneTableDecision($colonnes, $valeurs),
            default => $this->validerLigneListe($referentiel, $colonnes, $valeurs, $ligne),
        };
    }

    public function construireCleListe(Referentiel $referentiel, array $colonnes, array $valeurs): string
    {
        $cles = $referentiel->getColonnesCle();
        if ($cles === []) {
            foreach ($colonnes as $col) {
                if ($col->getRole() === RoleColonneReferentiel::CLE) {
                    $cles[] = $col->getCode();
                }
            }
        }
        if ($cles === []) {
            throw new DonneesInvalidesException('Aucune colonne clé déclarée pour ce référentiel.');
        }

        $parties = [];
        foreach ($cles as $code) {
            $parties[] = (string) ($valeurs[$code] ?? '');
        }

        return implode('|', $parties);
    }

    public function construireCleRegle(int $priorite): string
    {
        return sprintf('%05d', $priorite);
    }

    /**
     * @param list<ReferentielColonne> $colonnes
     * @param array<string, mixed>     $valeurs
     */
    private function validerLigneTableDecision(array $colonnes, array $valeurs): string
    {
        $priorite = $valeurs['priorite'] ?? null;
        if (!is_numeric($priorite)) {
            throw new DonneesInvalidesException('Priorité obligatoire pour une règle de table de décision.');
        }

        $priorite = (int) $priorite;
        $sortiesVides = true;

        foreach ($colonnes as $col) {
            $code = $col->getCode();
            $contenu = array_key_exists($code, $valeurs) ? (string) $valeurs[$code] : '';

            if ($col->getRole() === RoleColonneReferentiel::ENTREE
                || $col->getRole() === RoleColonneReferentiel::DERIVEE) {
                if ($col->getRole() === RoleColonneReferentiel::DERIVEE && $col->getExpression() !== null) {
                    continue;
                }
                CelluleCondition::validerSyntaxe($contenu);
            }

            if ($col->getRole() === RoleColonneReferentiel::SORTIE && trim($contenu) !== '') {
                $sortiesVides = false;
            }
        }

        if ($sortiesVides) {
            throw new DonneesInvalidesException('Au moins une colonne de sortie doit être renseignée.');
        }

        return $this->construireCleRegle($priorite);
    }

    /**
     * @param list<ReferentielColonne> $colonnes
     * @param array<string, mixed>     $valeurs
     */
    private function validerLigneListe(
        Referentiel $referentiel,
        array $colonnes,
        array $valeurs,
        ?ReferentielLigne $ligne,
    ): string {
        foreach ($colonnes as $col) {
            $code = $col->getCode();
            $present = array_key_exists($code, $valeurs);
            $brut = $present ? $valeurs[$code] : null;

            if ($col->isObligatoire() && ($brut === null || (is_string($brut) && trim($brut) === ''))) {
                throw new DonneesInvalidesException(sprintf('Colonne « %s » obligatoire.', $code));
            }

            if (!$present || $brut === null || (is_string($brut) && trim($brut) === '')) {
                continue;
            }

            self::validerType($col->getType(), $brut, $code);
            $this->validerValeursAutorisees($col, $brut);

            if ($col->getType() === TypeColonneReferentiel::REFERENCE && $col->getReferentielCible() !== null) {
                $cleCible = (string) $brut;
                $refCible = $col->getReferentielCible();
                $existe = $this->ligneRepository->createQueryBuilder('l')
                    ->select('1')
                    ->join('l.version', 'v')
                    ->join('v.referentiel', 'r')
                    ->where('r = :ref')
                    ->andWhere('l.cle = :cle')
                    ->andWhere('v.statut = :publiee')
                    ->setParameter('ref', $refCible)
                    ->setParameter('cle', $cleCible)
                    ->setParameter('publiee', 'PUBLIEE')
                    ->setMaxResults(1)
                    ->getQuery()
                    ->getOneOrNullResult();
                if ($existe === null) {
                    throw new DonneesInvalidesException(sprintf(
                        'Référence « %s » introuvable dans %s.',
                        $cleCible,
                        $refCible->getCode(),
                    ));
                }
            }
        }

        $cle = $this->construireCleListe($referentiel, $colonnes, $valeurs);
        if ($ligne !== null && $ligne->getCle() === $cle) {
            return $cle;
        }

        return $cle;
    }

    private static function validerType(TypeColonneReferentiel $type, mixed $valeur, string $code): void
    {
        $s = is_bool($valeur) ? ($valeur ? 'vrai' : 'faux') : trim((string) $valeur);

        match ($type) {
            TypeColonneReferentiel::ENTIER => !is_numeric($s)
                ? throw new DonneesInvalidesException(sprintf('« %s » : entier attendu.', $code))
                : null,
            TypeColonneReferentiel::DECIMAL, TypeColonneReferentiel::MONTANT => !is_numeric($s)
                ? throw new DonneesInvalidesException(sprintf('« %s » : nombre attendu.', $code))
                : null,
            TypeColonneReferentiel::BOOLEEN => !\in_array(mb_strtolower($s), ['0', '1', 'true', 'false', 'vrai', 'faux', 'oui', 'non'], true)
                ? throw new DonneesInvalidesException(sprintf('« %s » : booléen attendu.', $code))
                : null,
            TypeColonneReferentiel::DATE => strtotime($s) === false
                ? throw new DonneesInvalidesException(sprintf('« %s » : date invalide.', $code))
                : null,
            default => null,
        };
    }

    private function validerValeursAutorisees(ReferentielColonne $col, mixed $valeur): void
    {
        $autorisees = $col->getValeursAutorisees();
        if ($autorisees === null || $autorisees === []) {
            return;
        }
        $s = trim((string) $valeur);
        $normalisees = array_map(static fn (mixed $v): string => trim((string) $v), $autorisees);
        if (!\in_array($s, $normalisees, true)) {
            throw new DonneesInvalidesException(sprintf(
                'Valeur « %s » hors liste pour la colonne « %s ».',
                $s,
                $col->getCode(),
            ));
        }
    }

    public function validerExpressionDerivee(string $expression): void
    {
        ExpressionDerivee::validerSyntaxe($expression);
    }
}