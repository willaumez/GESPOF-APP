<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Import;

use App\Module\ServiceOperationsFinancieres\Imports\Repository\DcOrdonnanceViseeRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: DcOrdonnanceViseeRepository::class)]
#[ORM\Table(name: 'sof_dc_ordonnance_visee')]
#[ORM\Index(name: 'idx_sof_dc_ordo_visee_lot', columns: ['lot_id'])]
class DcOrdonnanceVisee
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: LotImport::class)]
    #[ORM\JoinColumn(name: 'lot_id', nullable: false, onDelete: 'CASCADE')]
    private LotImport $lot;

    #[ORM\Column(name: 'echeance', type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $echeance = null;

    #[ORM\Column(name: 'type', length: 32, nullable: true)]
    private ?string $type = null;

    #[ORM\Column(name: 'ex', length: 8, nullable: true)]
    private ?string $ex = null;

    #[ORM\Column(name: 'ordonnance', length: 32, nullable: true)]
    private ?string $ordonnance = null;

    #[ORM\Column(name: 'n_lig', length: 16, nullable: true)]
    private ?string $nLig = null;

    #[ORM\Column(name: 'd_emis', type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dEmis = null;

    #[ORM\Column(name: 'tit', length: 16, nullable: true)]
    private ?string $tit = null;

    #[ORM\Column(name: 'nat', length: 16, nullable: true)]
    private ?string $nat = null;

    #[ORM\Column(name: 'm_brut', type: Types::DECIMAL, precision: 20, scale: 2)]
    private string $mBrut = '0.00';

    #[ORM\Column(name: 'm_net', type: Types::DECIMAL, precision: 20, scale: 2)]
    private string $mNet = '0.00';

    #[ORM\Column(name: 'm_regl', type: Types::DECIMAL, precision: 20, scale: 2)]
    private string $mRegl = '0.00';

    #[ORM\Column(name: 'm_rap', type: Types::DECIMAL, precision: 20, scale: 2)]
    private string $mRap = '0.00';

    /** @var array<string, mixed>|null */
    #[ORM\Column(name: 'payload', type: Types::JSON, nullable: true)]
    private ?array $payload = null;

    public function __construct(LotImport $lot)
    {
        $this->lot = $lot;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLot(): LotImport
    {
        return $this->lot;
    }

    public function getEcheance(): ?\DateTimeImmutable
    {
        return $this->echeance;
    }

    public function setEcheance(?\DateTimeImmutable $echeance): void
    {
        $this->echeance = $echeance;
    }

    public function getType(): ?string
    {
        return $this->type;
    }

    public function setType(?string $type): void
    {
        $this->type = $type;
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

    public function getNLig(): ?string
    {
        return $this->nLig;
    }

    public function setNLig(?string $nLig): void
    {
        $this->nLig = $nLig;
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

    public function getMBrut(): string
    {
        return $this->mBrut;
    }

    public function setMBrut(string $mBrut): void
    {
        $this->mBrut = $mBrut;
    }

    public function getMNet(): string
    {
        return $this->mNet;
    }

    public function setMNet(string $mNet): void
    {
        $this->mNet = $mNet;
    }

    public function getMRegl(): string
    {
        return $this->mRegl;
    }

    public function setMRegl(string $mRegl): void
    {
        $this->mRegl = $mRegl;
    }

    public function getMRap(): string
    {
        return $this->mRap;
    }

    public function setMRap(string $mRap): void
    {
        $this->mRap = $mRap;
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