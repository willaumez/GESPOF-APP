<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Parametrage\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Audit\JournalAuditService;
use App\Module\ServiceOperationsFinancieres\Entite\Rap\RapParametre;
use App\Module\ServiceOperationsFinancieres\Execution\Support\CalculRapFiltres;
use App\Module\ServiceOperationsFinancieres\Parametrage\Repository\RapParametreRepository;
use App\Module\ServiceOperationsFinancieres\Parametrage\Support\RapParametresDefaut;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ExclusionRapRepository;
use App\Shared\Entite\Utilisateur;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Paramètres RAP par exercice (SPEC-RAP-production §3).
 */
final class RapParametreService
{
    public function __construct(
        private readonly RapParametreRepository $repository,
        private readonly ExclusionRapRepository $exclusionRapRepository,
        private readonly JournalAuditService $journalAuditService,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /**
     * Assure le jeu de paramètres pour l'exercice (copie N-1 ou défauts script).
     *
     * @return array{parametres: list<array<string, mixed>>, exclusions: array<string, mixed>}
     */
    public function lister(int $exercice): array
    {
        $this->assurerJeu($exercice);
        $script = RapParametresDefaut::script();
        // Une requête pour tout le jeu (unicité exercice + clé) au lieu d'une par clé.
        $stockes = [];
        foreach ($this->repository->listerParExercice($exercice) as $p) {
            $stockes[$p->getCle()] = $p;
        }
        $parametres = [];
        foreach (RapParametresDefaut::CLES_STOCKEES as $cle) {
            $ent = $stockes[$cle] ?? null;
            $valeur = $ent?->getValeur() ?? $script[$cle];
            $valeurScript = $ent?->getValeurScript() ?? $script[$cle];
            $meta = RapParametresDefaut::meta($cle);
            $parametres[] = [
                'cle' => $cle,
                'libelle' => $meta['libelle'],
                'source' => $meta['source'],
                'valeur' => $valeur,
                'valeur_script' => $valeurScript,
                'modifie' => !$this->valeursEgales($valeur, $valeurScript),
                'modifie_par' => $ent?->getModifiePar(),
                'modifie_le' => $ent?->getModifieLe()?->format('c'),
            ];
        }

        $exclusions = $this->snapshotExclusions();
        foreach (RapParametresDefaut::CLES_REFERENTIEL as $cle) {
            $meta = RapParametresDefaut::meta($cle);
            $valeur = match ($cle) {
                'P3' => $exclusions['mdr'],
                'P6' => $exclusions['natures'],
                'P8' => $exclusions['ordonnances'],
                default => [],
            };
            $valeurScript = $script[$cle];
            $parametres[] = [
                'cle' => $cle,
                'libelle' => $meta['libelle'],
                'source' => $meta['source'],
                'valeur' => $valeur,
                'valeur_script' => $valeurScript,
                'modifie' => !$this->valeursEgales($valeur, $valeurScript),
                'lien' => '/sof/referentiels/exclusions-rap',
                'modifie_par' => null,
                'modifie_le' => null,
            ];
        }

        usort($parametres, static fn (array $a, array $b): int => strcmp($a['cle'], $b['cle']));

        return [
            'exercice' => $exercice,
            'parametres' => $parametres,
            'exclusions' => $exclusions,
            'bandeau' => 'Début d\'émission = début de la plage de la topbar (P1 = plage_topbar).',
        ];
    }

    /**
     * Snapshot résolution complète P1–P17 pour une production.
     *
     * @return array<string, mixed>
     */
    public function resoudre(int $exercice): array
    {
        $liste = $this->lister($exercice);
        $out = [];
        foreach ($liste['parametres'] as $p) {
            $out[$p['cle']] = $p['valeur'];
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $valeurs clé => valeur
     *
     * @return array{parametres: list<array<string, mixed>>, exclusions: array<string, mixed>}
     */
    public function enregistrer(int $exercice, array $valeurs, ?Utilisateur $user = null): array
    {
        $this->assurerJeu($exercice);
        $auteur = $user?->getUserIdentifier();
        foreach ($valeurs as $cle => $valeur) {
            $cle = strtoupper((string) $cle);
            if (in_array($cle, RapParametresDefaut::CLES_REFERENTIEL, true)) {
                throw new DonneesInvalidesException(
                    sprintf('%s se gère dans le référentiel Exclusions RAP.', $cle),
                );
            }
            if (!in_array($cle, RapParametresDefaut::CLES_STOCKEES, true)) {
                throw new DonneesInvalidesException(sprintf('Paramètre RAP inconnu : %s', $cle));
            }
            $ent = $this->repository->trouver($exercice, $cle);
            if ($ent === null) {
                continue;
            }
            $avant = $ent->getValeur();
            if ($this->valeursEgales($avant, $valeur)) {
                continue;
            }
            $ent->setValeur($valeur);
            $ent->marquerModification($auteur);
            $this->journalAuditService->enregistrer(
                'rap_parametre.modifier',
                'sof_rap_parametre',
                sprintf('%d:%s', $exercice, $cle),
                $user,
                ['valeur' => $avant],
                ['valeur' => $valeur],
            );
        }
        $this->em->flush();

        return $this->lister($exercice);
    }

    /**
     * @return array{parametres: list<array<string, mixed>>, exclusions: array<string, mixed>}
     */
    public function retablir(int $exercice, string $cle, ?Utilisateur $user = null): array
    {
        $cle = strtoupper($cle);
        if (in_array($cle, RapParametresDefaut::CLES_REFERENTIEL, true)) {
            throw new DonneesInvalidesException(
                sprintf('%s se rétablit via le référentiel Exclusions RAP.', $cle),
            );
        }
        $this->assurerJeu($exercice);
        $ent = $this->repository->trouver($exercice, $cle);
        if ($ent === null) {
            throw new DonneesInvalidesException(sprintf('Paramètre %s introuvable.', $cle));
        }
        $avant = $ent->getValeur();
        $ent->setValeur($ent->getValeurScript());
        $ent->marquerModification($user?->getUserIdentifier());
        $this->journalAuditService->enregistrer(
            'rap_parametre.retablir',
            'sof_rap_parametre',
            sprintf('%d:%s', $exercice, $cle),
            $user,
            ['valeur' => $avant],
            ['valeur' => $ent->getValeur()],
        );
        $this->em->flush();

        return $this->lister($exercice);
    }

    public function copierExercice(int $exerciceSource, int $exerciceCible): int
    {
        $this->assurerJeu($exerciceSource);
        $nb = 0;
        foreach (RapParametresDefaut::CLES_STOCKEES as $cle) {
            $src = $this->repository->trouver($exerciceSource, $cle);
            $script = RapParametresDefaut::script()[$cle];
            $valeur = $src?->getValeur() ?? $script;
            $existant = $this->repository->trouver($exerciceCible, $cle);
            if ($existant instanceof RapParametre) {
                $existant->setValeur($valeur);
            } else {
                $this->em->persist(new RapParametre($exerciceCible, $cle, $valeur, $script));
            }
            ++$nb;
        }
        $this->em->flush();

        return $nb;
    }

    public function assurerJeu(int $exercice): void
    {
        $script = RapParametresDefaut::script();
        $existants = $this->repository->listerParExercice($exercice);
        if ($existants !== []) {
            $cles = array_map(static fn (RapParametre $p): string => $p->getCle(), $existants);
            foreach (RapParametresDefaut::CLES_STOCKEES as $cle) {
                if (!in_array($cle, $cles, true)) {
                    $this->em->persist(new RapParametre($exercice, $cle, $script[$cle], $script[$cle]));
                }
            }
            $this->em->flush();

            return;
        }

        $source = $exercice - 1;
        $prev = $this->repository->listerParExercice($source);
        if ($prev !== []) {
            $this->copierExercice($source, $exercice);

            return;
        }

        foreach (RapParametresDefaut::CLES_STOCKEES as $cle) {
            $this->em->persist(new RapParametre($exercice, $cle, $script[$cle], $script[$cle]));
        }
        $this->em->flush();
    }

    /**
     * @return array{mdr: list<string>, ordonnances: list<string>, natures: list<string>, nb_ordonnances: int}
     */
    public function snapshotExclusions(): array
    {
        $mdr = [];
        foreach ($this->exclusionRapRepository->lister('MDR') as $e) {
            $mdr[] = $e->getCode();
        }
        if ($mdr === []) {
            $mdr = CalculRapFiltres::MDR_EXCLUS_DEFAUT;
        }
        $ordonnances = [];
        foreach ($this->exclusionRapRepository->lister('ORDONNANCE') as $e) {
            $ordonnances[] = $e->getCode();
        }

        return [
            'mdr' => $mdr,
            'ordonnances' => $ordonnances,
            'natures' => [CalculRapFiltres::NATURE_EXCLUE_AVANT_BOP],
            'nb_ordonnances' => \count($ordonnances),
        ];
    }

    private function valeursEgales(mixed $a, mixed $b): bool
    {
        return json_encode($a, \JSON_THROW_ON_ERROR) === json_encode($b, \JSON_THROW_ON_ERROR);
    }
}
