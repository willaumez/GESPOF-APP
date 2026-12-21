<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Periode\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Consolidation\MontantMensuelRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Periode\Exception\ExerciceIntrouvableException;
use App\Module\ServiceOperationsFinancieres\Commun\Periode\Repository\ExerciceRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Periode\Repository\PeriodeRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Periode\Support\CreationExerciceCalcul;
use App\Module\ServiceOperationsFinancieres\Entite\Exercice;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\MontantMensuel;
use App\Module\ServiceOperationsFinancieres\Enum\LoiEnVigueur;
use App\Module\ServiceOperationsFinancieres\Enum\OrigineMontantMensuel;
use App\Module\ServiceOperationsFinancieres\Enum\StatutExercice;
use App\Module\ServiceOperationsFinancieres\Enum\StatutPeriode;
use App\Module\ServiceOperationsFinancieres\Parametrage\Service\RapParametreService;
use App\Module\ServiceOperationsFinancieres\Srot\Service\FicheDepotsService;
use App\Shared\Exception\ConflitMetierException;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockFactory;

/**
 * Lot 17 — clôture N / ouverture N+1 (périodes, N1, verrouillage, assistant).
 */
final class ExerciceClotureOuvertureService
{
    /** Référentiels propres à un exercice (assistant ouverture). */
    public const REFERENTIELS_EXERCICE = [
        ['code' => 'lf_recettes', 'libelle' => 'LF recettes'],
        ['code' => 'lf_depenses', 'libelle' => 'LF dépenses'],
        ['code' => 'taux_recettes_affectees', 'libelle' => 'Taux recettes affectées'],
        ['code' => 'plans_previsions', 'libelle' => 'Plans et prévisions'],
        ['code' => 'programme_titres', 'libelle' => 'Programme des titres'],
        ['code' => 'service_dette', 'libelle' => 'Service de la dette'],
        ['code' => 'recettes_exceptionnelles', 'libelle' => 'Recettes exceptionnelles'],
        ['code' => 'grilles_depenses_manuelles', 'libelle' => 'Grilles dépenses manuelles'],
    ];

    public function __construct(
        private readonly ExerciceRepository $exerciceRepository,
        private readonly PeriodeRepository $periodeRepository,
        private readonly MontantMensuelRepository $montantMensuelRepository,
        private readonly FicheDepotsService $ficheDepotsService,
        private readonly RapParametreService $rapParametreService,
        private readonly EntityManagerInterface $em,
        #[Autowire(service: 'sof.lock.factory')]
        private readonly LockFactory $verrous,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function cloturer(int $annee, bool $provisoire = false): array
    {
        $exercice = $this->exiger($annee);
        if (!$exercice->estOuvert()) {
            throw new DonneesInvalidesException(sprintf('L\'exercice %d est déjà clôturé.', $annee));
        }

        $decembre = $this->periodeRepository->trouver($annee, 12);
        $decembrePublie = $decembre instanceof Periode
            && $decembre->getStatut() === StatutPeriode::PUBLIEE;

        if (!$decembrePublie && !$provisoire) {
            throw new DonneesInvalidesException(
                sprintf(
                    'Clôture de %d refusée : décembre doit être publié. Utilisez --provisoire pour une clôture provisoire.',
                    $annee,
                ),
            );
        }

        // Verrouille toutes les périodes (plus d'import / ajustement / republication).
        foreach ($this->periodeRepository->listerParExercice($annee) as $p) {
            if ($p->getStatut() !== StatutPeriode::PUBLIEE) {
                $p->setStatut(StatutPeriode::PUBLIEE);
            }
        }

        $exercice->cloturer(null, $provisoire);
        $this->em->flush();

        return [
            'exercice' => $this->serialiserCourt($exercice),
            'provisoire' => $provisoire,
            'decembre_publie' => $decembrePublie,
            'bandeau' => $provisoire
                ? sprintf('Exercice %d clôturé à titre provisoire (décembre non publié).', $annee)
                : null,
            'periodes_verrouillees' => \count($this->periodeRepository->listerParExercice($annee)),
        ];
    }

    /**
     * Réouverture administrateur (motif tracé côté ValidationPeriode / journal appelant).
     *
     * @return array<string, mixed>
     */
    public function rouvrir(int $annee, string $motif): array
    {
        $motif = trim($motif);
        if ($motif === '') {
            throw new DonneesInvalidesException('Un motif est obligatoire pour rouvrir l\'exercice.');
        }
        $exercice = $this->exiger($annee);
        if ($exercice->estOuvert()) {
            throw new DonneesInvalidesException(sprintf('L\'exercice %d est déjà ouvert.', $annee));
        }
        $exercice->rouvrir();
        $this->em->flush();

        return [
            'exercice' => $this->serialiserCourt($exercice),
            'motif' => $motif,
            'message' => sprintf('Exercice %d rouvert (%s).', $annee, $motif),
        ];
    }

    /**
     * Ouvre N+1 : son premier mois, balance entrée, paramètres dérivés, copie N1.
     *
     * @return array<string, mixed>
     */
    public function ouvrir(int $anneeSource): array
    {
        $source = $this->exiger($anneeSource);
        if ($source->estOuvert()) {
            throw new DonneesInvalidesException(
                sprintf('Clôturez d\'abord l\'exercice %d avant d\'ouvrir %d.', $anneeSource, $anneeSource + 1),
            );
        }

        $nouvelleAnnee = $anneeSource + 1;
        if ($this->exerciceRepository->findByAnnee($nouvelleAnnee) instanceof Exercice) {
            throw new DonneesInvalidesException(sprintf('L\'exercice %d existe déjà.', $nouvelleAnnee));
        }

        $annee2 = $nouvelleAnnee % 100;
        $prefixeAd = $annee2;
        $balance = $this->ficheDepotsService->balanceInitialeCalculee($nouvelleAnnee);
        $soldeClotureN = $this->ficheDepotsService->balanceInitialeCalculee($anneeSource);

        $nouveau = new Exercice(
            $nouvelleAnnee,
            $balance,
            $source->getLoiEnVigueur() ?? LoiEnVigueur::LFI,
            $prefixeAd,
            $source->getDelaiArriereJours(),
            StatutExercice::OUVERT,
            new \DateTimeImmutable(sprintf('%d-01-02', $nouvelleAnnee)),
        );
        $this->em->persist($nouveau);
        $this->em->flush();

        $moisInitial = $this->ouvrirMoisInitial($nouveau);

        $nbN1 = $this->copierExecutionVersN1($anneeSource, $nouvelleAnnee);
        $nbRapParams = $this->rapParametreService->copierExercice($anneeSource, $nouvelleAnnee);

        return [
            'exercice' => $this->serialiserCourt($nouveau),
            'annee2' => $annee2,
            'prefixe_ad' => $prefixeAd,
            'periodes_creees' => 1,
            'topbar_cible' => sprintf('%d-%02d', $nouvelleAnnee, $moisInitial),
            'balance_entree' => $balance,
            'solde_cloture_n' => $soldeClotureN,
            'ecart_balance' => bcsub($balance, $soldeClotureN, 2),
            'execution_n1_lignes' => $nbN1,
            'rap_parametres_copies' => $nbRapParams,
            'assistant' => $this->etatAssistant($nouvelleAnnee),
        ];
    }

    /**
     * Crée l'exercice d'une année absente et ouvre un seul mois (« Définir l'exercice » de la
     * barre du haut) : voir CreationExerciceCalcul::moisInitial(). Ne clôture rien et ne recopie pas l'exécution N-1 :
     * c'est le rôle de l'ouverture officielle (ouvrir()). Paramètres (loi en vigueur, délai
     * d'arriéré) repris de l'exercice le plus proche ; préfixe AD = deux derniers chiffres de
     * l'année ; balance initiale calculée depuis la Fiche de dépôts.
     *
     * @return array<string, mixed>
     */
    public function creer(int $annee): array
    {
        // Deux clics ou deux utilisateurs : une seule création (l'année est unique).
        $verrou = $this->verrous->createLock(sprintf('sof_exercice_creation:%d', $annee), 60.0);
        $verrou->acquire(true);
        try {
            $motif = CreationExerciceCalcul::motifRefus($annee, $this->exerciceRepository->findByAnnee($annee) instanceof Exercice);
            if ($motif !== null) {
                throw new DonneesInvalidesException($motif);
            }

            $annees = array_map(static fn (Exercice $e): int => $e->getAnnee(), $this->exerciceRepository->findAll());
            $anneeSource = CreationExerciceCalcul::anneeSourceParametres($annees, $annee);
            $source = $anneeSource !== null ? $this->exerciceRepository->findByAnnee($anneeSource) : null;
            $balance = $this->ficheDepotsService->balanceInitialeCalculee($annee);

            // Exercice et premier mois ensemble, ou rien (pas d'exercice sans période).
            [$nouveau, $moisInitial] = $this->em->wrapInTransaction(function () use ($annee, $balance, $source): array {
                $exercice = new Exercice(
                    $annee,
                    $balance,
                    $source?->getLoiEnVigueur() ?? LoiEnVigueur::LFI,
                    CreationExerciceCalcul::prefixeAd($annee),
                    $source?->getDelaiArriereJours() ?? 90,
                    StatutExercice::OUVERT,
                );
                $this->em->persist($exercice);
                $this->em->flush();

                return [$exercice, $this->ouvrirMoisInitial($exercice)];
            });

            return [
                'exercice' => $this->serialiserCourt($nouveau),
                'periodes_creees' => 1,
                'parametres_repris_de' => $anneeSource,
                'balance_entree' => $balance,
                'topbar_cible' => sprintf('%d-%02d', $annee, $moisInitial),
            ];
        } finally {
            $verrou->release();
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function etatAssistant(int $annee): array
    {
        $exercice = $this->exerciceRepository->findByAnnee($annee);
        $refs = [];
        foreach (self::REFERENTIELS_EXERCICE as $r) {
            $refs[] = [
                'code' => $r['code'],
                'libelle' => $r['libelle'],
                'etat' => 'a_saisir',
            ];
        }

        $periodes = $exercice instanceof Exercice
            ? $this->periodeRepository->listerParExercice($annee)
            : [];

        return [
            'exercice' => $annee,
            'exercice_existe' => $exercice instanceof Exercice,
            'annee2' => $annee % 100,
            'prefixe_ad' => $annee % 100,
            'nb_periodes' => \count($periodes),
            'referentiels' => $refs,
            'pret' => $exercice instanceof Exercice && $periodes !== [],
            'manque' => $exercice instanceof Exercice
                ? array_map(static fn (array $r): string => $r['libelle'], $refs)
                : ['Créer l\'exercice'],
            'bloque_publication_janvier' => !($exercice instanceof Exercice && \count($periodes) >= 1),
            'message' => 'Les versions de référentiels dont la validité couvre le 01/01 restent en vigueur (pas de copie).',
        ];
    }

    /**
     * Seul mois ouvert à la création. Sans passer par PeriodeService::ouvrir(), qui exige le mois
     * précédent : en cours d'année, le premier mois ouvert n'est pas janvier.
     */
    private function ouvrirMoisInitial(Exercice $exercice): int
    {
        $mois = CreationExerciceCalcul::moisInitial($exercice->getAnnee(), new \DateTimeImmutable());
        $this->em->persist(new Periode($exercice, $mois, StatutPeriode::OUVERTE));
        $this->em->flush();

        return $mois;
    }

    /** Refuse l'import si l'exercice de la période est clôturé. */
    public function assertImportAutorise(Periode $periode): void
    {
        $ex = $periode->getExercice();
        if ($ex->estVerrouillePourImport()) {
            throw new ConflitMetierException(sprintf(
                'Import refusé : l\'exercice %d est %s. Rouverture réservée à un administrateur (motif obligatoire).',
                $ex->getAnnee(),
                $ex->estClotureProvisoire() ? 'clôturé à titre provisoire' : 'clôturé',
            ));
        }
    }

    /**
     * Classement courant / antérieur selon l'exercice du règlement vs période.
     *
     * @return 'courant'|'anterieur'
     */
    public static function classerExerciceReglement(int $exerciceReglement, int $exercicePeriode): string
    {
        return $exerciceReglement < $exercicePeriode ? 'anterieur' : 'courant';
    }

    private function copierExecutionVersN1(int $anneeSource, int $anneeCible): int
    {
        $sources = $this->montantMensuelRepository->listerParExercice(
            $anneeSource,
            OrigineMontantMensuel::AUTO,
        );
        if ($sources === []) {
            // Repli : tout montant hors N1 de l'année source.
            $sources = array_values(array_filter(
                $this->montantMensuelRepository->listerParExercice($anneeSource),
                static fn (MontantMensuel $m): bool => $m->getOrigine() !== OrigineMontantMensuel::N1,
            ));
        }

        $this->montantMensuelRepository->supprimerParExerciceEtOrigine(
            $anneeCible,
            OrigineMontantMensuel::N1,
        );

        $nb = 0;
        foreach ($sources as $m) {
            $copie = new MontantMensuel(
                $anneeCible,
                $m->getSens(),
                $m->getRubriqueCode(),
                $m->getMois(),
                OrigineMontantMensuel::N1,
                $m->getMontant(),
            );
            $this->em->persist($copie);
            ++$nb;
        }
        $this->em->flush();

        return $nb;
    }

    private function exiger(int $annee): Exercice
    {
        $exercice = $this->exerciceRepository->findByAnnee($annee);
        if (!$exercice instanceof Exercice) {
            throw new ExerciceIntrouvableException(sprintf('Exercice %d introuvable.', $annee));
        }

        return $exercice;
    }

    /**
     * @return array<string, mixed>
     */
    private function serialiserCourt(Exercice $e): array
    {
        return [
            'annee' => $e->getAnnee(),
            'statut' => $e->getStatut()->value,
            'statut_libelle' => $e->libelleStatut(),
            'ouvert' => $e->estOuvert(),
            'provisoire' => $e->estClotureProvisoire(),
            'date_cloture' => $e->getDateCloture()?->format('Y-m-d'),
            'prefixe_ad' => $e->getPrefixeAd(),
            'annee2' => $e->getAnnee() % 100,
            'balance_initiale' => $e->getBalanceInitiale(),
        ];
    }
}
