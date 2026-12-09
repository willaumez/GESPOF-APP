<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Import;

use App\Module\ServiceOperationsFinancieres\Imports\Repository\DcCdelRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: DcCdelRepository::class)]
#[ORM\Table(name: 'sof_dc_cdel')]
#[ORM\Index(name: 'idx_sof_dc_cdel_lot', columns: ['lot_id'])]
class DcCdel
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: LotImport::class)]
    #[ORM\JoinColumn(name: 'lot_id', nullable: false, onDelete: 'CASCADE')]
    private LotImport $lot;

    #[ORM\Column(name: 'aagest', type: Types::INTEGER, nullable: true)]
    private ?int $aagest = null;

    #[ORM\Column(name: 'n_ad', length: 32, nullable: true)]
    private ?string $nAd = null;

    #[ORM\Column(name: 'c_titr', length: 16, nullable: true)]
    private ?string $cTitr = null;

    #[ORM\Column(name: 'rap', type: Types::DECIMAL, precision: 20, scale: 2)]
    private string $rap = '0.00';

    #[ORM\Column(name: 'm_del', type: Types::DECIMAL, precision: 20, scale: 2)]
    private string $mDel = '0.00';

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

    public function getAagest(): ?int
    {
        return $this->aagest;
    }

    public function setAagest(?int $aagest): void
    {
        $this->aagest = $aagest;
    }

    public function getNAd(): ?string
    {
        return $this->nAd;
    }

    public function setNAd(?string $nAd): void
    {
        $this->nAd = $nAd;
    }

    public function getCTitr(): ?string
    {
        return $this->cTitr;
    }

    public function setCTitr(?string $cTitr): void
    {
        $this->cTitr = $cTitr;
    }

    public function getRap(): string
    {
        return $this->rap;
    }

    public function setRap(string $rap): void
    {
        $this->rap = $rap;
    }

    public function getMDel(): string
    {
        return $this->mDel;
    }

    public function setMDel(string $mDel): void
    {
        $this->mDel = $mDel;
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