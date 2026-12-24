<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Support;

use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\RegleReglementOrdonnance as Regle;
use App\Module\ServiceOperationsFinancieres\Enum\RoleColonneReferentiel;
use App\Module\ServiceOperationsFinancieres\Enum\TypeColonneReferentiel;
use App\Module\ServiceOperationsFinancieres\Enum\VarianteRegle;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\DefinitionColonne;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\RegleDecision;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\TableDecision;

/**
 * Traduit les règles du référentiel « Règlements sur ordonnances » en table de décision REGLEMENTS,
 * avec les mêmes entrées que la table paramétrable (CATEG, TYPE, TITRE, NAT, MDR) : les chaînes
 * REGLEMENTS_ORDONNANCES et AVANCES_BUDGET l'appliquent sans changement (PHP pur).
 *
 * « Commence par 661 » se lit sur la colonne dérivée NAT3 = ent(NAT/1000), comme dans la table
 * paramétrable : une nature a 6 chiffres. Des débuts de longueurs différentes donnent une règle
 * de décision par longueur, de même priorité (la première qui s'applique gagne).
 */
final class TableReglementsCalcul
{
    public const CODE_TABLE = 'REGLEMENTS';

    /** Chiffres d'une nature. */
    public const CHIFFRES_NATURE = 6;

    /** Sortie d'une règle « Hors SROT » (pas de ligne SROT), comme dans la table paramétrable. */
    public const SORTIE_VIDE = '(vide)';

    /** Titres budgétaires couverts par les règles « Hors 1 à 6 ». */
    private const TITRES = ['1', '2', '3', '4', '5', '6'];

    /**
     * @param iterable<Regle> $regles toutes les règles ; seules les actives sont appliquées
     */
    public static function table(iterable $regles): TableDecision
    {
        $decisions = [];
        foreach ($regles as $regle) {
            if (!$regle->isActif()) {
                continue;
            }
            foreach (self::cellules($regle) as $cellules) {
                $decisions[] = new RegleDecision(
                    priorite: $regle->getOrdre(),
                    variante: VarianteRegle::TOUTES,
                    cellules: $cellules,
                    motif: $regle->getCodeSrot() === null ? $regle->getMotifHors() : ($regle->getNote() !== '' ? $regle->getNote() : null),
                    cle: (string) $regle->getId(),
                );
            }
        }

        return new TableDecision(self::CODE_TABLE, self::colonnes(), $decisions);
    }

    /**
     * Cellules de condition et de sortie d'une règle (une liste par longueur de début de nature).
     *
     * @return list<array<string, string>>
     */
    public static function cellules(Regle $regle): array
    {
        $base = [
            'CATEG' => $regle->getCategorieAutreQue() !== null ? '!'.$regle->getCategorieAutreQue() : '',
            'TYPE' => match ($regle->getExercice()) {
                Regle::EXERCICE_ANTERIEUR => 'ANT',
                Regle::EXERCICE_COURANT => '!ANT',
                default => '',
            },
            'TITRE' => match ($regle->getTitre()) {
                Regle::TITRE_TOUS => '',
                Regle::TITRE_HORS => '!'.implode('|', self::TITRES),
                default => $regle->getTitre(),
            },
            'MDR' => $regle->getModeMinimum() !== null ? '>='.$regle->getModeMinimum() : '',
            'CODE' => $regle->getCodeSrot() ?? self::SORTIE_VIDE,
        ];

        $natures = $regle->getNatures();
        if ($regle->getNatureCondition() === Regle::NATURES_TOUTES || $natures === []) {
            return [$base];
        }
        if ($regle->getNatureCondition() === Regle::NATURES_LISTE) {
            return [$base + ['NAT' => implode('|', $natures)]];
        }

        $parLongueur = [];
        foreach ($natures as $debut) {
            $parLongueur[strlen($debut)][] = $debut;
        }
        ksort($parLongueur);
        $out = [];
        foreach ($parLongueur as $longueur => $debuts) {
            $out[] = $base + [self::colonneDebut((int) $longueur) => implode('|', $debuts)];
        }

        return $out;
    }

    /** NAT pour une nature entière, sinon la colonne dérivée NATk (k premiers chiffres). */
    public static function colonneDebut(int $longueur): string
    {
        return $longueur >= self::CHIFFRES_NATURE ? 'NAT' : 'NAT'.$longueur;
    }

    /**
     * @return list<DefinitionColonne>
     */
    public static function colonnes(): array
    {
        $colonnes = [
            new DefinitionColonne('CATEG', RoleColonneReferentiel::ENTREE, TypeColonneReferentiel::TEXTE, null, 1),
            new DefinitionColonne('TYPE', RoleColonneReferentiel::ENTREE, TypeColonneReferentiel::TEXTE, null, 2),
            new DefinitionColonne('TITRE', RoleColonneReferentiel::ENTREE, TypeColonneReferentiel::ENTIER, null, 3),
            new DefinitionColonne('NAT', RoleColonneReferentiel::ENTREE, TypeColonneReferentiel::ENTIER, null, 4),
            new DefinitionColonne('MDR', RoleColonneReferentiel::ENTREE, TypeColonneReferentiel::ENTIER, null, 5),
        ];
        for ($k = 1; $k < self::CHIFFRES_NATURE; ++$k) {
            $colonnes[] = new DefinitionColonne(
                'NAT'.$k,
                RoleColonneReferentiel::DERIVEE,
                TypeColonneReferentiel::ENTIER,
                sprintf('ent(NAT/%d)', 10 ** (self::CHIFFRES_NATURE - $k)),
                5 + $k,
            );
        }
        $colonnes[] = new DefinitionColonne('CODE', RoleColonneReferentiel::SORTIE, TypeColonneReferentiel::TEXTE, null, 20);

        return $colonnes;
    }

    /**
     * Ligne qu'aucune règle ne peut classer, avant les règles : titre ou nature vide ou non
     * numérique. Le règlement reste « À classer » (décision de l'agent). Null : la ligne passe
     * aux règles.
     */
    public static function motifAClasser(mixed $titre, mixed $nature): ?string
    {
        $titre = trim((string) ($titre ?? ''));
        $nature = trim((string) ($nature ?? ''));
        if ($titre === '' || preg_match('/^\d+$/', $titre) !== 1) {
            return 'Titre absent ou illisible dans le lot : aucune règle ne s’applique.';
        }
        if ($nature === '' || preg_match('/^\d+$/', $nature) !== 1) {
            return 'Nature absente ou illisible dans le lot : aucune règle ne s’applique.';
        }

        return null;
    }

    /**
     * La règle lue comme une phrase (« Antérieur · titre 2 · natures commençant par 661 → A »).
     */
    public static function phrase(Regle $regle, ?string $libelleLigne = null): string
    {
        $morceaux = [];
        $morceaux[] = match ($regle->getExercice()) {
            Regle::EXERCICE_ANTERIEUR => 'Exercice antérieur',
            Regle::EXERCICE_COURANT => 'Exercice courant',
            default => 'Tout exercice',
        };
        $morceaux[] = match ($regle->getTitre()) {
            Regle::TITRE_TOUS => 'tout titre',
            Regle::TITRE_HORS => 'titre hors 1 à 6',
            default => 'titre '.$regle->getTitre(),
        };
        $natures = $regle->getNatures();
        if ($regle->getNatureCondition() === Regle::NATURES_COMMENCE && $natures !== []) {
            $morceaux[] = 'nature commençant par '.self::liste($natures);
        } elseif ($regle->getNatureCondition() === Regle::NATURES_LISTE && $natures !== []) {
            $morceaux[] = 'nature '.self::liste($natures);
        }
        if ($regle->getCategorieAutreQue() !== null) {
            $morceaux[] = 'catégorie autre que '.self::liste(explode('|', $regle->getCategorieAutreQue()));
        }
        if ($regle->getModeMinimum() !== null) {
            $morceaux[] = sprintf('mode de règlement %d et plus', $regle->getModeMinimum());
        }
        $resultat = $regle->getCodeSrot() !== null
            ? $regle->getCodeSrot().($libelleLigne !== null && $libelleLigne !== '' ? ' · '.$libelleLigne : '')
            : 'Hors SROT · '.$regle->getMotifHors();

        return implode(', ', $morceaux).' → '.$resultat;
    }

    /**
     * @param list<string> $valeurs
     */
    private static function liste(array $valeurs): string
    {
        if (count($valeurs) === 1) {
            return $valeurs[0];
        }
        $dernier = array_pop($valeurs);

        return implode(', ', $valeurs).' ou '.$dernier;
    }
}
