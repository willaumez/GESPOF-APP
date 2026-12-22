<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Tva;

use App\Module\ServiceOperationsFinancieres\Commun\Audit\JournalAuditService;
use App\Module\ServiceOperationsFinancieres\Commun\Consolidation\HorsSrotValeurRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Periode\Repository\PeriodeRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Support\Montant;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\HorsSrotValeur;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\TauxChange;
use App\Shared\Entite\Utilisateur;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Taux de change par mois et RMP Assala (montant saisi en USD × taux moyen USD/XAF du mois), pour la
 * synthèse TOFE de la TVA. Montant saisi mais non reporté dans la SROT.
 */
final class ConversionTvaService
{
    /** Devises gérées par défaut côté taux de change. */
    public const DEVISES = ['USD', 'EUR'];

    private const DEVISE_RMP = 'USD';
    private const CODE_RMP_USD = 'RMP_ASSALA_USD';

    /** Montant USD d'un mois non saisi (SPEC §5.4). */
    private const RMP_USD_DEFAUT = '3000000';

    public function __construct(
        private readonly TauxChangeRepository $tauxChangeRepository,
        private readonly HorsSrotValeurRepository $horsSrotValeurRepository,
        private readonly PeriodeRepository $periodeRepository,
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
        private readonly JournalAuditService $journalAuditService,
    ) {
    }

    /**
     * RMP Assala d'un mois. Sans taux : pas de montant en XAF.
     *
     * @return array{annee: int, mois: int, devise: string, taux_usd_xaf: ?string, rmp_assala_usd: string, rmp_assala_saisie: bool, rmp_assala_xaf: ?string}
     */
    public function conversion(int $annee, int $mois): array
    {
        $taux = $this->tauxChangeRepository->trouver($annee, $mois, self::DEVISE_RMP)?->getTaux();
        $saisie = $this->horsSrotValeurRepository->trouver($annee, $mois, self::CODE_RMP_USD)?->getValeur() ?? '';
        $usd = Montant::normaliser($saisie !== '' ? $saisie : self::RMP_USD_DEFAUT);

        return [
            'annee' => $annee,
            'mois' => $mois,
            'devise' => self::DEVISE_RMP,
            'taux_usd_xaf' => $taux,
            'rmp_assala_usd' => $usd,
            'rmp_assala_saisie' => $saisie !== '',
            'rmp_assala_xaf' => $taux !== null ? bcmul($usd, $taux, 2) : null,
        ];
    }

    /**
     * Enregistre le montant USD de la RMP Assala pour le mois de la période.
     *
     * @return array<string, mixed> {@see self::conversion}
     */
    public function enregistrerRmpAssala(?int $periodeId, string $montantUsd): array
    {
        $periode = $periodeId !== null ? $this->periodeRepository->find($periodeId) : null;
        if (!$periode instanceof Periode) {
            throw new DonneesInvalidesException('Aucune période SROT pour ce mois.');
        }
        $usd = str_replace([' ', "\u{00A0}", "\u{202F}", ','], ['', '', '', '.'], trim($montantUsd));
        if ($usd === '' || !is_numeric($usd) || bccomp($usd, '0', 2) < 0) {
            throw new DonneesInvalidesException('Montant USD Assala invalide.');
        }
        $usd = Montant::normaliser($usd);
        $annee = $periode->getExercice()->getAnnee();
        $mois = $periode->getMois();

        $ligne = $this->horsSrotValeurRepository->trouver($annee, $mois, self::CODE_RMP_USD);
        $avant = $ligne?->getValeur();
        if ($ligne instanceof HorsSrotValeur) {
            $ligne->setValeur($usd);
        } else {
            $this->em->persist(new HorsSrotValeur($annee, $mois, self::CODE_RMP_USD, $usd));
        }
        $this->em->flush();
        $this->journaliser('hors_srot_valeur', self::CODE_RMP_USD.'/'.$annee.'/'.$mois, $avant !== null ? ['usd' => $avant] : null, ['usd' => $usd]);

        return $this->conversion($annee, $mois);
    }

    /**
     * @return array{exercice_annee: int|null, devises: list<string>, taux: list<array{mois: int, devise: string, taux: string}>, message: string|null}
     */
    public function tauxChange(?int $exerciceAnnee, ?int $periodeId): array
    {
        $periode = match (true) {
            $exerciceAnnee !== null => null,
            $periodeId !== null => $this->periodeRepository->find($periodeId),
            default => $this->periodeRepository->createQueryBuilder('p')->orderBy('p.exercice', 'DESC')->setMaxResults(1)->getQuery()->getOneOrNullResult(),
        };
        $annee = $exerciceAnnee ?? ($periode instanceof Periode ? $periode->getExercice()->getAnnee() : null);

        return [
            'exercice_annee' => $annee,
            'devises' => self::DEVISES,
            'taux' => $annee === null ? [] : array_map(
                static fn (TauxChange $t): array => ['mois' => $t->getMois(), 'devise' => $t->getDevise(), 'taux' => $t->getTaux()],
                $this->tauxChangeRepository->listerParExercice($annee),
            ),
            'message' => $annee === null ? 'Aucun exercice.' : null,
        ];
    }

    /**
     * @param list<array<string, mixed>> $taux [{mois, devise, taux}]
     *
     * @return array<string, mixed> {@see self::tauxChange}
     */
    public function enregistrerTauxChange(int $exerciceAnnee, array $taux): array
    {
        if ($exerciceAnnee < 2000 || $exerciceAnnee > 2100) {
            throw new DonneesInvalidesException('Exercice invalide.');
        }
        if ($taux === []) {
            throw new DonneesInvalidesException('Aucun taux fourni.');
        }
        // Tout est vérifié avant la première écriture.
        $valeurs = [];
        foreach ($taux as $i => $t) {
            $mois = $t['mois'] ?? null;
            $devise = strtoupper(trim((string) ($t['devise'] ?? '')));
            $valeur = str_replace([' ', "\u{00A0}", "\u{202F}", ','], ['', '', '', '.'], trim((string) ($t['taux'] ?? '')));
            $erreur = match (true) {
                !is_numeric($mois) || (int) $mois < 1 || (int) $mois > 12 => 'mois invalide (1–12)',
                preg_match('/^[A-Z]{3}$/', $devise) !== 1 => 'devise invalide (code ISO sur 3 lettres)',
                preg_match('/^\d{1,12}(\.\d+)?$/', $valeur) !== 1 => 'taux invalide',
                bccomp($valeur, '0', 6) <= 0 => 'le taux doit être > 0',
                default => null,
            };
            if ($erreur !== null) {
                throw new DonneesInvalidesException(sprintf('Ligne %d : %s.', $i + 1, $erreur));
            }
            $valeurs[(int) $mois.'|'.$devise] = bcadd($valeur, '0', 6);
        }
        foreach ($valeurs as $cle => $valeur) {
            [$mois, $devise] = explode('|', $cle);
            $ligne = $this->tauxChangeRepository->trouver($exerciceAnnee, (int) $mois, $devise);
            if ($ligne instanceof TauxChange) {
                $ligne->setTaux($valeur);
            } else {
                $this->em->persist(new TauxChange($exerciceAnnee, (int) $mois, $devise, $valeur));
            }
        }
        $this->em->flush();
        $this->journaliser('taux_change', (string) $exerciceAnnee, null, ['taux' => $valeurs]);

        return $this->tauxChange($exerciceAnnee, null);
    }

    /**
     * @param array<string, mixed>|null $avant
     * @param array<string, mixed>      $apres
     */
    private function journaliser(string $objet, string $cle, ?array $avant, array $apres): void
    {
        $u = $this->security->getUser();
        $this->journalAuditService->enregistrer('MODIFIER', $objet, $cle, $u instanceof Utilisateur ? $u : null, $avant, $apres);
    }
}
