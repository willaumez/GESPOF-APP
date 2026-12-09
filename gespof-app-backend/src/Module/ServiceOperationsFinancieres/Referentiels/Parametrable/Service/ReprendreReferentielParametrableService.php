<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service;

use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\RecalageDateEffetFlechage;
use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\ChaineFlechage;
use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\Referentiel;
use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\ReferentielColonne;
use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\ReferentielLigne;
use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\ReferentielVersion;
use App\Module\ServiceOperationsFinancieres\Enum\NatureReferentiel;
use App\Module\ServiceOperationsFinancieres\Enum\OrigineCasTest;
use App\Module\ServiceOperationsFinancieres\Enum\RoleColonneReferentiel;
use App\Module\ServiceOperationsFinancieres\Enum\StatutVersionReferentiel;
use App\Module\ServiceOperationsFinancieres\Enum\TypeColonneReferentiel;
use App\Module\ServiceOperationsFinancieres\Enum\VarianteRegle;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository\ChaineFlechageRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository\ReferentielColonneRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository\ReferentielRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository\ReferentielVersionRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\LecteurCsvParametrable;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Reprise idempotente du paquet resources/sof/parametrable/.
 */
class ReprendreReferentielParametrableService
{
    private const PARAMETRES_REF = ['annee' => 2025, 'annee2' => '25', 'prefixe_ad' => 25];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Connection $connection,
        private readonly ReferentielRepository $referentielRepository,
        private readonly ReferentielColonneRepository $colonneRepository,
        private readonly ReferentielVersionRepository $versionRepository,
        private readonly ChaineFlechageRepository $chaineRepository,
        private readonly ReferentielVersionService $versionService,
        private readonly LecteurCsvParametrable $lecteur,
    ) {
    }

    /**
     * @return array{
     *     crees: int,
     *     modifies: int,
     *     ignores: int,
     *     details: list<string>,
     *     tables: array<string, array<string, int|list<int>>>
     * }
     */
    public function reprendre(bool $sansPublication = false, ?string $dossier = null): array
    {
        $lecteur = $dossier !== null
            ? LecteurCsvParametrable::depuisRacineProjet($dossier)
            : $this->lecteur;

        $rapport = [
            'crees' => 0,
            'modifies' => 0,
            'ignores' => 0,
            'details' => [],
            'tables' => [],
        ];

        $definitions = $lecteur->definitions();
        foreach ($definitions as $codeTable => $defs) {
            $meta = $lecteur->metaTable($codeTable);
            $ref = $this->assurerReferentiel($codeTable, $meta, $rapport);
            $this->assurerColonnes($ref, $defs, $meta, $rapport);
            $this->reprendreCasTests($ref, $codeTable, $lecteur, $rapport);
            $this->reprendreVersionTable($ref, $codeTable, $lecteur, $sansPublication, $rapport);
        }

        $this->reprendreChaines($lecteur, $rapport);
        $this->em->flush();

        return $rapport;
    }

    /**
     * @param array{libelle: string, source_macro: string} $meta
     * @param array{crees: int, modifies: int, ignores: int, details: list<string>} $rapport
     */
    private function assurerReferentiel(string $code, array $meta, array &$rapport): Referentiel
    {
        $existant = $this->referentielRepository->findOneByCode($code);
        if ($existant instanceof Referentiel) {
            $mod = false;
            if ($existant->getLibelle() !== $meta['libelle']) {
                $existant->setLibelle($meta['libelle']);
                $mod = true;
            }
            if ($existant->getSourceOrigine() !== $meta['source_macro']) {
                $existant->setSourceOrigine($meta['source_macro'] !== '' ? $meta['source_macro'] : null);
                $mod = true;
            }
            if ($mod) {
                ++$rapport['modifies'];
                $rapport['details'][] = "referentiel modifie $code";
            } else {
                ++$rapport['ignores'];
            }

            return $existant;
        }

        $ref = new Referentiel($code, $meta['libelle'], NatureReferentiel::TABLE_DECISION);
        $ref->setSourceOrigine($meta['source_macro'] !== '' ? $meta['source_macro'] : null);
        $this->em->persist($ref);
        ++$rapport['crees'];
        $rapport['details'][] = "referentiel cree $code";

        return $ref;
    }

    /**
     * @param list<\App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\DefinitionColonne> $defs
     * @param array{libelle: string, source_macro: string}                                         $meta
     * @param array{crees: int, modifies: int, ignores: int, details: list<string>}                  $rapport
     */
    private function assurerColonnes(Referentiel $ref, array $defs, array $meta, array &$rapport): void
    {
        foreach ($defs as $d) {
            $col = $this->colonneRepository->findOneParCode($ref, $d->code);
            $libelle = $d->code;
            if ($col === null) {
                $col = new ReferentielColonne($ref, $d->code, $libelle, $d->type, $d->role);
                $col->setExpression($d->expression);
                $col->setOrdre($d->ordre);
                $col->setSysteme(true);
                $this->em->persist($col);
                ++$rapport['crees'];
                $rapport['details'][] = sprintf('colonne cree %s.%s', $ref->getCode(), $d->code);
                continue;
            }

            $mod = false;
            if ($col->getRole() !== $d->role) {
                $col->setRole($d->role);
                $mod = true;
            }
            if ($col->getType() !== $d->type) {
                $col->setType($d->type);
                $mod = true;
            }
            if ($col->getExpression() !== $d->expression) {
                $col->setExpression($d->expression);
                $mod = true;
            }
            if ($col->getOrdre() !== $d->ordre) {
                $col->setOrdre($d->ordre);
                $mod = true;
            }
            if (!$col->isSysteme()) {
                $col->setSysteme(true);
                $mod = true;
            }

            if ($mod) {
                ++$rapport['modifies'];
                $rapport['details'][] = sprintf('colonne modifie %s.%s', $ref->getCode(), $d->code);
            } else {
                ++$rapport['ignores'];
            }
        }
    }

    /**
     * @param array{crees: int, modifies: int, ignores: int, details: list<string>, tables: array<string, mixed>} $rapport
     */
    private function reprendreCasTests(Referentiel $ref, string $codeTable, LecteurCsvParametrable $lecteur, array &$rapport): void
    {
        if ($ref->getId() === null) {
            $this->em->flush();
        }

        $cas = $lecteur->casTest($codeTable);
        $fichierParCle = [];
        foreach ($cas as $c) {
            if ($c['origine'] === OrigineCasTest::SAISI) {
                continue;
            }
            $cle = $this->empreinteCas($c['origine'], $c['variante'], $c['entrees']);
            $fichierParCle[$cle] = $c;
        }

        $hashFichier = $this->hashCasFichier($fichierParCle);
        $desc = (string) ($ref->getDescription() ?? '');
        if (str_contains($desc, '#cas:'.$hashFichier)) {
            $rapport['ignores'] += \count($fichierParCle);
            $rapport['tables'][$codeTable]['cas'] = \count($fichierParCle);
            unset($fichierParCle, $cas);

            return;
        }

        // Remplacement des cas CLASSEUR/GENERE (jamais SAISI).
        $this->connection->executeStatement(
            "DELETE FROM sof_referentiel_cas_test WHERE referentiel_id = :ref AND origine <> 'SAISI'",
            ['ref' => $ref->getId()],
        );

        $paramsJson = json_encode(self::PARAMETRES_REF, JSON_THROW_ON_ERROR);
        $batch = [];
        $inseres = 0;
        foreach ($fichierParCle as $c) {
            $batch[] = sprintf(
                '(%d, %s::jsonb, %s::jsonb, %s::jsonb, %s, %s)',
                (int) $ref->getId(),
                $this->connection->quote(json_encode($c['entrees'], JSON_THROW_ON_ERROR)),
                $this->connection->quote(json_encode($c['attendu'], JSON_THROW_ON_ERROR)),
                $this->connection->quote($paramsJson),
                $this->connection->quote($c['variante']->value),
                $this->connection->quote($c['origine']->value),
            );
            if (\count($batch) >= 400) {
                $this->insererCasBatch($batch);
                $inseres += \count($batch);
                $batch = [];
            }
        }
        if ($batch !== []) {
            $this->insererCasBatch($batch);
            $inseres += \count($batch);
        }

        $rapport['crees'] += $inseres;
        $rapport['tables'][$codeTable]['cas'] = \count($fichierParCle);
        $this->marquerHashCas($ref, $hashFichier);
        unset($fichierParCle, $cas, $batch);
    }

    /** @param list<string> $valeursSql */
    private function insererCasBatch(array $valeursSql): void
    {
        $this->connection->executeStatement(
            'INSERT INTO sof_referentiel_cas_test (referentiel_id, entrees, sortie_attendue, parametres, variante, origine) VALUES '
            .implode(',', $valeursSql),
        );
    }

    /** @param array<string, array{origine: OrigineCasTest, variante: VarianteRegle, entrees: array<string, mixed>, attendu: array<string, string>}> $fichierParCle */
    private function hashCasFichier(array $fichierParCle): string
    {
        ksort($fichierParCle);

        return hash('sha256', json_encode(array_map(
            static fn (array $c): array => [
                'o' => $c['origine']->value,
                'v' => $c['variante']->value,
                'e' => $c['entrees'],
                'a' => $c['attendu'],
            ],
            $fichierParCle,
        ), JSON_THROW_ON_ERROR));
    }

    private function marquerHashCas(Referentiel $ref, string $hash): void
    {
        $desc = (string) ($ref->getDescription() ?? '');
        $desc = preg_replace('/#cas:[a-f0-9]+/', '', $desc) ?? $desc;
        $desc = trim($desc)."\n#cas:".$hash;
        $ref->setDescription(trim($desc));
        $this->em->persist($ref);
        $this->em->flush();
    }

    /**
     * @param array<string, mixed> $entrees
     */
    private function empreinteCas(OrigineCasTest $origine, VarianteRegle $variante, array $entrees): string
    {
        return hash('sha256', json_encode([
            'origine' => $origine->value,
            'variante' => $variante->value,
            'entrees' => $entrees,
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * @param array{crees: int, modifies: int, ignores: int, details: list<string>, tables: array<string, mixed>} $rapport
     */
    private function reprendreVersionTable(Referentiel $ref, string $codeTable, LecteurCsvParametrable $lecteur, bool $sansPublication, array &$rapport): void
    {
        $regles = $lecteur->regles($codeTable);
        $lignesTmp = [];
        foreach ($regles as $r) {
            $ligne = new ReferentielLigne(
                new ReferentielVersion($ref, 0, new \DateTimeImmutable('2025-01-01')),
                $r->cle ?? sprintf('%05d', $r->priorite),
                $r->cellules,
            );
            $ligne->setPriorite($r->priorite);
            $ligne->setVariante($r->variante);
            $ligne->setMotif($r->motif);
            $lignesTmp[] = $ligne;
        }

        $empreinteCandidate = ReferentielLecteur::calculerEmpreinte(
            new ReferentielVersion($ref, 0, new \DateTimeImmutable('2025-01-01')),
            $lignesTmp,
        );

        $derniere = $this->versionRepository->dernierePubliee($ref);
        if ($derniere !== null && $derniere->getEmpreinte() === $empreinteCandidate) {
            ++$rapport['ignores'];
            $rapport['tables'][$codeTable]['version'] = 'identique';
            return;
        }

        // Première version : 1er janvier du plus ancien exercice, pour couvrir tous les exercices
        // en base (et non 2025-01-01 seulement).
        $dateEffet = $derniere === null
            ? RecalageDateEffetFlechage::dateEffetInitiale($this->plusAncienExercice())
            : new \DateTimeImmutable('today');

        $brouillon = $this->versionRepository->findBrouillon($ref);
        if ($brouillon !== null) {
            $this->em->remove($brouillon);
            $this->em->flush();
        }

        $version = new ReferentielVersion(
            $ref,
            $this->versionRepository->prochainNumero($ref),
            $dateEffet,
            $sansPublication ? StatutVersionReferentiel::BROUILLON : StatutVersionReferentiel::BROUILLON,
        );
        $this->em->persist($version);

        foreach ($regles as $r) {
            $cle = $r->cle ?? sprintf('%05d', $r->priorite);
            $ligne = new ReferentielLigne($version, $cle, $r->cellules);
            $ligne->setPriorite($r->priorite);
            $ligne->setVariante($r->variante);
            $ligne->setMotif($r->motif);
            $ligne->setOrdre($r->priorite);
            $version->addLigne($ligne);
        }

        $this->em->flush();

        if ($sansPublication) {
            ++$rapport['crees'];
            $rapport['details'][] = "version brouillon $codeTable #{$version->getNumero()}";
            $rapport['tables'][$codeTable]['version'] = 'brouillon';
            return;
        }

        $publiee = $this->versionService->publier($version);
        ++$rapport['crees'];
        $rapport['details'][] = sprintf(
            'version publiee %s #%d empreinte %s',
            $codeTable,
            $publiee->getNumero(),
            $publiee->getEmpreinte(),
        );
        $nr = $publiee->getRapportNonRegression() ?? [];
        $rapport['tables'][$codeTable]['non_regression'] = [
            'total' => $nr['total'] ?? 0,
            'identiques' => $nr['identiques'] ?? 0,
            'ecarts' => $nr['ecarts'] ?? 0,
            'regles_non_couvertes' => $nr['regles_non_couvertes'] ?? [],
        ];
    }

    /**
     * @param array{crees: int, modifies: int, ignores: int, details: list<string>} $rapport
     */
    private function reprendreChaines(LecteurCsvParametrable $lecteur, array &$rapport): void
    {
        foreach ($lecteur->nomsChaines() as $nom) {
            foreach ($lecteur->chaines($nom) as $etape) {
                $ref = $this->referentielRepository->findOneByCode($etape->table);
                if ($ref === null) {
                    continue;
                }

                $existant = $this->chaineRepository->findOneBy(['chaine' => $nom, 'etape' => $etape->etape]);
                $mapping = $etape->mappingEntrees;
                if ($existant instanceof ChaineFlechage) {
                    $mod = $existant->getReferentiel()->getId() !== $ref->getId()
                        || $existant->getMappingEntrees() != $mapping
                        || $existant->getConditionEtape() !== $etape->condition
                        || $existant->getSortie() !== $etape->sortie;
                    if (!$mod) {
                        ++$rapport['ignores'];
                        continue;
                    }
                    $existant->setReferentiel($ref);
                    $existant->setMappingEntrees($mapping);
                    $existant->setConditionEtape($etape->condition);
                    $existant->setSortie($etape->sortie);
                    ++$rapport['modifies'];
                    continue;
                }

                $entite = new ChaineFlechage($nom, $etape->etape, $ref, $mapping, $etape->sortie);
                $entite->setConditionEtape($etape->condition);
                $this->em->persist($entite);
                ++$rapport['crees'];
            }
        }
    }

    private function plusAncienExercice(): ?int
    {
        $annee = $this->connection->fetchOne('SELECT MIN(annee) FROM sof_exercice');

        return is_numeric($annee) ? (int) $annee : null;
    }
}
