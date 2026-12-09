<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service;

use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\Referentiel;
use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\ReferentielLigne;
use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\ReferentielVersion;
use App\Module\ServiceOperationsFinancieres\Enum\NatureReferentiel;
use App\Module\ServiceOperationsFinancieres\Enum\StatutVersionReferentiel;
use App\Module\ServiceOperationsFinancieres\Enum\VarianteRegle;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository\ReferentielColonneRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository\ReferentielLigneRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository\ReferentielVersionRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Audit\JournalAuditService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Event\TableFlechagePubliee;
use App\Shared\Exception\DonneesInvalidesException;
use App\Shared\Entite\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

class ReferentielVersionService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ReferentielVersionRepository $versionRepository,
        private readonly ReferentielColonneRepository $colonneRepository,
        private readonly ReferentielLigneRepository $ligneRepository,
        private readonly ValidationLigneReferentiel $validation,
        private readonly NonRegressionService $nonRegressionService,
        private readonly ReferentielLecteur $lecteur,
        private readonly JournalAuditService $journalAuditService,
        private readonly EventDispatcherInterface $evenements,
    ) {
    }

    public function creerBrouillon(
        Referentiel $referentiel,
        \DateTimeImmutable $dateEffet,
        ?int $exerciceAnnee = null,
        ?ReferentielVersion $depuis = null,
        ?Utilisateur $auteur = null,
    ): ReferentielVersion {
        if ($this->versionRepository->findBrouillon($referentiel) !== null) {
            throw new DonneesInvalidesException('Un brouillon existe déjà pour ce référentiel.');
        }

        $depuis ??= $this->versionRepository->dernierePubliee($referentiel);
        $version = new ReferentielVersion(
            $referentiel,
            $this->versionRepository->prochainNumero($referentiel),
            $dateEffet,
            StatutVersionReferentiel::BROUILLON,
        );
        $version->setExerciceAnnee($exerciceAnnee);
        $version->setAuteur($auteur);

        $this->em->persist($version);

        if ($depuis !== null) {
            foreach ($this->ligneRepository->listerPourVersion($depuis, false) as $src) {
                $copie = new ReferentielLigne($version, $src->getCle(), $src->getValeurs());
                $copie->setLibelle($src->getLibelle());
                $copie->setPriorite($src->getPriorite());
                $copie->setVariante($src->getVariante());
                $copie->setOrdre($src->getOrdre());
                $copie->setActif($src->isActif());
                $copie->setMotif($src->getMotif());
                $version->addLigne($copie);
            }
        }

        $this->em->flush();

        return $version;
    }

    /**
     * @param array<string, mixed> $donnees
     */
    public function enregistrerLigne(ReferentielVersion $version, array $donnees): ReferentielLigne
    {
        $this->assertBrouillon($version);
        $ref = $version->getReferentiel();
        $colonnes = $this->colonneRepository->listerPourReferentiel($ref, $version->getDateEffet());

        $valeurs = (array) ($donnees['valeurs'] ?? $donnees);
        if ($ref->getNature() === NatureReferentiel::TABLE_DECISION) {
            $priorite = (int) ($donnees['priorite'] ?? $valeurs['priorite'] ?? 0);
            $valeurs['priorite'] = $priorite;
        }

        $cle = $this->validation->validerLigne($ref, $colonnes, $valeurs);

        $existant = $this->ligneRepository->findOneParCle($version, $cle);
        if ($existant !== null) {
            throw new DonneesInvalidesException(sprintf('La ligne « %s » existe déjà.', $cle));
        }

        $ligne = new ReferentielLigne($version, $cle, $this->extraireValeursListe($ref, $valeurs));
        $ligne->setLibelle(isset($donnees['libelle']) ? (string) $donnees['libelle'] : null);
        if ($ref->getNature() === NatureReferentiel::TABLE_DECISION) {
            $ligne->setPriorite((int) $valeurs['priorite']);
            $ligne->setVariante(VarianteRegle::from(strtoupper((string) ($donnees['variante'] ?? $valeurs['variante'] ?? 'TOUTES'))));
            $ligne->setValeurs($this->filtrerCellules($valeurs));
        }
        $ligne->setOrdre((int) ($donnees['ordre'] ?? 0));
        $ligne->setActif((bool) ($donnees['actif'] ?? true));
        $ligne->setMotif(isset($donnees['motif']) ? (string) $donnees['motif'] : null);

        $version->addLigne($ligne);
        $this->em->flush();

        return $ligne;
    }

    /**
     * @param array<string, mixed> $donnees
     */
    public function modifierLigne(ReferentielVersion $version, string $cle, array $donnees): ReferentielLigne
    {
        $this->assertBrouillon($version);
        $ligne = $this->ligneRepository->findOneParCle($version, $cle)
            ?? throw new DonneesInvalidesException(sprintf('Ligne « %s » introuvable.', $cle));

        $ref = $version->getReferentiel();
        $colonnes = $this->colonneRepository->listerPourReferentiel($ref, $version->getDateEffet());
        $valeurs = (array) ($donnees['valeurs'] ?? $donnees);
        if ($ref->getNature() === NatureReferentiel::TABLE_DECISION) {
            $valeurs['priorite'] = (int) ($donnees['priorite'] ?? $ligne->getPriorite() ?? $valeurs['priorite'] ?? 0);
        }

        $nouvelleCle = $this->validation->validerLigne($ref, $colonnes, $valeurs, $ligne);
        if ($nouvelleCle !== $cle && $this->ligneRepository->findOneParCle($version, $nouvelleCle) !== null) {
            throw new DonneesInvalidesException(sprintf('La clé « %s » est déjà utilisée.', $nouvelleCle));
        }

        $ligne->setCle($nouvelleCle);
        if ($ref->getNature() === NatureReferentiel::TABLE_DECISION) {
            $ligne->setPriorite((int) $valeurs['priorite']);
            $ligne->setValeurs($this->filtrerCellules($valeurs));
            if (isset($donnees['variante'])) {
                $ligne->setVariante(VarianteRegle::from(strtoupper((string) $donnees['variante'])));
            }
        } else {
            $ligne->setValeurs($this->extraireValeursListe($ref, $valeurs));
        }
        if (isset($donnees['libelle'])) {
            $ligne->setLibelle((string) $donnees['libelle']);
        }
        if (isset($donnees['actif'])) {
            $ligne->setActif((bool) $donnees['actif']);
        }
        if (\array_key_exists('motif', $donnees)) {
            $motif = \is_scalar($donnees['motif']) ? trim((string) $donnees['motif']) : '';
            $ligne->setMotif($motif !== '' ? $motif : null);
        }

        $this->em->flush();

        return $ligne;
    }

    public function retirerLigne(ReferentielVersion $version, string $cle): void
    {
        $this->assertBrouillon($version);
        $ligne = $this->ligneRepository->findOneParCle($version, $cle)
            ?? throw new DonneesInvalidesException(sprintf('Ligne « %s » introuvable.', $cle));
        $version->removeLigne($ligne);
        $this->em->remove($ligne);
        $this->em->flush();
    }

    /**
     * Abandonne un brouillon : la version et ses lignes sont supprimées.
     */
    public function supprimerBrouillon(ReferentielVersion $version, ?Utilisateur $auteur = null): void
    {
        $this->assertBrouillon($version);
        $code = $version->getReferentiel()->getCode();
        $numero = $version->getNumero();
        $this->em->remove($version);
        $this->em->flush();
        $this->lecteur->viderCache();

        $this->journalAuditService->enregistrer(
            'supprimer_brouillon',
            'sof_referentiel',
            $code,
            $auteur,
            null,
            ['numero' => $numero],
        );
    }

    /**
     * Publie plusieurs brouillons ensemble : même date d'effet, une seule transaction. Si l'un
     * échoue, aucun n'est publié.
     *
     * @param list<ReferentielVersion> $versions
     *
     * @return list<ReferentielVersion>
     */
    public function publierEnsemble(
        array $versions,
        \DateTimeImmutable $dateEffet,
        ?Utilisateur $auteur,
        string $motif,
        ?callable $avantPublication = null,
    ): array {
        $connexion = $this->em->getConnection();
        $connexion->beginTransaction();
        try {
            if ($avantPublication !== null) {
                $avantPublication();
            }
            $publiees = [];
            foreach ($versions as $version) {
                $this->assertBrouillon($version);
                $version->setDateEffet($dateEffet);
                $publiees[] = $this->publier($version, $auteur, $motif);
            }
            $this->em->flush();
            $connexion->commit();
        } catch (\Throwable $e) {
            $connexion->rollBack();
            $this->em->clear();
            $this->lecteur->viderCache();

            throw $e;
        }

        return $publiees;
    }

    public function publier(
        ReferentielVersion $version,
        ?Utilisateur $auteur = null,
        ?string $motifAcceptation = null,
    ): ReferentielVersion {
        $this->assertBrouillon($version);

        $ecarts = 0;
        if ($version->getReferentiel()->getNature() === NatureReferentiel::TABLE_DECISION) {
            $table = $this->lecteur->compiler($version);
            $rapport = $this->nonRegressionService->executer($version, $table);
            $version->setRapportNonRegression($rapport);

            $ecarts = (int) $rapport['ecarts'];
            if ($ecarts >= 1 && ($motifAcceptation === null || trim($motifAcceptation) === '')) {
                $this->em->flush();
                throw new DonneesInvalidesException(sprintf(
                    'Publication refusée : %d écart(s) de non-régression. Fournissez un motif d\'acceptation.',
                    $ecarts,
                ));
            }

            if ($ecarts >= 1) {
                /** @var list<int> $ids */
                $ids = array_values(array_map('intval', $rapport['ecarts_ids'] ?? []));
                if ($ids === []) {
                    $ids = array_map(static fn (array $e): int => (int) $e['id'], $rapport['ecarts_detail'] ?? []);
                }
                $misAJour = $this->nonRegressionService->accepterEcarts(
                    $version->getReferentiel(),
                    $ids,
                    $motifAcceptation ?? '',
                    $table,
                );
                $rapport['cas_mis_a_jour'] = $misAJour;
                $version->setRapportNonRegression($rapport);
            }
        } else {
            $version->setRapportNonRegression(['total' => 0, 'identiques' => 0, 'ecarts' => 0]);
            if ($version->getReferentiel()->getCode() === 'TAUX_AFFECTATION') {
                $this->assertTauxAffectationSommeUn($version);
            }
        }

        $lignes = $this->ligneRepository->listerPourVersion($version, false);
        $version->setEmpreinte(ReferentielLecteur::calculerEmpreinte($version, $lignes));
        $version->setStatut(StatutVersionReferentiel::PUBLIEE);
        $version->setPublieLe(new \DateTimeImmutable());
        $version->setAuteur($auteur ?? $version->getAuteur());
        if ($motifAcceptation !== null && $motifAcceptation !== '') {
            $version->setMotif($motifAcceptation);
        }

        $this->lecteur->viderCache();
        $this->em->flush();

        $this->journalAuditService->enregistrer(
            'publier_version',
            'sof_referentiel',
            $version->getReferentiel()->getCode(),
            $auteur,
            null,
            [
                'numero' => $version->getNumero(),
                'ecarts' => $ecarts,
                'empreinte' => $version->getEmpreinte(),
            ],
        );

        if ($version->getReferentiel()->getNature() === NatureReferentiel::TABLE_DECISION) {
            // Résultats calculés avec l'ancienne version : à invalider (InvalidationFlechageListener).
            $this->evenements->dispatch(new TableFlechagePubliee(
                $version->getReferentiel()->getCode(),
                $version->getNumero(),
                $version->getDateEffet(),
            ));
        }

        return $version;
    }

    /**
     * @return array<string, mixed>
     */
    public function nonRegression(ReferentielVersion $version): array
    {
        if ($version->getReferentiel()->getNature() !== NatureReferentiel::TABLE_DECISION) {
            $rapport = ['total' => 0, 'identiques' => 0, 'ecarts' => 0, 'message' => 'Non applicable aux listes.'];
        } else {
            $rapport = $this->nonRegressionService->executer($version);
        }
        $version->setRapportNonRegression($rapport);
        $this->em->flush();

        return $rapport;
    }

    private function assertBrouillon(ReferentielVersion $version): void
    {
        if ($version->getStatut() !== StatutVersionReferentiel::BROUILLON) {
            throw new DonneesInvalidesException('Seules les versions brouillon peuvent être modifiées.');
        }
    }

    /**
     * Gate métier : pour chaque CODE_RECETTE (hors sous-totaux, hors 313/314),
     * la somme des TAUX doit être exactement 1.
     */
    private function assertTauxAffectationSommeUn(ReferentielVersion $version): void
    {
        $parCode = [];
        foreach ($this->ligneRepository->listerPourVersion($version, false) as $ligne) {
            $v = $ligne->getValeurs();
            $role = mb_strtoupper(trim((string) ($v['ROLE'] ?? '')));
            if ($role !== '' && str_contains($role, 'SOUS')) {
                continue;
            }
            $code = trim((string) ($v['CODE_RECETTE'] ?? ''));
            if ($code === '' || \in_array($code, ['313', '314'], true)) {
                continue;
            }
            // Taux en fraction (ex. 0.074) — scale 6
            $brut = str_replace([' ', ','], ['', '.'], trim((string) ($v['TAUX'] ?? '0')));
            if ($brut === '' || !is_numeric($brut)) {
                $brut = '0';
            }
            $parCode[$code] = bcadd($parCode[$code] ?? '0', number_format((float) $brut, 6, '.', ''), 6);
        }
        $ecarts = [];
        foreach ($parCode as $code => $somme) {
            if (bccomp($somme, '1.000000', 6) !== 0) {
                $ecarts[] = sprintf('%s=%s', $code, $somme);
            }
        }
        if ($ecarts !== []) {
            throw new DonneesInvalidesException(sprintf(
                'Publication refusée : somme des taux ≠ 1 pour %s.',
                implode(', ', $ecarts),
            ));
        }
    }

    /**
     * @param array<string, mixed> $valeurs
     *
     * @return array<string, mixed>
     */
    private function filtrerCellules(array $valeurs): array
    {
        unset($valeurs['priorite'], $valeurs['variante']);

        return array_map(static fn ($v) => is_scalar($v) ? (string) $v : $v, $valeurs);
    }

    /**
     * @param array<string, mixed> $valeurs
     *
     * @return array<string, mixed>
     */
    private function extraireValeursListe(Referentiel $ref, array $valeurs): array
    {
        unset($valeurs['priorite'], $valeurs['variante']);
        if ($ref->getNature() === NatureReferentiel::LISTE) {
            return $valeurs;
        }

        return $this->filtrerCellules($valeurs);
    }
}