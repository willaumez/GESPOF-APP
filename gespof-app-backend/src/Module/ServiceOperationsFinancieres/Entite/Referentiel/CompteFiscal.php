<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Referentiel;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Compte des recettes fiscales, extrait quand il est actif (son groupe aussi).
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_fiscal_compte')]
class CompteFiscal
{
    public const EXERCICES = [
        'COURANT' => 'Courant',
        'ANTERIEUR' => 'Antérieur',
        'INDEFINI' => 'Indéfini',
    ];

    #[ORM\Id]
    #[ORM\Column(name: 'compte', type: Types::STRING, length: 10)]
    private string $compte;

    #[ORM\Column(name: 'libelle', type: Types::STRING, length: 255)]
    private string $libelle;

    #[ORM\ManyToOne(targetEntity: GroupeCompteFiscal::class)]
    #[ORM\JoinColumn(name: 'groupe_code', referencedColumnName: 'code', nullable: false)]
    private GroupeCompteFiscal $groupe;

    #[ORM\Column(name: 'exercice', type: Types::STRING, length: 12)]
    private string $exercice;

    /** Contrôle fiscal ou contentieux : écarté si le paramètre de la chaîne le demande. */
    #[ORM\Column(name: 'controle_contentieux', type: Types::BOOLEAN, options: ['default' => false])]
    private bool $controleContentieux = false;

    /** Pris quelle que soit la disponibilité (précomptes TVA du Trésor) ; sinon N et B seulement. */
    #[ORM\Column(name: 'disponibilite_ordre', type: Types::BOOLEAN, options: ['default' => false])]
    private bool $disponibiliteOrdre = false;

    /** Alerte seulement : ses lignes retenues sont probablement pétrolières. */
    #[ORM\Column(name: 'petroliere_probable', type: Types::BOOLEAN, options: ['default' => false])]
    private bool $petroliereProbable = false;

    #[ORM\Column(name: 'ordre', type: Types::INTEGER, options: ['default' => 0])]
    private int $ordre = 0;

    #[ORM\Column(name: 'actif', type: Types::BOOLEAN, options: ['default' => true])]
    private bool $actif = true;

    public function __construct(string $compte, string $libelle, GroupeCompteFiscal $groupe, string $exercice)
    {
        $this->compte = $compte;
        $this->libelle = $libelle;
        $this->groupe = $groupe;
        $this->exercice = $exercice;
    }

    public function getCompte(): string
    {
        return $this->compte;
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

    public function getGroupe(): GroupeCompteFiscal
    {
        return $this->groupe;
    }

    public function setGroupe(GroupeCompteFiscal $groupe): static
    {
        $this->groupe = $groupe;

        return $this;
    }

    public function getExercice(): string
    {
        return $this->exercice;
    }

    public function setExercice(string $exercice): static
    {
        $this->exercice = $exercice;

        return $this;
    }

    public function isControleContentieux(): bool
    {
        return $this->controleContentieux;
    }

    public function setControleContentieux(bool $controleContentieux): static
    {
        $this->controleContentieux = $controleContentieux;

        return $this;
    }

    public function isDisponibiliteOrdre(): bool
    {
        return $this->disponibiliteOrdre;
    }

    public function setDisponibiliteOrdre(bool $disponibiliteOrdre): static
    {
        $this->disponibiliteOrdre = $disponibiliteOrdre;

        return $this;
    }

    public function isPetroliereProbable(): bool
    {
        return $this->petroliereProbable;
    }

    public function setPetroliereProbable(bool $petroliereProbable): static
    {
        $this->petroliereProbable = $petroliereProbable;

        return $this;
    }

    public function getOrdre(): int
    {
        return $this->ordre;
    }

    public function setOrdre(int $ordre): static
    {
        $this->ordre = $ordre;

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
