<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Service;

use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\MontantMensuel;
use App\Module\ServiceOperationsFinancieres\Enum\OrigineMontantMensuel;
use App\Module\ServiceOperationsFinancieres\Enum\TypeGrille;
use App\Module\ServiceOperationsFinancieres\Repository\MontantMensuelRepository;
use App\Module\ServiceOperationsFinancieres\Support\DepensesManuellesDefinition;
use App\Module\ServiceOperationsFinancieres\Support\Montant;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Grilles dépenses manuelles + écriture montant_mensuel MANUEL (ECARTS E-05).
 */
class DepensesManuellesService
{
    public function __construct(
        private readonly GrilleService $grilleService,
        private readonly MontantMensuelRepository $montantMensuelRepository,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function obtenir(int $exerciceAnnee, string $type): array
    {
        $typeEnum = $this->parserType($type);
        $grille = $this->grilleService->obtenir($exerciceAnnee, $typeEnum->value);
        if (($grille['lignes'] ?? []) === []) {
            $grille['lignes'] = $this->lignesModeleVides($typeEnum);
        } else {
            $grille['lignes'] = $this->fusionnerModele($typeEnum, $grille['lignes']);
        }

        if ($typeEnum === TypeGrille::IMPUTATIONS) {
            $grille['lignes'] = $this->lignesImputationsCalculees($exerciceAnnee);
            $grille['lecture_seule'] = true;
        }

        return $grille;
    }

    /**
     * @param array<string, mixed> $donnees
     *
     * @return array<string, mixed>
     */
    public function enregistrer(int $exerciceAnnee, string $type, array $donnees): array
    {
        $typeEnum = $this->parserType($type);
        if ($typeEnum === TypeGrille::IMPUTATIONS) {
            throw new DonneesInvalidesException(
                'Les imputations sont calculées depuis les grilles auxiliaires — enregistrer Dette, BTA/OTA, etc.',
            );
        }

        $modele = DepensesManuellesDefinition::lignes($typeEnum);
        $parCode = [];
        foreach ($modele as $m) {
            $parCode[$m['code']] = $m;
        }

        $lignesIn = $donnees['lignes'] ?? null;
        if (!\is_array($lignesIn)) {
            throw new DonneesInvalidesException('Le tableau « lignes » est obligatoire.');
        }

        $lignesOut = [];
        $ordre = 0;
        foreach ($lignesIn as $raw) {
            if (!\is_array($raw)) {
                continue;
            }
            $codeLigne = trim((string) ($raw['code'] ?? ''));
            $def = $parCode[$codeLigne] ?? null;
            if ($def === null) {
                // Ignore les lignes hors modèle (évite codes libres).
                continue;
            }
            $mois = $raw['mois'] ?? [];
            if (!\is_array($mois)) {
                $mois = [];
            }
            $lignesOut[] = [
                'code' => $def['code'],
                'libelle' => $def['libelle'],
                'ordre' => $ordre,
                'rubrique_code' => $def['rubrique_code'],
                'niveau' => $def['niveau'],
                'calculable' => $def['calculable'],
                'mois' => $mois,
            ];
            ++$ordre;
        }

        // Complète les lignes du modèle absentes de la saisie.
        foreach ($modele as $def) {
            $trouve = false;
            foreach ($lignesOut as $l) {
                if ($l['code'] === $def['code']) {
                    $trouve = true;
                    break;
                }
            }
            if (!$trouve) {
                $lignesOut[] = [
                    'code' => $def['code'],
                    'libelle' => $def['libelle'],
                    'ordre' => $ordre++,
                    'rubrique_code' => $def['rubrique_code'],
                    'niveau' => $def['niveau'],
                    'calculable' => $def['calculable'],
                    'mois' => array_fill(0, 12, '0'),
                ];
            }
        }

        $this->grilleService->enregistrer($exerciceAnnee, $typeEnum->value, [
            'unite_saisie' => $donnees['unite_saisie'] ?? $typeEnum->uniteImportDefaut(),
            'lignes' => $lignesOut,
        ]);

        $this->synchroniserMontantsManuels($exerciceAnnee);

        return $this->obtenir($exerciceAnnee, $typeEnum->value);
    }

    /**
     * Agrège les codes SROT des grilles auxiliaires → montant_mensuel MANUEL.
     */
    public function synchroniserMontantsManuels(int $exerciceAnnee): void
    {
        /** @var array<string, list<string>> $parCode mois[0..11] */
        $parCode = [];
        foreach (DepensesManuellesDefinition::typesAuxiliaires() as $type) {
            $grille = $this->grilleService->obtenir($exerciceAnnee, $type->value);
            foreach ($grille['lignes'] ?? [] as $ligne) {
                if (!\is_array($ligne)) {
                    continue;
                }
                $rubrique = trim((string) ($ligne['rubrique_code'] ?? ''));
                if ($rubrique === '') {
                    continue;
                }
                if (!isset($parCode[$rubrique])) {
                    $parCode[$rubrique] = array_fill(0, 12, '0.00');
                }
                $mois = $ligne['mois'] ?? [];
                if (!\is_array($mois)) {
                    continue;
                }
                for ($i = 0; $i < 12; ++$i) {
                    $v = isset($mois[$i]) ? Montant::normaliser((string) $mois[$i]) : '0.00';
                    $parCode[$rubrique][$i] = bcadd($parCode[$rubrique][$i], $v, 2);
                }
            }
        }

        $codesManuels = DepensesManuellesDefinition::codesSrot();
        $existants = $this->montantMensuelRepository->listerParExercice(
            $exerciceAnnee,
            OrigineMontantMensuel::MANUEL,
        );
        foreach ($existants as $e) {
            if (in_array($e->getRubriqueCode(), $codesManuels, true)) {
                $this->em->remove($e);
            }
        }
        $this->em->flush();

        foreach ($parCode as $code => $mois) {
            for ($m = 1; $m <= 12; ++$m) {
                $montant = $mois[$m - 1];
                if (bccomp($montant, '0.00', 2) === 0) {
                    continue;
                }
                $this->em->persist(new MontantMensuel(
                    $exerciceAnnee,
                    $code,
                    $m,
                    OrigineMontantMensuel::MANUEL,
                    $montant,
                ));
            }
        }
        $this->em->flush();

        // Persiste aussi la grille IMPUTATIONS (vue calculée).
        $lignesImp = [];
        $ordre = 0;
        foreach (DepensesManuellesDefinition::lignes(TypeGrille::IMPUTATIONS) as $def) {
            $code = (string) $def['rubrique_code'];
            $lignesImp[] = [
                'code' => $def['code'],
                'libelle' => $def['libelle'],
                'ordre' => $ordre++,
                'rubrique_code' => $code,
                'niveau' => 0,
                'calculable' => true,
                'mois' => $parCode[$code] ?? array_fill(0, 12, '0.00'),
            ];
        }
        $this->grilleService->enregistrer($exerciceAnnee, TypeGrille::IMPUTATIONS->value, [
            'unite_saisie' => 'FCFA',
            'lignes' => $lignesImp,
        ]);
    }

    private function parserType(string $type): TypeGrille
    {
        $t = TypeGrille::tryFrom(strtoupper(trim($type)));
        if (!$t instanceof TypeGrille || !DepensesManuellesDefinition::estTypeManuel($t)) {
            throw new DonneesInvalidesException(
                'Type invalide (DETTE_BRUTE, RECAP_BTA_OTA, FACILITES, AGIOS, FONDS_COVID, PERSONNEL, RETENUES, IMPUTATIONS).',
            );
        }

        return $t;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function lignesModeleVides(TypeGrille $type): array
    {
        $out = [];
        $ordre = 0;
        foreach (DepensesManuellesDefinition::lignes($type) as $def) {
            $out[] = [
                'id' => null,
                'code' => $def['code'],
                'libelle' => $def['libelle'],
                'ordre' => $ordre++,
                'rubrique_code' => $def['rubrique_code'],
                'niveau' => $def['niveau'],
                'calculable' => $def['calculable'],
                'mois' => array_fill(0, 12, '0.00'),
            ];
        }

        return $out;
    }

    /**
     * @param list<array<string, mixed>> $lignes
     *
     * @return list<array<string, mixed>>
     */
    private function fusionnerModele(TypeGrille $type, array $lignes): array
    {
        $parCode = [];
        foreach ($lignes as $l) {
            if (!\is_array($l)) {
                continue;
            }
            $parCode[(string) ($l['code'] ?? '')] = $l;
        }
        $out = [];
        $ordre = 0;
        foreach (DepensesManuellesDefinition::lignes($type) as $def) {
            $exist = $parCode[$def['code']] ?? null;
            $out[] = [
                'id' => $exist['id'] ?? null,
                'code' => $def['code'],
                'libelle' => $def['libelle'],
                'ordre' => $ordre++,
                'rubrique_code' => $def['rubrique_code'],
                'niveau' => $def['niveau'],
                'calculable' => $def['calculable'],
                'mois' => $exist['mois'] ?? array_fill(0, 12, '0.00'),
            ];
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function lignesImputationsCalculees(int $exerciceAnnee): array
    {
        $grille = $this->grilleService->obtenir($exerciceAnnee, TypeGrille::IMPUTATIONS->value);
        if (($grille['lignes'] ?? []) !== []) {
            return $this->fusionnerModele(TypeGrille::IMPUTATIONS, $grille['lignes']);
        }

        return $this->lignesModeleVides(TypeGrille::IMPUTATIONS);
    }
}
