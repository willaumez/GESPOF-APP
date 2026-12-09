<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Parametrable;

use App\Module\ServiceOperationsFinancieres\Enum\StatutVersionReferentiel;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository\ReferentielVersionRepository;
use App\Shared\Entite\Utilisateur;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ReferentielVersionRepository::class)]
#[ORM\Table(name: 'sof_referentiel_version')]
#[ORM\UniqueConstraint(name: 'uniq_sof_referentiel_version_ref_num', columns: ['referentiel_id', 'numero'])]
#[ORM\Index(name: 'idx_sof_ref_version', columns: ['referentiel_id', 'statut', 'date_effet'])]
class ReferentielVersion
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Referentiel::class)]
    #[ORM\JoinColumn(name: 'referentiel_id', referencedColumnName: 'id', nullable: false, onDelete: 'RESTRICT')]
    private Referentiel $referentiel;

    #[ORM\Column(name: 'numero', type: Types::INTEGER)]
    private int $numero;

    #[ORM\Column(name: 'exercice_annee', type: Types::SMALLINT, nullable: true)]
    private ?int $exerciceAnnee = null;

    #[ORM\Column(name: 'date_effet', type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $dateEffet;

    #[ORM\Column(name: 'statut', type: Types::STRING, length: 16, enumType: StatutVersionReferentiel::class)]
    private StatutVersionReferentiel $statut;

    #[ORM\ManyToOne(targetEntity: Utilisateur::class)]
    #[ORM\JoinColumn(name: 'auteur_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Utilisateur $auteur = null;

    #[ORM\Column(name: 'motif', type: Types::TEXT, nullable: true)]
    private ?string $motif = null;

    #[ORM\Column(name: 'empreinte', type: Types::STRING, length: 64, nullable: true)]
    private ?string $empreinte = null;

    /** @var array<string, mixed>|null */
    #[ORM\Column(name: 'rapport_non_regression', type: Types::JSON, nullable: true, options: ['jsonb' => true])]
    private ?array $rapportNonRegression = null;

    #[ORM\Column(name: 'cree_le', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $creeLe;

    #[ORM\Column(name: 'publie_le', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $publieLe = null;

    /** @var Collection<int, ReferentielLigne> */
    #[ORM\OneToMany(targetEntity: ReferentielLigne::class, mappedBy: 'version', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $lignes;

    public function __construct(
        Referentiel $referentiel,
        int $numero,
        \DateTimeImmutable $dateEffet,
        StatutVersionReferentiel $statut = StatutVersionReferentiel::BROUILLON,
    ) {
        $this->referentiel = $referentiel;
        $this->numero = $numero;
        $this->dateEffet = $dateEffet;
        $this->statut = $statut;
        $this->creeLe = new \DateTimeImmutable();
        $this->lignes = new ArrayCollection();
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

    public function getNumero(): int
    {
        return $this->numero;
    }

    public function setNumero(int $numero): static
    {
        $this->numero = $numero;

        return $this;
    }

    public function getExerciceAnnee(): ?int
    {
        return $this->exerciceAnnee;
    }

    public function setExerciceAnnee(?int $exerciceAnnee): static
    {
        $this->exerciceAnnee = $exerciceAnnee;

        return $this;
    }

    public function getDateEffet(): \DateTimeImmutable
    {
        return $this->dateEffet;
    }

    public function setDateEffet(\DateTimeImmutable $dateEffet): static
    {
        $this->dateEffet = $dateEffet;

        return $this;
    }

    public function getStatut(): StatutVersionReferentiel
    {
        return $this->statut;
    }

    public function setStatut(StatutVersionReferentiel $statut): static
    {
        $this->statut = $statut;

        return $this;
    }

    public function getAuteur(): ?Utilisateur
    {
        return $this->auteur;
    }

    public function setAuteur(?Utilisateur $auteur): static
    {
        $this->auteur = $auteur;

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

    public function getEmpreinte(): ?string
    {
        return $this->empreinte;
    }

    public function setEmpreinte(?string $empreinte): static
    {
        $this->empreinte = $empreinte;

        return $this;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getRapportNonRegression(): ?array
    {
        return $this->rapportNonRegression;
    }

    /**
     * @param array<string, mixed>|null $rapportNonRegression
     */
    public function setRapportNonRegression(?array $rapportNonRegression): static
    {
        $this->rapportNonRegression = $rapportNonRegression;

        return $this;
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }

    public function getPublieLe(): ?\DateTimeImmutable
    {
        return $this->publieLe;
    }

    public function setPublieLe(?\DateTimeImmutable $publieLe): static
    {
        $this->publieLe = $publieLe;

        return $this;
    }

    /**
     * @return Collection<int, ReferentielLigne>
     */
    public function getLignes(): Collection
    {
        return $this->lignes;
    }

    public function addLigne(ReferentielLigne $ligne): static
    {
        if (!$this->lignes->contains($ligne)) {
            $this->lignes->add($ligne);
            $ligne->setVersion($this);
        }

        return $this;
    }

    public function removeLigne(ReferentielLigne $ligne): static
    {
        if ($this->lignes->removeElement($ligne) && $ligne->getVersion() === $this) {
            $ligne->setVersion(null);
        }

        return $this;
    }
}