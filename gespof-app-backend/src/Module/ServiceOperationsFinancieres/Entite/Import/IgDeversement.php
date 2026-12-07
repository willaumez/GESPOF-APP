<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Import;

use App\Module\ServiceOperationsFinancieres\Imports\Repository\IgDeversementRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: IgDeversementRepository::class)]
#[ORM\Table(name: 'sof_ig_deversement')]
#[ORM\Index(name: 'idx_sof_ig_deversement_lot', columns: ['lot_id'])]
class IgDeversement
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: LotImport::class)]
    #[ORM\JoinColumn(name: 'lot_id', nullable: false, onDelete: 'CASCADE')]
    private LotImport $lot;

    #[ORM\Column(name: 'c_dev', length: 32, nullable: true)]
    private ?string $cDev = null;

    #[ORM\Column(name: 'l_dev', length: 255, nullable: true)]
    private ?string $lDev = null;

    #[ORM\Column(name: 'd_dev', type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dDev = null;

    #[ORM\Column(name: 'm_brut', type: Types::DECIMAL, precision: 20, scale: 2)]
    private string $mBrut = '0.00';

    #[ORM\Column(name: 'm_net', type: Types::DECIMAL, precision: 20, scale: 2)]
    private string $mNet = '0.00';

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

    public function getCDev(): ?string
    {
        return $this->cDev;
    }

    public function setCDev(?string $cDev): void
    {
        $this->cDev = $cDev;
    }

    public function getLDev(): ?string
    {
        return $this->lDev;
    }

    public function setLDev(?string $lDev): void
    {
        $this->lDev = $lDev;
    }

    public function getDDev(): ?\DateTimeImmutable
    {
        return $this->dDev;
    }

    public function setDDev(?\DateTimeImmutable $dDev): void
    {
        $this->dDev = $dDev;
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