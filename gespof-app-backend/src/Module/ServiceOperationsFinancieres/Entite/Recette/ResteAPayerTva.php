<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Recette;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Reste à payer d'un mandat de remboursement de TVA à la date de situation. Remplacé en entier à
 * chaque relance.
 *
 * Oracle ne donne que le solde du jour de la lecture : les mandats émis avant la date de situation et
 * réglés après (PAYE_APRES) s'y ajoutent.
 */
#[ORM\Entity]
#[ORM\Table(name: 'sof_tva_rap')]
#[ORM\UniqueConstraint(name: 'uniq_sof_tva_rap_cle', columns: ['execution_id', 'cle'])]
class ResteAPayerTva
{
    public const SOLDE = 'SOLDE';
    public const ORDONNE = 'ORDONNE';
    public const PAYE_APRES = 'PAYE_APRES';

    public const GENRES = [
        self::SOLDE => 'Reste à ordonnancer',
        self::ORDONNE => 'Ordonnancé, pas encore réglé',
        self::PAYE_APRES => 'Réglé après la date de situation',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: ExecutionTva::class)]
    #[ORM\JoinColumn(name: 'execution_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private ExecutionTva $execution;

    /** Clé : genre|n_emis|n_regl. */
    #[ORM\Column(name: 'cle', type: Types::STRING, length: 64)]
    private string $cle;

    #[ORM\Column(name: 'genre', type: Types::STRING, length: 12)]
    private string $genre;

    #[ORM\Column(name: 'n_emis', type: Types::STRING, length: 16)]
    private string $nEmis;

    #[ORM\Column(name: 'n_regl', type: Types::STRING, length: 16, nullable: true)]
    private ?string $nRegl = null;

    #[ORM\Column(name: 'd_emis', type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $dEmis;

    #[ORM\Column(name: 'd_regl', type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dRegl = null;

    #[ORM\Column(name: 'poste', type: Types::STRING, length: 8, nullable: true)]
    private ?string $poste = null;

    #[ORM\Column(name: 'mode_reglement', type: Types::STRING, length: 8, nullable: true)]
    private ?string $modeReglement = null;

    #[ORM\Column(name: 'matricule', type: Types::STRING, length: 16, nullable: true)]
    private ?string $matricule = null;

    #[ORM\Column(name: 'beneficiaire', type: Types::STRING, length: 255, nullable: true)]
    private ?string $beneficiaire = null;

    #[ORM\Column(name: 'montant', type: Types::DECIMAL, precision: 20, scale: 2)]
    private string $montant;

    #[ORM\Column(name: 'objet', type: Types::STRING, length: 255, nullable: true)]
    private ?string $objet = null;

    #[ORM\Column(name: 'blocage', type: Types::STRING, length: 255, nullable: true)]
    private ?string $blocage = null;
}
