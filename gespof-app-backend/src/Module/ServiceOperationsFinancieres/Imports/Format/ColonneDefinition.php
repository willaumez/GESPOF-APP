<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Format;

use App\Module\ServiceOperationsFinancieres\Imports\Format\Enum\TypeColonneImport;

/**
 * Colonne attendue d'un format d'import (nom canonique, alias, type, obligation).
 */
final readonly class ColonneDefinition
{
    /**
     * @param list<string> $alias
     */
    public function __construct(
        public string $nomCanonique,
        public TypeColonneImport $type = TypeColonneImport::TEXTE,
        public bool $obligatoire = false,
        public array $alias = [],
        /** Une seule d'un groupe suffit (ex. L_DEV ou C_DEV). */
        public bool $groupeOptionnel = false,
    ) {
    }

    /**
     * @param list<string> $alias
     */
    public static function texte(
        string $nom,
        bool $obligatoire = false,
        array $alias = [],
        bool $groupeOptionnel = false,
    ): self {
        return new self($nom, TypeColonneImport::TEXTE, $obligatoire, $alias, $groupeOptionnel);
    }

    public static function montant(string $nom, bool $obligatoire = false, array $alias = []): self
    {
        return new self($nom, TypeColonneImport::MONTANT, $obligatoire, $alias);
    }

    public static function date(string $nom, bool $obligatoire = false, array $alias = []): self
    {
        return new self($nom, TypeColonneImport::DATE, $obligatoire, $alias);
    }

    public static function entier(string $nom, bool $obligatoire = false, array $alias = []): self
    {
        return new self($nom, TypeColonneImport::ENTIER, $obligatoire, $alias);
    }

    /**
     * @return list<string>
     */
    public function tousLesNoms(): array
    {
        return array_values(array_unique(array_merge([$this->nomCanonique], $this->alias)));
    }
}