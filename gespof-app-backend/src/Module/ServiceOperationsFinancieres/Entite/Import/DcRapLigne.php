<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Import;

use App\Module\ServiceOperationsFinancieres\Imports\Repository\DcRapLigneRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: DcRapLigneRepository::class)]
#[ORM\Table(name: 'sof_dc_rap_ligne')]
#[ORM\Index(name: 'idx_sof_dc_rap_lot', columns: ['lot_id'])]
class DcRapLigne
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: LotImport::class)]
    #[ORM\JoinColumn(name: 'lot_id', nullable: false, onDelete: 'CASCADE')]
    private LotImport $lot;

    #[ORM\Column(name: 'origine_fichier', length: 16)]
    private string $origineFichier;

    #[ORM\Column(name: 'echeance', type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $echeance = null;

    #[ORM\Column(name: 'ex', length: 8, nullable: true)]
    private ?string $ex = null;

    #[ORM\Column(name: 'ordonnance', length: 32, nullable: true)]
    private ?string $ordonnance = null;

    #[ORM\Column(name: 'd_emis', type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dEmis = null;

    #[ORM\Column(name: 'tit', length: 16, nullable: true)]
    private ?string $tit = null;

    #[ORM\Column(name: 'nat', length: 16, nullable: true)]
    private ?string $nat = null;

    #[ORM\Column(name: 'mdr', length: 16, nullable: true)]
    private ?string $mdr = null;

    #[ORM\Column(name: 'rap', type: Types::DECIMAL, precision: 20, scale: 2)]
    private string $rap = '0.00';

    #[ORM\Column(name: 'c_categ', length: 16, nullable: true)]
    private ?string $cCateg = null;

    #[ORM\Column(name: 'nature_libelle', length: 255, nullable: true)]
    private ?string $natureLibelle = null;

    /** @var array<string, mixed>|null */
    #[ORM\Column(name: 'payload', type: Types::JSON, nullable: true)]
    private ?array $payload = null;

    public function __construct(LotImport $lot, string $origineFichier)
    {
        $this->lot = $lot;
        $this->origineFichier = $origineFichier;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOrigineFichier(): string
    {
        return $this->origineFichier;
    }

    public function getEcheance(): ?\DateTimeImmutable
    {
        return $this->echeance;
    }

    public function setEcheance(?\DateTimeImmutable $echeance): void
    {
        $this->echeance = $echeance;
    }

    public function getEx(): ?string
    {
        return $this->ex;
    }

    public function setEx(?string $ex): void
    {
        $this->ex = $ex;
    }

    public function getOrdonnance(): ?string
    {
        return $this->ordonnance;
    }

    public function setOrdonnance(?string $ordonnance): void
    {
        $this->ordonnance = $ordonnance;
    }

    public function getDEmis(): ?\DateTimeImmutable
    {
        return $this->dEmis;
    }

    public function setDEmis(?\DateTimeImmutable $dEmis): void
    {
        $this->dEmis = $dEmis;
    }

    public function getTit(): ?string
    {
        return $this->tit;
    }

    public function setTit(?string $tit): void
    {
        $this->tit = $tit;
    }

    public function getNat(): ?string
    {
        return $this->nat;
    }

    public function setNat(?string $nat): void
    {
        $this->nat = $nat;
    }

    public function getMdr(): ?string
    {
        return $this->mdr;
    }

    public function setMdr(?string $mdr): void
    {
        $this->mdr = $mdr;
    }

    public function getRap(): string
    {
        return $this->rap;
    }

    public function setRap(string $rap): void
    {
        $this->rap = $rap;
    }

    public function getCCateg(): ?string
    {
        return $this->cCateg;
    }

    public function setCCateg(?string $cCateg): void
    {
        $this->cCateg = $cCateg;
    }

    public function getNatureLibelle(): ?string
    {
        return $this->natureLibelle;
    }

    public function setNatureLibelle(?string $natureLibelle): void
    {
        $this->natureLibelle = $natureLibelle;
    }

    /** @return array<string, mixed>|null */
    public function getPayload(): ?array
    {
        return $this->payload;
    }

    /** @param array<string, mixed>|null $payload */
    public function setPayload(?array $payload): void
    {
        $this->payload = $payload;
    }
}