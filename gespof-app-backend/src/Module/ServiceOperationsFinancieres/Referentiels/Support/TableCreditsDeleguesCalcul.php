<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Support;

use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\ExceptionCreditDelegue as Exception;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\RegleLigneCreditDelegue as Ligne;
use App\Module\ServiceOperationsFinancieres\Enum\RoleColonneReferentiel;
use App\Module\ServiceOperationsFinancieres\Enum\TypeColonneReferentiel;
use App\Module\ServiceOperationsFinancieres\Enum\VarianteRegle;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\DefinitionColonne;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\RegleDecision;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\TableDecision;

/**
 * Règles du référentiel « Crédits délégués » (PHP pur) :
 * - exercice d'un crédit : une exception sur le n° d'AD, sinon les 2 premiers chiffres du n° d'AD
 *   (10 chiffres) comparés au préfixe AD de l'exercice (courant s'ils sont égaux), sinon arriéré ;
 * - ligne SROT : celle de l'exercice si la disponibilité est retenue, sinon hors SROT avec le motif.
 *
 * Les mêmes règles sont traduites en tables CDEL_EXERCICE et CDEL_CODE, appliquées par le moteur de
 * fléchage à la place des versions paramétrables.
 */
final class TableCreditsDeleguesCalcul
{
    public const TABLE_EXERCICE = 'CDEL_EXERCICE';
    public const TABLE_CODE = 'CDEL_CODE';

    /** Chiffres d'un n° d'AD conforme. */
    public const CHIFFRES_AD = 10;

    /** Le préfixe est la partie du n° d'AD au-dessus de ce diviseur (les 2 premiers chiffres). */
    private const DIVISEUR_PREFIXE = 100000000;

    /** Exercice proposé pour un n° d'AD non conforme, comme le classeur (l'agent confirme). */
    public const PROPOSITION_AD_NON_CONFORME = Ligne::ARRIERE;

    public const SOURCE_EXCEPTION = 'EXCEPTION';
    public const SOURCE_PREFIXE = 'PREFIXE';
    public const SOURCE_NON_CONFORME = 'NON_CONFORME';

    private const SORTIE_VIDE = '(vide)';

    public static function adConforme(mixed $numeroAd): bool
    {
        return preg_match('/^\d{'.self::CHIFFRES_AD.'}$/', trim((string) ($numeroAd ?? ''))) === 1;
    }

    /** Les 2 premiers chiffres d'un n° d'AD conforme, sinon null. */
    public static function prefixe(mixed $numeroAd): ?int
    {
        return self::adConforme($numeroAd) ? intdiv((int) trim((string) $numeroAd), self::DIVISEUR_PREFIXE) : null;
    }

    /**
     * Exercice d'un crédit délégué.
     *
     * @param array<string, string> $exceptions n° d'AD → exercice forcé (COURANT, ARRIERE)
     *
     * @return array{exercice: string, source: string}
     */
    public static function exercice(mixed $numeroAd, int $prefixeAd, array $exceptions): array
    {
        $ad = trim((string) ($numeroAd ?? ''));
        if ($ad !== '' && isset($exceptions[$ad])) {
            return ['exercice' => $exceptions[$ad], 'source' => self::SOURCE_EXCEPTION];
        }
        $prefixe = self::prefixe($ad);
        if ($prefixe === null) {
            return ['exercice' => self::PROPOSITION_AD_NON_CONFORME, 'source' => self::SOURCE_NON_CONFORME];
        }

        return ['exercice' => $prefixe === $prefixeAd ? Ligne::COURANT : Ligne::ARRIERE, 'source' => self::SOURCE_PREFIXE];
    }

    /**
     * Ligne SROT d'un règlement : null et le motif si sa disponibilité n'est pas retenue.
     *
     * @param array<string, Ligne> $lignes exercice → ligne du référentiel
     *
     * @return array{code_srot: ?string, motif: ?string}
     */
    public static function ligneSrot(string $exercice, mixed $disponibilite, array $lignes): array
    {
        $ligne = $lignes[$exercice] ?? null;
        if ($ligne === null) {
            return ['code_srot' => null, 'motif' => 'Exercice sans ligne SROT dans le référentiel'];
        }
        $dispo = strtoupper(trim((string) ($disponibilite ?? '')));

        return \in_array($dispo, $ligne->getDisponibilites(), true)
            ? ['code_srot' => $ligne->getCodeSrot(), 'motif' => null]
            : ['code_srot' => null, 'motif' => $ligne->getMotifHors()];
    }

    /**
     * Table CDEL_EXERCICE : exceptions, puis préfixe de l'exercice (paramètre @prefixe_ad), puis arriéré.
     *
     * @param iterable<Exception> $exceptions
     */
    public static function tableExercice(iterable $exceptions): TableDecision
    {
        $regles = [];
        $priorite = 10;
        foreach ($exceptions as $e) {
            $regles[] = new RegleDecision($priorite++, VarianteRegle::TOUTES, ['C_REF1' => $e->getNumeroAd(), 'EXERCICE' => self::libelle($e->getExercice())], $e->getMotif(), 'exception-'.$e->getId());
        }
        $regles[] = new RegleDecision(100, VarianteRegle::TOUTES, ['EST_COURANT' => 'vrai', 'EXERCICE' => self::libelle(Ligne::COURANT)], 'N° d’AD de l’exercice (préfixe de l’exercice)');
        $regles[] = new RegleDecision(900, VarianteRegle::TOUTES, ['EXERCICE' => self::libelle(Ligne::ARRIERE)], null);

        return new TableDecision(self::TABLE_EXERCICE, [
            new DefinitionColonne('C_REF1', RoleColonneReferentiel::ENTREE, TypeColonneReferentiel::TEXTE, null, 1),
            new DefinitionColonne('PREFIXE', RoleColonneReferentiel::DERIVEE, TypeColonneReferentiel::ENTIER, sprintf('ent(C_REF1/%d)', self::DIVISEUR_PREFIXE), 2),
            new DefinitionColonne('EST_COURANT', RoleColonneReferentiel::DERIVEE, TypeColonneReferentiel::BOOLEEN, 'egal(PREFIXE,@prefixe_ad)', 3),
            new DefinitionColonne('EXERCICE', RoleColonneReferentiel::SORTIE, TypeColonneReferentiel::TEXTE, null, 4),
        ], $regles);
    }

    /**
     * Table CDEL_CODE : par exercice, la ligne SROT pour les disponibilités retenues, sinon hors SROT.
     *
     * @param iterable<Ligne> $lignes
     */
    public static function tableCode(iterable $lignes): TableDecision
    {
        $regles = [];
        $i = 0;
        foreach ($lignes as $l) {
            $exercice = self::libelle($l->getExercice());
            if ($l->getDisponibilites() !== []) {
                $regles[] = new RegleDecision(100 + 10 * $i, VarianteRegle::TOUTES, ['EXERCICE' => $exercice, 'C_NOP' => implode('|', $l->getDisponibilites()), 'CODE' => $l->getCodeSrot()], null);
            }
            $regles[] = new RegleDecision(500 + 10 * $i, VarianteRegle::TOUTES, ['EXERCICE' => $exercice, 'CODE' => self::SORTIE_VIDE], $l->getMotifHors());
            ++$i;
        }
        $regles[] = new RegleDecision(900, VarianteRegle::TOUTES, ['CODE' => self::SORTIE_VIDE], 'Exercice sans ligne SROT dans le référentiel');

        return new TableDecision(self::TABLE_CODE, [
            new DefinitionColonne('EXERCICE', RoleColonneReferentiel::ENTREE, TypeColonneReferentiel::TEXTE, null, 1),
            new DefinitionColonne('C_NOP', RoleColonneReferentiel::ENTREE, TypeColonneReferentiel::TEXTE, null, 2),
            new DefinitionColonne('CODE', RoleColonneReferentiel::SORTIE, TypeColonneReferentiel::TEXTE, null, 3),
        ], $regles);
    }

    /** Libellé d'un exercice dans les tables (« Courant », « Arriéré »), lu par la chaîne CREDITS_DELEGUES. */
    public static function libelle(string $exercice): string
    {
        return Ligne::EXERCICES[$exercice] ?? $exercice;
    }
}
