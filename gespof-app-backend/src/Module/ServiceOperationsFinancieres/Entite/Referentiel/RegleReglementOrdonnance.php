<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Referentiel;

use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielReglementsRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Règle de classement d'un règlement sur ordonnance (référentiel « Règlements sur ordonnances »).
 * Les règles actives sont lues dans l'ordre : la première qui s'applique donne la ligne SROT de
 * dépenses, ou « Hors SROT » avec son motif. Remplace la table paramétrable REGLEMENTS, pour les
 * règlements comme pour les avances au budget (natures ≥ 100).
 */
#[ORM\Entity(repositoryClass: ReferentielReglementsRepository::class)]
#[ORM\Table(name: 'sof_reglement_regle')]
#[ORM\UniqueConstraint(name: 'uniq_sof_reglement_regle_ordre', columns: ['ordre'])]
class RegleReglementOrdonnance
{
    public const EXERCICE_TOUS = 'TOUS';
    public const EXERCICE_ANTERIEUR = 'ANT';
    public const EXERCICE_COURANT = 'COURANT';

    /** @var array<string, string> code → libellé */
    public const EXERCICES = [
        self::EXERCICE_TOUS => 'Tous',
        self::EXERCICE_ANTERIEUR => 'Antérieur',
        self::EXERCICE_COURANT => 'Courant',
    ];

    public const TITRE_TOUS = 'TOUS';
    public const TITRE_HORS = 'HORS';

    /** @var array<string, string> code → libellé */
    public const TITRES = [
        self::TITRE_TOUS => 'Tous',
        '1' => '1',
        '2' => '2',
        '3' => '3',
        '4' => '4',
        '5' => '5',
        '6' => '6',
        self::TITRE_HORS => 'Hors 1 à 6',
    ];

    public const NATURES_TOUTES = 'TOUTES';
    public const NATURES_COMMENCE = 'COMMENCE';
    public const NATURES_LISTE = 'LISTE';

    /** @var array<string, string> code → libellé */
    public const CONDITIONS_NATURE = [
        self::NATURES_TOUTES => 'Toutes',
        self::NATURES_COMMENCE => 'Commence par',
        self::NATURES_LISTE => 'Est l’une de',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    /** TOUS, ANT (exercice de l'ordonnance antérieur à l'année du règlement) ou COURANT. */
    #[ORM\Column(name: 'exercice', type: Types::STRING, length: 8, options: ['default' => 'TOUS'])]
    private string $exercice = self::EXERCICE_TOUS;

    /** TOUS, 1 à 6, ou HORS (titre hors 1 à 6). */
    #[ORM\Column(name: 'titre', type: Types::STRING, length: 4, options: ['default' => 'TOUS'])]
    private string $titre = self::TITRE_TOUS;

    #[ORM\Column(name: 'nature_condition', type: Types::STRING, length: 10, options: ['default' => 'TOUTES'])]
    private string $natureCondition = self::NATURES_TOUTES;

    /** @var list<string> natures (Est l'une de) ou débuts de nature (Commence par), en chiffres */
    #[ORM\Column(name: 'natures', type: Types::JSON, options: ['jsonb' => true])]
    private array $natures = [];

    /** Catégories séparées par « | » : la règle vaut pour une catégorie qui n'en est pas. Vide : toutes. */
    #[ORM\Column(name: 'categorie_autre_que', type: Types::STRING, length: 60, nullable: true)]
    private ?string $categorieAutreQue = null;

    /** Mode de règlement à partir duquel la règle vaut (700). Vide : tous les modes. */
    #[ORM\Column(name: 'mode_minimum', type: Types::INTEGER, nullable: true)]
    private ?int $modeMinimum = null;

    /** Ligne SROT de dépenses (feuille). Vide : Hors SROT, avec un motif. */
    #[ORM\Column(name: 'code_srot', type: Types::STRING, length: 10, nullable: true)]
    private ?string $codeSrot = null;

    #[ORM\Column(name: 'motif_hors', type: Types::STRING, length: 80, nullable: true)]
    private ?string $motifHors = null;

    /** Phrase lue par l'agent (« Testée avant la règle 120 », « Comptés par les correspondants, ligne AJ »). */
    #[ORM\Column(name: 'note', type: Types::STRING, length: 200, options: ['default' => ''])]
    private string $note = '';

    #[ORM\Column(name: 'actif', type: Types::BOOLEAN, options: ['default' => true])]
    private bool $actif = true;

    public function __construct(
        #[ORM\Column(name: 'ordre', type: Types::INTEGER)]
        private int $ordre,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOrdre(): int
    {
        return $this->ordre;
    }

    public function setOrdre(int $ordre): self
    {
        $this->ordre = $ordre;

        return $this;
    }

    public function getExercice(): string
    {
        return $this->exercice;
    }

    public function setExercice(string $exercice): self
    {
        $this->exercice = $exercice;

        return $this;
    }

    public function getTitre(): string
    {
        return $this->titre;
    }

    public function setTitre(string $titre): self
    {
        $this->titre = $titre;

        return $this;
    }

    public function getNatureCondition(): string
    {
        return $this->natureCondition;
    }

    /**
     * @return list<string>
     */
    public function getNatures(): array
    {
        return array_values(array_map('strval', $this->natures));
    }

    /**
     * @param list<string> $natures
     */
    public function setNatures(string $condition, array $natures): self
    {
        $this->natureCondition = $condition;
        $this->natures = $condition === self::NATURES_TOUTES ? [] : array_values($natures);

        return $this;
    }

    public function getCategorieAutreQue(): ?string
    {
        return $this->categorieAutreQue;
    }

    public function setCategorieAutreQue(?string $categories): self
    {
        $this->categorieAutreQue = $categories;

        return $this;
    }

    public function getModeMinimum(): ?int
    {
        return $this->modeMinimum;
    }

    public function setModeMinimum(?int $mode): self
    {
        $this->modeMinimum = $mode;

        return $this;
    }

    public function getCodeSrot(): ?string
    {
        return $this->codeSrot;
    }

    public function getMotifHors(): ?string
    {
        return $this->motifHors;
    }

    /** Une ligne SROT, ou Hors SROT avec son motif. */
    public function setResultat(?string $codeSrot, ?string $motifHors): self
    {
        $this->codeSrot = $codeSrot;
        $this->motifHors = $codeSrot === null ? $motifHors : null;

        return $this;
    }

    public function getNote(): string
    {
        return $this->note;
    }

    public function setNote(string $note): self
    {
        $this->note = $note;

        return $this;
    }

    public function isActif(): bool
    {
        return $this->actif;
    }

    public function setActif(bool $actif): self
    {
        $this->actif = $actif;

        return $this;
    }
}
