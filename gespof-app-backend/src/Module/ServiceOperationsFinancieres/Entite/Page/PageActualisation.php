<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Entite\Page;

use App\Module\ServiceOperationsFinancieres\Commun\Page\Repository\PageActualisationRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: PageActualisationRepository::class)]
#[ORM\Table(name: 'sof_page_actualisation')]
#[ORM\Index(name: 'idx_sof_page_act_code', columns: ['page_code', 'etat'])]
class PageActualisation
{
    public const ETAT_EN_COURS = 'EN_COURS';
    public const ETAT_A_VALIDER = 'A_VALIDER';
    public const ETAT_OK = 'OK';
    public const ETAT_ERREUR = 'ERREUR';

    public const ETAPE_ORACLE = 'oracle';
    public const ETAPE_METIER = 'metier';
    public const ETAPE_SAUVEGARDE = 'sauvegarde';
    public const ETAPE_SYNTHESE = 'synthese';
    public const ETAPE_VALIDATION = 'validation';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(name: 'page_code', type: Types::STRING, length: 96)]
    private string $pageCode;

    #[ORM\Column(name: 'date_debut', type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $dateDebut;

    #[ORM\Column(name: 'date_fin', type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $dateFin;

    #[ORM\Column(name: 'periode_id', type: Types::INTEGER, nullable: true)]
    private ?int $periodeId = null;

    #[ORM\Column(name: 'etat', type: Types::STRING, length: 16)]
    private string $etat = self::ETAT_EN_COURS;

    #[ORM\Column(name: 'progression', type: Types::INTEGER)]
    private int $progression = 0;

    #[ORM\Column(name: 'etape', type: Types::STRING, length: 32, nullable: true)]
    private ?string $etape = null;

    #[ORM\Column(name: 'message', type: Types::TEXT, nullable: true)]
    private ?string $message = null;

    /**
     * @var list<array{code: string, libelle: string, pourcentage: int, statut: string, debut_le?: string}>
     */
    #[ORM\Column(name: 'detail_etapes', type: Types::JSON)]
    private array $detailEtapes = [];

    /** Aperçu / résumé avant validation manuelle. */
    #[ORM\Column(name: 'resultat', type: Types::JSON, nullable: true)]
    private ?array $resultat = null;

    #[ORM\Column(name: 'auteur', type: Types::STRING, length: 128, nullable: true)]
    private ?string $auteur = null;

    #[ORM\Column(name: 'cree_le', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $creeLe;

    #[ORM\Column(name: 'termine_le', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $termineLe = null;

    /**
     * @param list<array{code: string, libelle: string, pourcentage: int, statut: string}>|null $detailEtapes
     */
    public function __construct(
        string $pageCode,
        \DateTimeImmutable $dateDebut,
        \DateTimeImmutable $dateFin,
        ?int $periodeId = null,
        ?string $auteur = null,
        ?array $detailEtapes = null,
    ) {
        $this->pageCode = $pageCode;
        $this->dateDebut = $dateDebut;
        $this->dateFin = $dateFin;
        $this->periodeId = $periodeId;
        $this->auteur = $auteur;
        $this->creeLe = new \DateTimeImmutable();
        $this->detailEtapes = $detailEtapes ?? [
            ['code' => self::ETAPE_ORACLE, 'libelle' => 'Lecture Oracle', 'pourcentage' => 0, 'statut' => 'attente'],
            ['code' => self::ETAPE_METIER, 'libelle' => 'Traitement métier', 'pourcentage' => 0, 'statut' => 'attente'],
            ['code' => self::ETAPE_VALIDATION, 'libelle' => 'Validation d’enregistrement', 'pourcentage' => 0, 'statut' => 'attente'],
        ];
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPageCode(): string
    {
        return $this->pageCode;
    }

    public function getDateDebut(): \DateTimeImmutable
    {
        return $this->dateDebut;
    }

    public function getDateFin(): \DateTimeImmutable
    {
        return $this->dateFin;
    }

    public function getPeriodeId(): ?int
    {
        return $this->periodeId;
    }

    public function getEtat(): string
    {
        return $this->etat;
    }

    public function getProgression(): int
    {
        return $this->progression;
    }

    public function getEtape(): ?string
    {
        return $this->etape;
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }

    /**
     * @return list<array{code: string, libelle: string, pourcentage: int, statut: string}>
     */
    public function getDetailEtapes(): array
    {
        return $this->detailEtapes;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getResultat(): ?array
    {
        return $this->resultat;
    }

    public function getAuteur(): ?string
    {
        return $this->auteur;
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }

    public function getTermineLe(): ?\DateTimeImmutable
    {
        return $this->termineLe;
    }

    public function progresser(string $etape, int $progression, string $message, ?string $statutEtape = 'en_cours'): void
    {
        $this->etape = $etape;
        // Jamais redescendre (évite 60 → 5 si flush/race).
        $this->progression = max($this->progression, max(0, min(99, $progression)));
        $this->message = $message;
        if ($this->etat !== self::ETAT_EN_COURS) {
            // Reprise après « À valider » : l'attente utilisateur ne compte pas dans la durée de l'étape.
            foreach ($this->detailEtapes as $i => $e) {
                if ($e['code'] === $etape) {
                    unset($this->detailEtapes[$i]['debut_le']);
                }
            }
        }
        $this->etat = self::ETAT_EN_COURS;
        $this->majDetail($etape, $statutEtape ?? 'en_cours');
    }

    /**
     * @param array<string, mixed> $resultat
     */
    public function attendreValidation(array $resultat, string $message = 'Prêt à enregistrer — validez pour confirmer.'): void
    {
        $this->etat = self::ETAT_A_VALIDER;
        $this->progression = 90;
        $this->etape = self::ETAPE_VALIDATION;
        $this->message = $message;
        $this->resultat = $resultat;
        $this->termineLe = null;
        $this->majDetail(self::ETAPE_SYNTHESE, 'ok');
        $this->majDetail(self::ETAPE_VALIDATION, 'en_cours');
    }

    /**
     * Job automatique (préchargement) : ne garder que les comptes d'écarts, pas les tableaux
     * de comparaison ligne à ligne, pour ne pas alourdir sof_page_actualisation.
     */
    public function allegerResultat(): void
    {
        if ($this->resultat === null) {
            return;
        }
        $resume = static fn (mixed $t): array => \is_array($t) && \is_array($t['resume'] ?? null) ? ['resume' => $t['resume']] : [];
        $leger = [
            'page_code' => $this->resultat['page_code'] ?? $this->pageCode,
            'automatique' => true,
            'tableau' => $resume($this->resultat['tableau'] ?? null),
        ];
        if (\is_array($this->resultat['tableaux'] ?? null)) {
            $leger['tableaux'] = array_values(array_map(
                static fn (mixed $o): array => \is_array($o) ? [
                    'cle' => $o['cle'] ?? null,
                    'libelle' => $o['libelle'] ?? null,
                    'tableau' => $resume($o['tableau'] ?? null),
                ] : [],
                $this->resultat['tableaux'],
            ));
        }
        if (\is_array($this->resultat['imports'] ?? null)) {
            $leger['imports'] = $this->resultat['imports'];
        }
        $this->resultat = $leger;
    }

    public function terminerOk(string $message = 'Actualisation terminée.'): void
    {
        $this->etat = self::ETAT_OK;
        $this->progression = 100;
        $this->etape = self::ETAPE_VALIDATION;
        $this->message = $message;
        $this->termineLe = new \DateTimeImmutable();
        foreach ($this->detailEtapes as $i => $e) {
            $this->detailEtapes[$i]['pourcentage'] = 100;
            $this->detailEtapes[$i]['statut'] = 'ok';
        }
    }

    /** Début de l'étape courante (premier passage « en_cours »), ou null si inconnu. */
    public function getDebutEtapeCourante(): ?\DateTimeImmutable
    {
        foreach ($this->detailEtapes as $e) {
            if ($e['code'] !== $this->etape || !isset($e['debut_le'])) {
                continue;
            }
            $d = \DateTimeImmutable::createFromFormat(\DateTimeInterface::ATOM, (string) $e['debut_le']);

            return $d instanceof \DateTimeImmutable ? $d : null;
        }

        return null;
    }

    public function echouer(string $message): void
    {
        $this->etat = self::ETAT_ERREUR;
        $this->message = $message;
        $this->termineLe = new \DateTimeImmutable();
        if ($this->etape !== null) {
            $this->majDetail($this->etape, 'erreur');
        }
    }

    /**
     * Pourcentage d’étape = avancement local (0 / 15-85 / 100), pas le % global du job.
     */
    private function majDetail(string $code, string $statut): void
    {
        foreach ($this->detailEtapes as $i => $e) {
            if ($e['code'] !== $code) {
                continue;
            }
            $this->detailEtapes[$i]['statut'] = $statut;
            $this->detailEtapes[$i]['pourcentage'] = match ($statut) {
                'ok' => 100,
                'erreur' => max(1, min(99, $this->progression)),
                'en_cours' => max(15, min(85, $this->detailEtapes[$i]['pourcentage'] ?: 15)),
                default => 0,
            };
            if ($statut === 'en_cours' && !isset($this->detailEtapes[$i]['debut_le'])) {
                $this->detailEtapes[$i]['debut_le'] = (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM);
            }
            if ($statut === 'en_cours' || $statut === 'ok' || $statut === 'erreur') {
                for ($j = 0; $j < $i; ++$j) {
                    if (\in_array($this->detailEtapes[$j]['statut'], ['attente', 'en_cours'], true)) {
                        $this->detailEtapes[$j]['statut'] = 'ok';
                        $this->detailEtapes[$j]['pourcentage'] = 100;
                    }
                }
            }

            return;
        }
    }
}
