<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Parametrable;

use App\Module\ServiceOperationsFinancieres\Enum\OrigineCasTest;
use App\Module\ServiceOperationsFinancieres\Enum\VarianteRegle;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository\ReferentielCasTestRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ReferentielCasTestRepository::class)]
#[ORM\Table(name: 'sof_referentiel_cas_test')]
#[ORM\Index(name: 'idx_sof_referentiel_cas_test_ref', columns: ['referentiel_id'])]
class ReferentielCasTest
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Referentiel::class)]
    #[ORM\JoinColumn(name: 'referentiel_id', referencedColumnName: 'id', nullable: false, onDelete: 'RESTRICT')]
    private Referentiel $referentiel;

    /** @var array<string, mixed> */
    #[ORM\Column(name: 'entrees', type: Types::JSON, options: ['jsonb' => true])]
    private array $entrees;

    /** @var array<string, mixed> */
    #[ORM\Column(name: 'sortie_attendue', type: Types::JSON, options: ['jsonb' => true])]
    private array $sortieAttendue;

    /** @var array<string, mixed>|null */
    #[ORM\Column(name: 'parametres', type: Types::JSON, nullable: true, options: ['jsonb' => true])]
    private ?array $parametres = null;

    #[ORM\Column(name: 'variante', type: Types::STRING, length: 16, enumType: VarianteRegle::class, options: ['default' => 'COMPAT'])]
    private VarianteRegle $variante = VarianteRegle::COMPAT;

    #[ORM\Column(name: 'origine', type: Types::STRING, length: 16, enumType: OrigineCasTest::class)]
    private OrigineCasTest $origine;

    #[ORM\Column(name: 'motif', type: Types::TEXT, nullable: true)]
    private ?string $motif = null;

    /**
     * @param array<string, mixed> $entrees
     * @param array<string, mixed> $sortieAttendue
     */
    public function __construct(
        Referentiel $referentiel,
        array $entrees,
        array $sortieAttendue,
        OrigineCasTest $origine,
    ) {
        $this->referentiel = $referentiel;
        $this->entrees = $entrees;
        $this->sortieAttendue = $sortieAttendue;
        $this->origine = $origine;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getReferentiel(): Referentiel
    {
        return $this->referentiel;
    }

    public function setReferentiel(Referentiel $referentiel): static
    {
        $this->referentiel = $referentiel;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function getEntrees(): array
    {
        return $this->entrees;
    }

    /**
     * @param array<string, mixed> $entrees
     */
    public function setEntrees(array $entrees): static
    {
        $this->entrees = $entrees;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function getSortieAttendue(): array
    {
        return $this->sortieAttendue;
    }

    /**
     * @param array<string, mixed> $sortieAttendue
     */
    public function setSortieAttendue(array $sortieAttendue): static
    {
        $this->sortieAttendue = $sortieAttendue;

        return $this;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getParametres(): ?array
    {
        return $this->parametres;
    }

    /**
     * @param array<string, mixed>|null $parametres
     */
    public function setParametres(?array $parametres): static
    {
        $this->parametres = $parametres;

        return $this;
    }

    public function getVariante(): VarianteRegle
    {
        return $this->variante;
    }

    public function setVariante(VarianteRegle $variante): static
    {
        $this->variante = $variante;

        return $this;
    }

    public function getOrigine(): OrigineCasTest
    {
        return $this->origine;
    }

    public function setOrigine(OrigineCasTest $origine): static
    {
        $this->origine = $origine;

        return $this;
    }

    public function getMotif(): ?string
    {
        return $this->motif;
    }

    public function setMotif(?string $motif): static
    {
        $this->motif = $motif;

        return $this;
    }
}