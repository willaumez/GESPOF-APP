<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Periode\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Periode\Exception\ExerciceIntrouvableException;
use App\Module\ServiceOperationsFinancieres\Commun\Periode\Exception\PeriodeIntrouvableException;
use App\Module\ServiceOperationsFinancieres\Commun\Periode\Repository\ExerciceRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Periode\Repository\PeriodeRepository;
use App\Module\ServiceOperationsFinancieres\Entite\Exercice;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Enum\Mois;
use App\Module\ServiceOperationsFinancieres\Enum\StatutPeriode;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Mois de production SROT (table periode — plan phase 0).
 */
class PeriodeService
{
    public function __construct(
        private readonly PeriodeRepository $periodeRepository,
        private readonly ExerciceRepository $exerciceRepository,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function lister(?int $exerciceAnnee = null): array
    {
        $annee = $exerciceAnnee;
        if ($annee === null) {
            $courant = $this->exerciceRepository->trouverCourant();
            if (!$courant instanceof Exercice) {
                return [];
            }
            $annee = $courant->getAnnee();
        }

        return array_map(
            fn (Periode $p): array => $this->serialiser($p),
            $this->periodeRepository->listerParExercice($annee),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function obtenir(int $id): array
    {
        return $this->serialiser($this->exiger($id));
    }

    /**
     * Crée (ou renvoie) la période pour un couple exercice / mois.
     *
     * @return array<string, mixed>
     */
    public function ouvrir(int $exerciceAnnee, int $mois): array
    {
        $exercice = $this->exerciceRepository->findByAnnee($exerciceAnnee);
        if (!$exercice instanceof Exercice) {
            throw new ExerciceIntrouvableException(sprintf('Exercice %d introuvable.', $exerciceAnnee));
        }

        if ($mois < 1 || $mois > 12) {
            throw new DonneesInvalidesException(sprintf('Mois invalide : %d.', $mois));
        }

        $existante = $this->periodeRepository->trouver($exerciceAnnee, $mois);
        if ($existante instanceof Periode) {
            return $this->serialiser($existante);
        }

        // Le mois m ne s'ouvre que si m − 1 existe (sauf janvier).
        if ($mois > 1) {
            $precedente = $this->periodeRepository->trouver($exerciceAnnee, $mois - 1);
            if (!$precedente instanceof Periode) {
                throw new DonneesInvalidesException(sprintf(
                    'Impossible d\'ouvrir le mois %d : le mois %d doit exister auparavant.',
                    $mois,
                    $mois - 1,
                ));
            }
        }

        $periode = new Periode($exercice, $mois, StatutPeriode::OUVERTE);
        $this->em->persist($periode);
        $this->em->flush();

        return $this->serialiser($periode);
    }

    /**
     * @param array<string, mixed> $donnees
     *
     * @return array<string, mixed>
     */
    public function enregistrer(int $id, array $donnees): array
    {
        $periode = $this->exiger($id);

        if (array_key_exists('statut', $donnees)) {
            $periode->setStatut($this->parserStatut((string) $donnees['statut']));
        }

        if (array_key_exists('date_situation', $donnees)) {
            if ($periode->getStatut() !== StatutPeriode::OUVERTE) {
                throw new DonneesInvalidesException(
                    'La date de situation n\'est modifiable que tant que la période est ouverte.',
                );
            }
            $brut = $donnees['date_situation'];
            if ($brut === null || $brut === '') {
                $periode->setDateSituation(null);
            } else {
                try {
                    $date = new \DateTimeImmutable((string) $brut);
                } catch (\Exception $e) {
                    throw new DonneesInvalidesException('Date de situation invalide (AAAA-MM-JJ).', 0, $e);
                }
                $this->assertDateDansMois($date, $periode);
                $periode->setDateSituation($date);
            }
        }

        $this->em->flush();

        return $this->serialiser($periode);
    }

    /**
     * Synthèse pour la topbar : exercice, mois, date de situation, statut, dernier mois validé.
     *
     * @return array<string, mixed>
     */
    public function periodeCourante(?int $periodeId = null): array
    {
        $periode = null;
        if ($periodeId !== null && $periodeId > 0) {
            $periode = $this->periodeRepository->find($periodeId);
        }
        if (!$periode instanceof Periode) {
            $exercice = $this->exerciceRepository->trouverCourant();
            if ($exercice instanceof Exercice) {
                $periodes = $this->periodeRepository->listerParExercice($exercice->getAnnee());
                foreach (array_reverse($periodes) as $p) {
                    if (\in_array($p->getStatut(), [StatutPeriode::OUVERTE, StatutPeriode::EN_CONTROLE], true)) {
                        $periode = $p;
                        break;
                    }
                }
                $periode ??= $periodes[array_key_last($periodes)] ?? null;
            }
        }

        $exercice = $periode?->getExercice() ?? $this->exerciceRepository->trouverCourant();
        $dernierValide = null;
        if ($exercice instanceof Exercice) {
            foreach ($this->periodeRepository->listerParExercice($exercice->getAnnee()) as $p) {
                if (\in_array($p->getStatut(), [StatutPeriode::VALIDEE, StatutPeriode::PUBLIEE], true)) {
                    $dernierValide = max($dernierValide ?? 0, $p->getMois());
                }
            }
        }

        return [
            'exercice_annee' => $exercice?->getAnnee(),
            'mois' => $periode?->getMois(),
            'mois_libelle' => $periode !== null ? Mois::tryFrom($periode->getMois())?->libelle() : null,
            'date_situation' => $periode?->getDateSituation()?->format('Y-m-d'),
            'statut' => $periode?->getStatut()->value,
            'statut_libelle' => $periode?->getStatut()->libelle(),
            'periode_id' => $periode?->getId(),
            'dernier_mois_valide' => $dernierValide,
        ];
    }

    private function assertDateDansMois(\DateTimeImmutable $date, Periode $periode): void
    {
        $annee = $periode->getExercice()->getAnnee();
        $mois = $periode->getMois();
        if ((int) $date->format('Y') !== $annee || (int) $date->format('n') !== $mois) {
            throw new DonneesInvalidesException(sprintf(
                'La date de situation (%s) doit tomber dans le mois %02d/%d de la période.',
                $date->format('Y-m-d'),
                $mois,
                $annee,
            ));
        }
    }

    private function exiger(int $id): Periode
    {
        $periode = $this->periodeRepository->find($id);
        if (!$periode instanceof Periode) {
            throw new PeriodeIntrouvableException(sprintf('Période #%d introuvable.', $id));
        }

        return $periode;
    }

    private function parserStatut(string $valeur): StatutPeriode
    {
        $normalise = strtolower(str_replace([' ', '-'], '_', trim($valeur)));
        $statut = StatutPeriode::tryFrom($normalise);
        if ($statut instanceof StatutPeriode) {
            return $statut;
        }

        throw new DonneesInvalidesException(
            'Statut de période invalide (ouverte, en_controle, validee, publiee).',
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function serialiser(Periode $p): array
    {
        $mois = Mois::tryFrom($p->getMois());

        return [
            'id' => $p->getId(),
            'exercice_annee' => $p->getExercice()->getAnnee(),
            'mois' => $p->getMois(),
            'mois_libelle' => $mois?->libelle(),
            'date_situation' => $p->getDateSituation()?->format('Y-m-d'),
            'statut' => $p->getStatut()->value,
            'statut_libelle' => $p->getStatut()->libelle(),
        ];
    }
}
