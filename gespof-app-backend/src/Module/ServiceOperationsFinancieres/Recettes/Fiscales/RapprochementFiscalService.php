<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Fiscales;

use App\Module\ServiceOperationsFinancieres\Commun\Audit\JournalAuditService;
use App\Module\ServiceOperationsFinancieres\Commun\Periode\Repository\PeriodeRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\Rapprochement;
use App\Module\ServiceOperationsFinancieres\Enum\DomaineRapprochement;
use App\Module\ServiceOperationsFinancieres\Enum\ModeRecouvrement;
use App\Module\ServiceOperationsFinancieres\Enum\Mois;
use App\Module\ServiceOperationsFinancieres\Recettes\RapprochementRepository;
use App\Shared\Entite\Utilisateur;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Rapprochement DGI : montants de la chaîne des recettes fiscales (GESPOF) contre le fichier DGI
 * importé, par mode de recouvrement (commentaire et validation du mois) et par ligne SROT.
 *
 * Commentaires et validation : sof_rapprochement, domaine FISCAL, une ligne par mode. La
 * validation vaut pour les montants du moment : s'ils changent, le mois est à revalider.
 */
final class RapprochementFiscalService
{
    public function __construct(
        private readonly TraitementFiscalService $traitement,
        private readonly TraitementFiscalRepository $repository,
        private readonly RapprochementRepository $rapprochements,
        private readonly PeriodeRepository $periodes,
        private readonly EntityManagerInterface $em,
        private readonly JournalAuditService $journalAuditService,
        private readonly Security $security,
    ) {
    }

    /**
     * Rapprochement du mois de fin de la période, et vue annuelle par ligne SROT.
     *
     * @return array<string, mixed>
     */
    public function obtenir(PlageDates $plage): array
    {
        $annee = (int) $plage->fin->format('Y');
        $mois = (int) $plage->fin->format('n');
        $etat = $this->traitement->etatImpots($plage);
        $periode = $this->periodes->trouver($annee, $mois);
        $rangees = $this->rangees($periode);

        $modes = [];
        $commentes = true;
        $valides = $rangees !== [];
        $aChange = false;
        foreach ($etat['controles']['modes'] as $m) {
            $rangee = $rangees[$m['mode']] ?? null;
            // Un mode absent du fichier DGI (précomptes du Trésor) est montré pour information.
            $comparable = ModeRecouvrement::tryFrom($m['mode']) !== null;
            $montants = ['gespof' => $m['gespof'][$mois - 1], 'dgi' => $m['dgi'][$mois - 1], 'ecart' => $m['ecart'][$mois - 1]];
            $commentaire = $rangee?->getCommentaire();
            if ($comparable) {
                $commentes = $commentes && (bccomp($montants['ecart'], '0', 2) === 0 || ($commentaire ?? '') !== '');
                $valides = $valides && ($rangee?->estValide() ?? false);
                $aChange = $aChange || ($rangee !== null && $rangee->estValide() && (
                    bccomp($rangee->getMontantDomf(), $montants['gespof'], 2) !== 0
                    || bccomp($rangee->getMontantExterne(), $montants['dgi'], 2) !== 0
                ));
            }
            $modes[] = ['mode' => $m['mode'], 'libelle' => $m['libelle'], 'comparable' => $comparable] + $montants + ['commentaire' => $commentaire];
        }
        $validee = $valides ? reset($rangees) : null;

        return [
            'annee' => $annee,
            'mois' => $mois,
            'mois_libelle' => Mois::tryFrom($mois)?->libelle(),
            'periode_id' => $periode?->getId(),
            'fichier_dgi' => bccomp($etat['controles']['impot_rd']['dgi'][$mois - 1], '0', 2) !== 0,
            'extraction' => in_array($mois, $etat['mois_extraits'], true),
            'modes' => $modes,
            'ecarts_commentes' => $commentes,
            'valide' => $valides && !$aChange,
            'a_revalider' => $aChange,
            'valide_par' => $validee?->getValidePar(),
            'valide_le' => $validee?->getValideLe()?->format(\DateTimeInterface::ATOM),
            'lignes' => $this->parLigne($annee, $etat['lignes']),
            'impot_rd' => $etat['controles']['impot_rd'],
            'a_repartir' => $etat['a_repartir'],
        ];
    }

    /**
     * Commentaire d'un mode pour une période.
     *
     * @param array<string, mixed> $d periode_id, mode, commentaire
     *
     * @return array<string, mixed>
     */
    public function commenter(array $d): array
    {
        $periode = $this->periode($d['periode_id'] ?? null);
        $mode = ModeRecouvrement::tryFrom(mb_strtoupper(trim((string) ($d['mode'] ?? ''))));
        if ($mode === null) {
            throw new DonneesInvalidesException('Mode de recouvrement inconnu.');
        }
        $commentaire = trim((string) ($d['commentaire'] ?? ''));
        if (mb_strlen($commentaire) > 1000) {
            throw DonneesInvalidesException::pourChamps(['commentaire' => 'Le commentaire ne doit pas dépasser 1 000 caractères.']);
        }

        $rangee = $this->rangee($periode, $mode->value);
        $avant = ['commentaire' => $rangee->getCommentaire()];
        $rangee->setCommentaire($commentaire !== '' ? $commentaire : null)->invalider();
        $this->em->flush();
        $this->journaliser('COMMENTER', $periode, $avant, ['mode' => $mode->value, 'commentaire' => $commentaire]);

        return $this->obtenir($this->plage($periode));
    }

    /**
     * Validation du mois : refusée sans extraction, sans fichier DGI, ou si un écart n'est pas commenté.
     *
     * @param array<string, mixed> $d periode_id
     *
     * @return array<string, mixed>
     */
    public function valider(array $d): array
    {
        $periode = $this->periode($d['periode_id'] ?? null);
        $etat = $this->obtenir($this->plage($periode));
        $refus = match (true) {
            !$etat['extraction'] => 'la chaîne des recettes fiscales n’est pas faite pour ce mois',
            !$etat['fichier_dgi'] => 'le fichier DGI du mois n’est pas importé',
            !$etat['ecarts_commentes'] => 'commentez d’abord chaque écart',
            default => null,
        };
        if ($refus !== null) {
            throw new DonneesInvalidesException(sprintf('Validation impossible : %s.', $refus));
        }

        foreach ($etat['modes'] as $m) {
            if ($m['comparable']) {
                $this->rangee($periode, $m['mode'])
                    ->setMontantDomf($m['gespof'])
                    ->setMontantExterne($m['dgi'])
                    ->valider($this->nomActeur());
            }
        }
        $this->em->flush();
        $this->journaliser('VALIDER', $periode, null, ['modes' => array_column($etat['modes'], 'ecart', 'mode')]);

        return $this->obtenir($this->plage($periode));
    }

    /**
     * GESPOF (montant reporté) contre DGI, par ligne SROT et par mois.
     *
     * @param list<array<string, mixed>> $lignes
     *
     * @return list<array<string, mixed>>
     */
    private function parLigne(int $annee, array $lignes): array
    {
        $zeros = array_fill(0, 12, '0.00');
        $dgi = [];
        foreach ($this->repository->dgiParLigne($annee) as $l) {
            $dgi[$l['ligne_srot']] ??= $zeros;
            $dgi[$l['ligne_srot']][$l['mois'] - 1] = bcadd($l['montant'], '0', 2);
        }
        $out = [];
        $ajouter = static function (string $code, string $libelle, array $gespof, array $externe) use (&$out): void {
            $out[] = [
                'code' => $code,
                'libelle' => $libelle,
                'gespof' => $gespof,
                'dgi' => $externe,
                'ecart' => array_map(static fn (string $a, string $b): string => bcsub($a, $b, 2), $gespof, $externe),
            ];
        };
        foreach ($lignes as $l) {
            $ajouter($l['code'], $l['libelle'], $l['total'], $dgi[$l['code']] ?? $zeros);
            unset($dgi[$l['code']]);
        }
        foreach ($dgi as $code => $montants) {
            $ajouter((string) $code, 'Ligne hors impôts', $zeros, $montants);
        }

        return $out;
    }

    /**
     * @return array<string, Rapprochement> par mode
     */
    private function rangees(?Periode $periode): array
    {
        $out = [];
        if ($periode?->getId() !== null) {
            foreach ($this->rapprochements->listerParPeriodeDomaine((int) $periode->getId(), DomaineRapprochement::FISCAL) as $r) {
                $out[$r->getCle()] = $r;
            }
        }

        return $out;
    }

    private function rangee(Periode $periode, string $mode): Rapprochement
    {
        $rangee = $this->rapprochements->trouver((int) $periode->getId(), DomaineRapprochement::FISCAL, $mode);
        if ($rangee === null) {
            $rangee = new Rapprochement($periode, DomaineRapprochement::FISCAL, $mode, '0.00', '0.00');
            $this->em->persist($rangee);
        }

        return $rangee;
    }

    private function periode(mixed $id): Periode
    {
        $periode = is_numeric($id) ? $this->periodes->find((int) $id) : null;

        return $periode instanceof Periode ? $periode : throw new DonneesInvalidesException('Période SROT introuvable.');
    }

    private function plage(Periode $periode): PlageDates
    {
        $debut = new \DateTimeImmutable(sprintf('%04d-%02d-01', $periode->getExercice()->getAnnee(), $periode->getMois()));

        return new PlageDates($debut, $debut->modify('last day of this month'));
    }

    private function nomActeur(): string
    {
        $u = $this->security->getUser();

        return $u instanceof Utilisateur ? trim($u->getPrenom().' '.$u->getNom()) : 'Chef SOF';
    }

    /**
     * @param array<string, mixed>|null $avant
     * @param array<string, mixed>      $apres
     */
    private function journaliser(string $action, Periode $periode, ?array $avant, array $apres): void
    {
        $u = $this->security->getUser();
        $this->journalAuditService->enregistrer($action, 'rapprochement_fiscal', (string) $periode->getId(), $u instanceof Utilisateur ? $u : null, $avant, $apres);
    }
}
