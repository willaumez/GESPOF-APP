<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Referentiel;

use App\Module\ServiceOperationsFinancieres\Enum\ModeRecouvrement;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Mode de règlement Oracle (GTR.REGL.C_MODREG) reconnu par la chaîne des recettes fiscales : mode de
 * recouvrement affiché, et prise en charge d'un transfert (écartée, le transfert étant compté).
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_fiscal_mode_reglement')]
class ModeReglementFiscal
{
    #[ORM\Id]
    #[ORM\Column(name: 'code', type: Types::STRING, length: 8)]
    private string $code;

    #[ORM\Column(name: 'libelle', type: Types::STRING, length: 255)]
    private string $libelle;

    #[ORM\Column(name: 'mode_recouvrement', type: Types::STRING, length: 16, enumType: ModeRecouvrement::class)]
    private ModeRecouvrement $modeRecouvrement;

    #[ORM\Column(name: 'prise_en_charge_transfert', type: Types::BOOLEAN, options: ['default' => false])]
    private bool $priseEnChargeTransfert = false;

    #[ORM\Column(name: 'actif', type: Types::BOOLEAN, options: ['default' => true])]
    private bool $actif = true;

    public function __construct(string $code, string $libelle, ModeRecouvrement $modeRecouvrement)
    {
        $this->code = $code;
        $this->libelle = $libelle;
        $this->modeRecouvrement = $modeRecouvrement;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getLibelle(): string
    {
        return $this->libelle;
    }

    public function setLibelle(string $libelle): static
    {
        $this->libelle = $libelle;

        return $this;
    }

    public function getModeRecouvrement(): ModeRecouvrement
    {
        return $this->modeRecouvrement;
    }

    public function setModeRecouvrement(ModeRecouvrement $modeRecouvrement): static
    {
        $this->modeRecouvrement = $modeRecouvrement;

        return $this;
    }

    public function isPriseEnChargeTransfert(): bool
    {
        return $this->priseEnChargeTransfert;
    }

    public function setPriseEnChargeTransfert(bool $priseEnChargeTransfert): static
    {
        $this->priseEnChargeTransfert = $priseEnChargeTransfert;

        return $this;
    }

    public function isActif(): bool
    {
        return $this->actif;
    }

    public function setActif(bool $actif): static
    {
        $this->actif = $actif;

        return $this;
    }
}
