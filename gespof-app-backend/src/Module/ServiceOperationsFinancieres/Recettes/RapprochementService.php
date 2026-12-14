<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes;

use App\Module\ServiceOperationsFinancieres\Commun\Periode\Repository\PeriodeRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\Rapprochement;
use App\Module\ServiceOperationsFinancieres\Enum\DomaineRapprochement;
use App\Module\ServiceOperationsFinancieres\Recettes\Douanes\TraitementDouaneRepository;
use App\Module\ServiceOperationsFinancieres\Recettes\Petrole\TraitementPetroleRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielDouaneRepository;
use App\Shared\Entite\Utilisateur;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Rapprochements DOMF / externe : pétrole avec SRP/DRAP (un montant par type de recette),
 * douanes avec SRD/DRHP (un montant par compte, sous-totaux par type).
 *
 * Le montant DOMF vient du « Traitement du mois » de chaque domaine, toujours à jour :
 *  - pétrole : opérations retenues du mois par type (types actifs avec une ligne SROT) ;
 *  - douanes : lignes retenues du mois par compte (comptes actifs du référentiel « Recettes
 *    douanes », dans l'ordre des types puis des comptes).
 * Un rapprochement validé dont le DOMF change est à revalider.
 */
class RapprochementService
{
    public function __construct(
        private readonly PeriodeRepository $periodeRepository,
        private readonly TraitementPetroleRepository $traitementPetroleRepository,
        private readonly TraitementDouaneRepository $traitementDouaneRepository,
        private readonly ReferentielDouaneRepository $referentielDouane,
        private readonly RapprochementRepository $rapprochementRepository,
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function listerPetrole(?int $periodeId = null): array
    {
        return $this->lister(DomaineRapprochement::PETROLE, $periodeId);
    }

    /**
     * @return array<string, mixed>
     */
    public function listerDouane(
        ?int $periodeId = null,
        ?PlageDates $plage = null,
        bool $rafraichirDomf = false,
    ): array {
        $base = $this->lister(DomaineRapprochement::DOUANE, $periodeId, $plage, $rafraichirDomf);
        /** @var array<string, array<string, mixed>> $parCle */
        $parCle = [];
        foreach ($base['lignes'] as $ligne) {
            if (\is_array($ligne) && isset($ligne['cle'])) {
                $parCle[(string) $ligne['cle']] = $ligne;
            }
        }
        $groupes = [];
        foreach ($this->groupesDouaneReferentiel() as $groupe) {
            $lignes = [];
            foreach (array_keys($groupe['comptes']) as $cle) {
                if (isset($parCle[$cle])) {
                    $lignes[] = $parCle[$cle];
                }
            }
            if ($lignes === []) {
                continue;
            }
            $groupes[] = [
                'libelle' => $groupe['libelle'],
                'type' => $groupe['type'],
                'libelle_total' => $groupe['libelle_total'],
                'lignes' => $lignes,
            ];
        }
        $base['groupes'] = $groupes;

        return $base;
    }

    /**
     * @return array<string, mixed>
     */
    public function lister(
        DomaineRapprochement $domaine,
        ?int $periodeId = null,
        ?PlageDates $plage = null,
        bool $rafraichirDomf = false,
    ): array {
        $periode = $plage?->periode ?? $this->resoudrePeriode($periodeId);
        if (!$periode instanceof Periode || $periode->getId() === null) {
            return [
                'periode' => null,
                'domaine' => $domaine->value,
                'lignes' => [],
                'ecart_total' => '0.00',
                'ecarts_commentes' => true,
                'valide' => false,
                'mode' => 'enregistre',
                'message' => 'Aucune période SROT.',
            ];
        }

        $prefererApercu = $plage instanceof PlageDates
            && !$plage->estPlageMoisEnregistrable(
                \App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support\PeriodeParDefaut::MOIS,
            );

        $cles = $this->clesDomaine($domaine);

        /** @var array<string, Rapprochement> $existants */
        $existants = [];
        foreach ($this->rapprochementRepository->listerParPeriodeDomaine($periode->getId(), $domaine) as $r) {
            $existants[$r->getCle()] = $r;
        }

        // DOMF toujours relu depuis le traitement du mois ($rafraichirDomf n'a plus d'effet).
        unset($rafraichirDomf);
        $domfParCle = $this->montantsDomf($domaine, $periode->getId());

        return $this->assemblerLignesRapprochement(
            $domaine,
            $periode,
            $cles,
            $existants,
            $domfParCle,
            $prefererApercu,
            $plage,
            persister: true,
            appliquerDomf: true,
        );
    }

    /**
     * Ancien aperçu « après Actualiser » (code de page recettes.douanes.rapprochement) : le DOMF
     * vient désormais du traitement du mois, la liste suffit.
     *
     * @return array<string, mixed>
     */
    public function apercuDouaneDepuisSnapshot(?int $periodeId = null, ?PlageDates $plage = null): array
    {
        return $this->listerDouane($periodeId, $plage);
    }

    /**
     * @param array<string, string>              $cles
     * @param array<string, Rapprochement>       $existants
     * @param array<string, string>              $domfParCle
     *
     * @return array<string, mixed>
     */
    private function assemblerLignesRapprochement(
        DomaineRapprochement $domaine,
        Periode $periode,
        array $cles,
        array $existants,
        array $domfParCle,
        bool $prefererApercu,
        ?PlageDates $plage,
        bool $persister,
        bool $appliquerDomf,
    ): array {
        $lignes = [];
        $ecartTotal = '0.00';
        $ecartsCommentes = true;
        $valide = true;

        foreach ($cles as $cle => $libelle) {
            $row = $existants[$cle] ?? null;
            if ($persister) {
                if (!$row instanceof Rapprochement) {
                    $domf = $domfParCle[$cle] ?? '0.00';
                    $row = new Rapprochement($periode, $domaine, $cle, $domf, '0.00');
                    $this->em->persist($row);
                    $existants[$cle] = $row;
                } elseif ($appliquerDomf && isset($domfParCle[$cle])
                    && bccomp($row->getMontantDomf(), $domfParCle[$cle], 2) !== 0
                ) {
                    $row->setMontantDomf($domfParCle[$cle]);
                    // Le traitement du mois a changé les montants retenus : à revalider.
                    $row->invalider();
                }

                $ecart = $row->ecart();
                $ecartTotal = bcadd($ecartTotal, $ecart, 2);
                if (bccomp($ecart, '0.00', 2) !== 0 && ($row->getCommentaire() === null || $row->getCommentaire() === '')) {
                    $ecartsCommentes = false;
                }
                if (!$row->estValide()) {
                    $valide = false;
                }

                $lignes[] = $this->serialiserLigne($row, $libelle);
                continue;
            }

            // Aperçu mémoire : DOMF snapshot + externe / commentaire déjà en base.
            $domf = $appliquerDomf && isset($domfParCle[$cle])
                ? $domfParCle[$cle]
                : ($row instanceof Rapprochement ? $row->getMontantDomf() : '0.00');
            $externe = $row instanceof Rapprochement ? $row->getMontantExterne() : '0.00';
            $commentaire = $row instanceof Rapprochement ? $row->getCommentaire() : null;
            $ecart = bcsub($domf, $externe, 2);
            $ecartTotal = bcadd($ecartTotal, $ecart, 2);
            if (bccomp($ecart, '0.00', 2) !== 0 && ($commentaire === null || $commentaire === '')) {
                $ecartsCommentes = false;
            }
            $estValide = $row instanceof Rapprochement ? $row->estValide() : false;
            if (!$estValide) {
                $valide = false;
            }

            $lignes[] = [
                'cle' => $cle,
                'libelle' => $libelle,
                'montant_domf' => $domf,
                'montant_externe' => $externe,
                'ecart' => $ecart,
                'commentaire' => $commentaire,
                'valide' => $estValide,
                'apercu' => true,
            ];
        }

        if ($persister) {
            $this->em->flush();
        }

        return [
            'periode' => $this->serialiserPeriode($periode),
            'domaine' => $domaine->value,
            'lignes' => $lignes,
            'ecart_total' => $ecartTotal,
            'ecarts_commentes' => $ecartsCommentes,
            'valide' => $valide && $ecartsCommentes,
            'mode' => $persister ? ($prefererApercu ? 'apercu' : 'enregistre') : 'apercu',
            'plage' => $plage instanceof PlageDates
                ? ['debut' => $plage->debutIso(), 'fin' => $plage->finIso()]
                : null,
            'message' => $persister ? null : 'Aperçu — validez pour enregistrer les montants DOMF.',
        ];
    }

    /**
     * @param array{cle?: string, montant_externe?: string|float|int, commentaire?: string|null} $donnees
     *
     * @return array<string, mixed>
     */
    public function enregistrerLigne(
        DomaineRapprochement $domaine,
        int $periodeId,
        array $donnees,
    ): array {
        $periode = $this->periodeRepository->find($periodeId);
        if (!$periode instanceof Periode || $periode->getId() === null) {
            throw new DonneesInvalidesException('Période introuvable.');
        }

        $cle = trim((string) ($donnees['cle'] ?? ''));
        $cles = $this->clesDomaine($domaine);
        if ($cle === '' || !isset($cles[$cle])) {
            throw new DonneesInvalidesException('Clé de rapprochement invalide.');
        }

        $row = $this->rapprochementRepository->trouver($periodeId, $domaine, $cle);
        if (!$row instanceof Rapprochement) {
            $domf = $this->montantsDomf($domaine, $periodeId)[$cle] ?? '0.00';
            $row = new Rapprochement($periode, $domaine, $cle, $domf, '0.00');
            $this->em->persist($row);
        }

        if (array_key_exists('montant_externe', $donnees)) {
            $row->setMontantExterne($this->normaliserMontant($donnees['montant_externe']));
            $row->invalider();
        }
        if (array_key_exists('commentaire', $donnees)) {
            $c = $donnees['commentaire'];
            $row->setCommentaire($c === null ? null : (string) $c);
            $row->invalider();
        }

        $this->em->flush();

        return $this->serialiserLigne($row, $cles[$cle]);
    }

    /**
     * @return array<string, mixed>
     */
    public function valider(DomaineRapprochement $domaine, ?int $periodeId = null, ?PlageDates $plage = null): array
    {
        $etat = $this->lister($domaine, $periodeId, $plage);
        if (($etat['periode']['id'] ?? null) === null) {
            throw new DonneesInvalidesException('Aucune période SROT.');
        }
        if (($etat['mode'] ?? 'enregistre') === 'apercu') {
            throw new DonneesInvalidesException(
                'Validation refusée : la page est en aperçu (plage partielle). Ajustez la topbar au 1er du mois.',
            );
        }
        if (!($etat['ecarts_commentes'] ?? false)) {
            throw new DonneesInvalidesException(
                'Commentez d\'abord tous les écarts non nuls avant de valider.',
            );
        }

        $periode = $this->periodeRepository->find((int) $etat['periode']['id']);
        if (!$periode instanceof Periode || $periode->getId() === null) {
            throw new DonneesInvalidesException('Période introuvable.');
        }

        $user = $this->security->getUser();
        $par = $user instanceof Utilisateur
            ? ($user->getUserIdentifier() ?: 'chef')
            : 'chef';

        foreach ($this->rapprochementRepository->listerParPeriodeDomaine($periode->getId(), $domaine) as $row) {
            $row->valider($par);
        }
        $this->em->flush();

        return $this->lister($domaine, $periode->getId());
    }

    /**
     * @return array<string, string> cle => libelle
     */
    private function clesDomaine(DomaineRapprochement $domaine): array
    {
        if ($domaine === DomaineRapprochement::PETROLE) {
            return $this->typesPetrole();
        }

        $out = [];
        foreach ($this->groupesDouaneReferentiel() as $groupe) {
            foreach ($groupe['comptes'] as $cle => $libelle) {
                $out[$cle] = $libelle;
            }
        }

        return $out;
    }

    /**
     * Comptes douanes actifs du référentiel, groupés par type (ordre des types, puis des comptes).
     *
     * @return list<array{type: string, libelle: string, libelle_total: string, comptes: array<string, string>}>
     */
    private function groupesDouaneReferentiel(): array
    {
        $groupes = [];
        foreach ($this->referentielDouane->comptesActifs() as $c) {
            $groupes[$c['type']] ??= [
                'type' => $c['type'],
                'libelle' => $c['type_libelle'],
                'libelle_total' => $c['libelle_total'],
                'comptes' => [],
            ];
            $groupes[$c['type']]['comptes'][$c['compte']] = $c['libelle'];
        }

        return array_values($groupes);
    }

    /**
     * DOMF du mois de la période : retenu par le traitement du mois du domaine.
     *
     * @return array<string, string>
     */
    private function montantsDomf(DomaineRapprochement $domaine, int $periodeId): array
    {
        $periode = $this->periodeRepository->find($periodeId);
        if (!$periode instanceof Periode) {
            return [];
        }
        $annee = $periode->getExercice()->getAnnee();

        if ($domaine === DomaineRapprochement::DOUANE) {
            $debut = new \DateTimeImmutable(sprintf('%04d-%02d-01', $annee, $periode->getMois()));
            $retenues = $this->traitementDouaneRepository->retenuesParCompte($debut, $debut->modify('last day of this month'));
            $out = [];
            foreach (array_keys($this->clesDomaine($domaine)) as $compte) {
                $out[$compte] = bcadd($retenues[$compte]['montant'] ?? '0', '0', 2);
            }

            return $out;
        }

        $out = array_fill_keys(array_keys($this->typesPetrole()), '0.00');
        foreach ($this->traitementPetroleRepository->agregatsRetenus(null, $annee) as $a) {
            if ($a['mois'] === $periode->getMois() && isset($out[$a['type']])) {
                $out[$a['type']] = bcadd($out[$a['type']], $a['montant'], 2);
            }
        }

        return $out;
    }

    /**
     * Types de recettes pétrolières rapprochés : actifs et portés par une ligne SROT, dans
     * l'ordre du référentiel (les transferts à qualifier n'en font pas partie).
     *
     * @return array<string, string> code => libellé
     */
    private function typesPetrole(): array
    {
        $out = [];
        foreach ($this->traitementPetroleRepository->chargerReferentiel()['types'] as $code => $type) {
            if ($type['actif'] && $type['ligne_srot'] !== null) {
                $out[$code] = $type['libelle'];
            }
        }

        return $out;
    }

    private function resoudrePeriode(?int $periodeId): ?Periode
    {
        if ($periodeId !== null) {
            $p = $this->periodeRepository->find($periodeId);
            if ($p instanceof Periode) {
                return $p;
            }
        }

        /** @var list<Periode> $periodes */
        $periodes = $this->periodeRepository->createQueryBuilder('p')
            ->orderBy('p.exercice', 'DESC')
            ->addOrderBy('p.mois', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getResult();

        return ($periodes[0] ?? null) instanceof Periode ? $periodes[0] : null;
    }

    private function normaliserMontant(mixed $v): string
    {
        if (\is_int($v) || \is_float($v)) {
            return number_format((float) $v, 2, '.', '');
        }
        $s = preg_replace('/[\s\x{00A0}\x{202F}\']+/u', '', (string) $v) ?? '';
        $s = str_replace(',', '.', $s);
        if ($s === '' || !is_numeric($s)) {
            throw new DonneesInvalidesException('Montant saisi invalide.');
        }

        return number_format((float) $s, 2, '.', '');
    }

    /**
     * @return array<string, mixed>
     */
    private function serialiserLigne(Rapprochement $r, string $libelle): array
    {
        $ecart = $r->ecart();

        return [
            'id' => $r->getId(),
            'cle' => $r->getCle(),
            'libelle' => $libelle,
            'montant_domf' => $r->getMontantDomf(),
            'montant_externe' => $r->getMontantExterne(),
            'ecart' => $ecart,
            'commentaire' => $r->getCommentaire(),
            'valide' => $r->estValide(),
            'valide_par' => $r->getValidePar(),
            'valide_le' => $r->getValideLe()?->format(\DateTimeInterface::ATOM),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serialiserPeriode(Periode $p): array
    {
        $mois = $p->getMois();

        return [
            'id' => $p->getId(),
            'mois' => $mois,
            'exercice_annee' => $p->getExercice()->getAnnee(),
            'mois_libelle' => match ($mois) {
                1 => 'janvier', 2 => 'février', 3 => 'mars', 4 => 'avril',
                5 => 'mai', 6 => 'juin', 7 => 'juillet', 8 => 'août',
                9 => 'septembre', 10 => 'octobre', 11 => 'novembre', 12 => 'décembre',
                default => null,
            },
        ];
    }
}
