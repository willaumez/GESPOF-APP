<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Import;

use App\Module\ServiceOperationsFinancieres\Imports\Repository\BalanceLigneRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: BalanceLigneRepository::class)]
#[ORM\Table(name: 'sof_balance_ligne')]
#[ORM\Index(name: 'idx_sof_balance_lot', columns: ['lot_id'])]
class BalanceLigne
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: LotImport::class)]
    #[ORM\JoinColumn(name: 'lot_id', nullable: false, onDelete: 'CASCADE')]
    private LotImport $lot;

    #[ORM\Column(name: 'exercice_annee', type: Types::INTEGER)]
    private int $exerciceAnnee;

    #[ORM\Column(name: 'mois', type: Types::SMALLINT)]
    private int $mois;

    #[ORM\Column(name: 'compte', length: 40)]
    private string $compte;

    #[ORM\Column(name: 'libelle', length: 255, nullable: true)]
    private ?string $libelle = null;

    #[ORM\Column(name: 'be_solde', type: Types::DECIMAL, precision: 20, scale: 2)]
    private string $beSolde = '0.00';

    #[ORM\Column(name: 'debits_ant', type: Types::DECIMAL, precision: 20, scale: 2)]
    private string $debitsAnt = '0.00';

    #[ORM\Column(name: 'credits_ant', type: Types::DECIMAL, precision: 20, scale: 2)]
    private string $creditsAnt = '0.00';

    #[ORM\Column(name: 'debits_mois', type: Types::DECIMAL, precision: 20, scale: 2)]
    private string $debitsMois = '0.00';

    #[ORM\Column(name: 'credits_mois', type: Types::DECIMAL, precision: 20, scale: 2)]
    private string $creditsMois = '0.00';

    #[ORM\Column(name: 'debits_arretes', type: Types::DECIMAL, precision: 20, scale: 2)]
    private string $debitsArretes = '0.00';

    #[ORM\Column(name: 'credits_arretes', type: Types::DECIMAL, precision: 20, scale: 2)]
    private string $creditsArretes = '0.00';

    #[ORM\Column(name: 'nouveau_solde', type: Types::DECIMAL, precision: 20, scale: 2)]
    private string $nouveauSolde = '0.00';

    public function __construct(LotImport $lot, int $exerciceAnnee, int $mois, string $compte)
    {
        $this->lot = $lot;
        $this->exerciceAnnee = $exerciceAnnee;
        $this->mois = $mois;
        $this->compte = $compte;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getExerciceAnnee(): int
    {
        return $this->exerciceAnnee;
    }

    public function getMois(): int
    {
        return $this->mois;
    }

    public function getCompte(): string
    {
        return $this->compte;
    }

    public function setCompte(string $compte): void
    {
        $this->compte = $compte;
    }

    public function getLibelle(): ?string
    {
        return $this->libelle;
    }

    public function setLibelle(?string $libelle): void
    {
        $this->libelle = $libelle;
    }

    public function getBeSolde(): string
    {
        return $this->beSolde;
    }

    public function setBeSolde(string $beSolde): void
    {
        $this->beSolde = $beSolde;
    }

    public function getDebitsAnt(): string
    {
        return $this->debitsAnt;
    }

    public function setDebitsAnt(string $debitsAnt): void
    {
        $this->debitsAnt = $debitsAnt;
    }

    public function getCreditsAnt(): string
    {
        return $this->creditsAnt;
    }

    public function setCreditsAnt(string $creditsAnt): void
    {
        $this->creditsAnt = $creditsAnt;
    }

    public function getDebitsMois(): string
    {
        return $this->debitsMois;
    }

    public function setDebitsMois(string $debitsMois): void
    {
        $this->debitsMois = $debitsMois;
    }

    public function getCreditsMois(): string
    {
        return $this->creditsMois;
    }

    public function setCreditsMois(string $creditsMois): void
    {
        $this->creditsMois = $creditsMois;
    }

    public function getDebitsArretes(): string
    {
        return $this->debitsArretes;
    }

    public function setDebitsArretes(string $debitsArretes): void
    {
        $this->debitsArretes = $debitsArretes;
    }

    public function getCreditsArretes(): string
    {
        return $this->creditsArretes;
    }

    public function setCreditsArretes(string $creditsArretes): void
    {
        $this->creditsArretes = $creditsArretes;
    }

    public function getNouveauSolde(): string
    {
        return $this->nouveauSolde;
    }

    public function setNouveauSolde(string $nouveauSolde): void
    {
        $this->nouveauSolde = $nouveauSolde;
    }
}