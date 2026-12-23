<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Depenses\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Consolidation\MontantMensuelRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Support\Montant;
use App\Module\ServiceOperationsFinancieres\Depenses\Support\DepensesManuellesDefinition;
use App\Module\ServiceOperationsFinancieres\Depenses\Support\ImputationsCalculEngine;
use App\Module\ServiceOperationsFinancieres\Depenses\Support\ImputationsModele;
use App\Module\ServiceOperationsFinancieres\Depenses\Support\SourceCopieImputations;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\MontantMensuel;
use App\Module\ServiceOperationsFinancieres\Enum\OrigineMontantMensuel;
use App\Module\ServiceOperationsFinancieres\Enum\SensMontantCompte;
use App\Module\ServiceOperationsFinancieres\Enum\TypeGrille;
use App\Module\ServiceOperationsFinancieres\Parametrage\Service\GrilleService;
use App\Module\ServiceOperationsFinancieres\Srot\Support\SensRubrique;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Grilles dépenses manuelles + Imputations CSV 42 + montant_mensuel MANUEL (lot 6 / E-05).
 */
class DepensesManuellesService
{
    public function __construct(
        private readonly GrilleService $grilleService,
        private readonly MontantMensuelRepository $montantMensuelRepository,
        private readonly ImputationsCalculEngine $calculEngine,
        private readonly EntityManagerInterface $em,
        /** @var iterable<SourceCopieImputations> */
        #[AutowireIterator(SourceCopieImputations::TAG)]
        private readonly iterable $copies,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function obtenir(int $exerciceAnnee, string $type): array
    {
        $typeEnum = $this->parserType($type);
        if ($typeEnum === TypeGrille::IMPUTATIONS) {
            return $this->obtenirImputations($exerciceAnnee);
        }

        $grille = $this->grilleService->obtenir($exerciceAnnee, $typeEnum->value);
        if (($grille['lignes'] ?? []) === []) {
            $grille['lignes'] = $this->lignesModeleVides($typeEnum);
        } else {
            $grille['lignes'] = $this->fusionnerModele($typeEnum, $grille['lignes']);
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
            return $this->enregistrerSaisiesImputations($exerciceAnnee, $donnees);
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

        // PERSONNEL : miroir vers les lignes SAISIE Imputations.
        if ($typeEnum === TypeGrille::PERSONNEL) {
            $this->propagerVersImputations($exerciceAnnee, $lignesOut);
        }

        $this->grilleService->enregistrer($exerciceAnnee, $typeEnum->value, [
            'unite_saisie' => $donnees['unite_saisie'] ?? $typeEnum->uniteImportDefaut(),
            'lignes' => $lignesOut,
        ]);

        $this->synchroniserMontantsManuels($exerciceAnnee);

        return $this->obtenir($exerciceAnnee, $typeEnum->value);
    }

    /**
     * Macro Initialiser : remet à zéro les SAISIE (brute OUI) du mois ;
     * conserve SAISIE_NON_EFFACEE et les lignes 76–80 (à confirmer).
     *
     * @return array<string, mixed>
     */
    public function initialiserMois(int $exerciceAnnee, int $mois): array
    {
        if ($mois < 1 || $mois > 12) {
            throw new DonneesInvalidesException('Mois invalide (1–12).');
        }

        $modele = ImputationsModele::lignes();
        $grille = $this->grilleService->obtenir($exerciceAnnee, TypeGrille::IMPUTATIONS->value);
        $parCode = [];
        foreach ($grille['lignes'] ?? [] as $l) {
            if (\is_array($l)) {
                $parCode[(string) ($l['code'] ?? '')] = $l;
            }
        }

        $lignesOut = [];
        $ordre = 0;
        foreach ($modele as $m) {
            $code = 'l'.$m['ligne'];
            $exist = $parCode[$code] ?? null;
            $moisVals = $exist['mois'] ?? array_fill(0, 12, '0.00');
            if (!\is_array($moisVals)) {
                $moisVals = array_fill(0, 12, '0.00');
            }
            $role = $m['role'];
            $protege = ImputationsModele::estProtegeeInitialisation($m['ligne'])
                || $role === 'SAISIE_NON_EFFACEE';
            if ($role === 'SAISIE' && !$protege) {
                $moisVals[$mois - 1] = '0.00';
            }
            $lignesOut[] = [
                'code' => $code,
                'libelle' => $m['libelle'],
                'ordre' => $ordre++,
                'rubrique_code' => $m['code_srot'],
                'niveau' => $role === 'AGREGAT' ? 0 : 1,
                'calculable' => $role === 'CALCULEE' || $role === 'AGREGAT',
                'role' => $role,
                'mois' => $moisVals,
            ];
        }

        $this->grilleService->enregistrer($exerciceAnnee, TypeGrille::IMPUTATIONS->value, [
            'unite_saisie' => 'FCFA',
            'lignes' => $lignesOut,
        ]);

        // Miroir PERSONNEL.
        $this->replierImputationsVersPages($exerciceAnnee, $lignesOut);
        $this->synchroniserMontantsManuels($exerciceAnnee);

        return [
            'ok' => true,
            'exercice_annee' => $exerciceAnnee,
            'mois' => $mois,
            'message' => sprintf(
                'Mois %d initialisé (SAISIE remises à zéro ; SAISIE_NON_EFFACEE et lignes 76–80 conservées — à confirmer).',
                $mois,
            ),
            'imputations' => $this->obtenirImputations($exerciceAnnee),
        ];
    }

    /**
     * Contrôle non bloquant : solde / pensions manuels vs lots RCDD / liquidatifs.
     *
     * @return array<string, mixed>
     */
    public function controle(int $exerciceAnnee): array
    {
        $parCode = $this->agregerCodesSrot($exerciceAnnee);
        $solde = $parCode['N'] ?? array_fill(0, 12, '0.00');
        $pensions = $parCode['AF'] ?? array_fill(0, 12, '0.00');
        $totalSolde = array_reduce($solde, static fn (string $a, string $b): string => bcadd($a, $b, 2), '0.00');
        $totalPensions = array_reduce($pensions, static fn (string $a, string $b): string => bcadd($a, $b, 2), '0.00');

        return [
            'exercice_annee' => $exerciceAnnee,
            'solde_permanente' => [
                'code' => 'N',
                'mois' => $solde,
                'total' => $totalSolde,
            ],
            'pensions' => [
                'code' => 'AF',
                'mois' => $pensions,
                'total' => $totalPensions,
            ],
            'ecart' => null,
            'message' => 'Contrôle non bloquant : comparer solde (N) et pensions (AF) avec les déversements IG (RCDD) et états liquidatifs s\'ils sont importés.',
        ];
    }

    /**
     * Agrège CODE_SROT des Imputations calculées → montant_mensuel MANUEL.
     */
    public function synchroniserMontantsManuels(int $exerciceAnnee): void
    {
        $parCode = $this->agregerCodesSrot($exerciceAnnee);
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
                    SensRubrique::pour((string) $code, SensMontantCompte::DEPENSE),
                    $code,
                    $m,
                    OrigineMontantMensuel::MANUEL,
                    $montant,
                ));
            }
        }
        $this->em->flush();

        // Persiste la vue Imputations calculée.
        $this->persisterVueImputations($exerciceAnnee);
    }

    /**
     * @return array<string, mixed>
     */
    private function obtenirImputations(int $exerciceAnnee): array
    {
        $calculees = $this->calculerImputationsCompletes($exerciceAnnee);
        $lignes = [];
        $ordre = 0;
        foreach (ImputationsModele::lignes() as $m) {
            $ligne = $m['ligne'];
            $role = $m['role'];
            $mois = [];
            for ($i = 0; $i < 12; ++$i) {
                $mois[] = $calculees[$i][$ligne] ?? '0.00';
            }
            $editable = ImputationsModele::estSaisie($role);
            $lignes[] = [
                'id' => null,
                'code' => 'l'.$ligne,
                'libelle' => $m['libelle'],
                'ordre' => $ordre++,
                'rubrique_code' => $m['code_srot'],
                'niveau' => $role === 'AGREGAT' ? 0 : 1,
                'calculable' => !$editable,
                'role' => $role,
                'brute' => $m['brute'],
                'editable' => $editable,
                'mois' => $mois,
            ];
        }

        return [
            'type' => TypeGrille::IMPUTATIONS->value,
            'exercice_annee' => $exerciceAnnee,
            'unite_saisie' => 'FCFA',
            'lignes' => $lignes,
            'lecture_seule' => false,
            'saisie_partielle' => true,
            'message' => 'Lignes SAISIE éditables ; CALCULEE / AGREGAT depuis auxiliaires (CSV 42) ; CHAINE (77 à 80) : copie en lecture seule de la chaîne Retenues pension et CNAMGS.',
        ];
    }

    /**
     * @param array<string, mixed> $donnees
     *
     * @return array<string, mixed>
     */
    private function enregistrerSaisiesImputations(int $exerciceAnnee, array $donnees): array
    {
        $modele = ImputationsModele::lignes();
        $roles = [];
        foreach ($modele as $m) {
            $roles[$m['ligne']] = $m['role'];
        }

        $lignesIn = $donnees['lignes'] ?? null;
        if (!\is_array($lignesIn)) {
            throw new DonneesInvalidesException('Le tableau « lignes » est obligatoire.');
        }

        $exist = $this->grilleService->obtenir($exerciceAnnee, TypeGrille::IMPUTATIONS->value);
        $parCode = [];
        foreach ($exist['lignes'] ?? [] as $l) {
            if (\is_array($l)) {
                $parCode[(string) ($l['code'] ?? '')] = $l;
            }
        }

        foreach ($lignesIn as $raw) {
            if (!\is_array($raw)) {
                continue;
            }
            $code = trim((string) ($raw['code'] ?? ''));
            if (!preg_match('/^l(\d+)$/', $code, $mm)) {
                continue;
            }
            $num = (int) $mm[1];
            if (!ImputationsModele::estSaisie($roles[$num] ?? '')) {
                continue;
            }
            $mois = $raw['mois'] ?? [];
            if (!\is_array($mois)) {
                continue;
            }
            $parCode[$code] = [
                'code' => $code,
                'libelle' => (string) ($raw['libelle'] ?? ''),
                'rubrique_code' => $raw['rubrique_code'] ?? null,
                'mois' => $mois,
            ];
        }

        $lignesOut = [];
        $ordre = 0;
        foreach ($modele as $m) {
            $code = 'l'.$m['ligne'];
            $ex = $parCode[$code] ?? null;
            $lignesOut[] = [
                'code' => $code,
                'libelle' => $m['libelle'],
                'ordre' => $ordre++,
                'rubrique_code' => $m['code_srot'],
                'niveau' => $m['role'] === 'AGREGAT' ? 0 : 1,
                'calculable' => $m['role'] === 'CALCULEE' || $m['role'] === 'AGREGAT',
                'role' => $m['role'],
                'mois' => $ex['mois'] ?? array_fill(0, 12, '0.00'),
            ];
        }

        $this->grilleService->enregistrer($exerciceAnnee, TypeGrille::IMPUTATIONS->value, [
            'unite_saisie' => 'FCFA',
            'lignes' => $lignesOut,
        ]);
        $this->replierImputationsVersPages($exerciceAnnee, $lignesOut);
        $this->synchroniserMontantsManuels($exerciceAnnee);

        return $this->obtenirImputations($exerciceAnnee);
    }

    /**
     * Montants saisis avant la chaîne des retenues pension et CNAMGS, mois par mois, pour sa reprise : ceux
     * de la grille Imputations, sinon ceux de l'ancienne grille « Retenues » (plus de page ni de saisie,
     * mais ses données restent). Ces lignes sont maintenant une copie de la chaîne : la copie n'est pas
     * enregistrée, la saisie d'avant reste en base.
     *
     * @param list<int> $lignes numéros de ligne du modèle
     *
     * @return array<int, list<string>> ligne → 12 montants (janvier à décembre)
     */
    public function saisiesEnregistrees(int $exerciceAnnee, array $lignes): array
    {
        $imputations = $this->valeursEnregistrees($exerciceAnnee, TypeGrille::IMPUTATIONS);
        $anciennes = $this->valeursEnregistrees($exerciceAnnee, TypeGrille::RETENUES);
        $out = [];
        foreach ($lignes as $ligne) {
            for ($i = 0; $i < 12; ++$i) {
                $v = $imputations[$ligne][$i] ?? '0.00';
                $out[$ligne][$i] = bccomp($v, '0', 2) !== 0 ? $v : ($anciennes[$ligne][$i] ?? '0.00');
            }
        }

        return $out;
    }

    /**
     * Montants de chaque CodeM du modèle Imputations, mois par mois, calculés par la formule du CSV 42
     * (seul endroit où elle existe) : la chaîne Appuis, avances et emprunts en tire ses lignes calculées.
     *
     * @return array<string, list<string>> CodeM → 12 montants (janvier à décembre)
     */
    public function montantsParCode(int $exerciceAnnee): array
    {
        return $this->agregerCodesSrot($exerciceAnnee);
    }

    /**
     * Composantes d'un CodeM dont la formule additionne des cellules de grilles auxiliaires (AAE4 =
     * Récap BTA OTA C7 + C10…), mois par mois, avec le libellé de la ligne de grille. Autre formule :
     * aucune composante.
     *
     * @return list<array{libelle: string, grille: string, cellule: string, mois: list<string>}>
     */
    public function composantesCodeM(int $exerciceAnnee, string $codeM): array
    {
        $formule = null;
        foreach (ImputationsModele::lignes() as $m) {
            if ($m['code_srot'] === $codeM) {
                $formule = $m['formule'];
                break;
            }
        }
        $termes = $formule !== null ? $this->calculEngine->termesFeuilles($formule) : [];
        if ($termes === []) {
            return [];
        }
        $aux = $this->chargerAuxiliaires($exerciceAnnee);
        $out = [];
        foreach ($termes as $t) {
            $libelle = strtoupper($t['cellule']);
            foreach (DepensesManuellesDefinition::lignes($t['grille']) as $def) {
                if ($def['code'] === $t['cellule']) {
                    $libelle = $def['libelle'];
                    break;
                }
            }
            $valeurs = $aux[$t['grille']->value][$t['cellule']] ?? array_fill(0, 12, '0.00');
            $out[] = [
                'libelle' => $libelle,
                'grille' => $t['grille']->libelle(),
                'cellule' => strtoupper($t['cellule']),
                'mois' => array_map(static fn (string $v): string => bcmul((string) $t['signe'], $v, 2), $valeurs),
            ];
        }

        return $out;
    }

    /**
     * @return array<int, list<string>> ligne → 12 montants enregistrés
     */
    private function valeursEnregistrees(int $exerciceAnnee, TypeGrille $type): array
    {
        $out = [];
        foreach ($this->grilleService->obtenir($exerciceAnnee, $type->value)['lignes'] ?? [] as $l) {
            if (!\is_array($l) || !preg_match('/^l(\d+)$/', (string) ($l['code'] ?? ''), $mm)) {
                continue;
            }
            $raw = \is_array($l['mois'] ?? null) ? $l['mois'] : [];
            for ($i = 0; $i < 12; ++$i) {
                $out[(int) $mm[1]][$i] = isset($raw[$i]) ? Montant::normaliser((string) $raw[$i]) : '0.00';
            }
        }

        return $out;
    }

    /**
     * @return list<array<int, string>> index mois 0..11 → (ligne → montant)
     */
    private function calculerImputationsCompletes(int $exerciceAnnee): array
    {
        $modele = ImputationsModele::lignes();
        $aux = $this->chargerAuxiliaires($exerciceAnnee);
        $saisiesParMois = $this->chargerSaisiesImputations($exerciceAnnee);

        // Bridge PERSONNEL → saisies si Imputations vides.
        $this->injecterPontSaisie($exerciceAnnee, $saisiesParMois);
        // Lignes CHAINE : copie de la chaîne, à la place de toute valeur enregistrée.
        $this->injecterCopieChaine($exerciceAnnee, $modele, $saisiesParMois);

        $out = [];
        for ($i = 0; $i < 12; ++$i) {
            $auxMois = [];
            foreach ($aux as $type => $parCode) {
                $auxMois[$type] = [];
                foreach ($parCode as $code => $mois) {
                    $auxMois[$type][$code] = $mois[$i] ?? '0.00';
                }
            }
            $out[$i] = $this->calculEngine->evaluerMois($modele, $auxMois, $saisiesParMois[$i] ?? []);
        }

        return $out;
    }

    /**
     * @return array<string, list<string>>
     */
    private function agregerCodesSrot(int $exerciceAnnee): array
    {
        $calculees = $this->calculerImputationsCompletes($exerciceAnnee);
        $parCode = [];
        foreach (ImputationsModele::lignes() as $m) {
            $code = $m['code_srot'] ?? null;
            if ($code === null || $code === '') {
                continue;
            }
            if (!isset($parCode[$code])) {
                $parCode[$code] = array_fill(0, 12, '0.00');
            }
            for ($i = 0; $i < 12; ++$i) {
                $v = $calculees[$i][$m['ligne']] ?? '0.00';
                $parCode[$code][$i] = bcadd($parCode[$code][$i], $v, 2);
            }
        }

        return $parCode;
    }

    private function persisterVueImputations(int $exerciceAnnee): void
    {
        $calculees = $this->calculerImputationsCompletes($exerciceAnnee);
        $exist = $this->grilleService->obtenir($exerciceAnnee, TypeGrille::IMPUTATIONS->value);
        $saisies = [];
        foreach ($exist['lignes'] ?? [] as $l) {
            if (!\is_array($l)) {
                continue;
            }
            $code = (string) ($l['code'] ?? '');
            if (preg_match('/^l(\d+)$/', $code, $mm)) {
                $num = (int) $mm[1];
                // Conserve les mois saisis pour les lignes éditables.
                $saisies[$code] = $l['mois'] ?? array_fill(0, 12, '0.00');
            }
        }

        $lignesOut = [];
        $ordre = 0;
        foreach (ImputationsModele::lignes() as $m) {
            $code = 'l'.$m['ligne'];
            $role = $m['role'];
            $mois = [];
            for ($i = 0; $i < 12; ++$i) {
                // Ligne CHAINE : la saisie d'avant la chaîne reste enregistrée (source de sa reprise).
                if (ImputationsModele::estValeurFournie($role)) {
                    $mois[] = \is_array($saisies[$code] ?? null)
                        ? Montant::normaliser((string) (($saisies[$code][$i] ?? '0')))
                        : '0.00';
                } else {
                    $mois[] = $calculees[$i][$m['ligne']] ?? '0.00';
                }
            }
            $lignesOut[] = [
                'code' => $code,
                'libelle' => $m['libelle'],
                'ordre' => $ordre++,
                'rubrique_code' => $m['code_srot'],
                'niveau' => $role === 'AGREGAT' ? 0 : 1,
                'calculable' => $role === 'CALCULEE' || $role === 'AGREGAT',
                'role' => $role,
                'mois' => $mois,
            ];
        }

        $this->grilleService->enregistrer($exerciceAnnee, TypeGrille::IMPUTATIONS->value, [
            'unite_saisie' => 'FCFA',
            'lignes' => $lignesOut,
        ]);
    }

    /**
     * @return array<string, array<string, list<string>>> type → code → 12 mois
     */
    private function chargerAuxiliaires(int $exerciceAnnee): array
    {
        $out = [];
        foreach ([
            TypeGrille::DETTE_BRUTE,
            TypeGrille::RECAP_BTA_OTA,
            TypeGrille::FACILITES,
            TypeGrille::AGIOS,
            TypeGrille::FONDS_COVID,
        ] as $type) {
            $grille = $this->grilleService->obtenir($exerciceAnnee, $type->value);
            $out[$type->value] = [];
            foreach ($grille['lignes'] ?? [] as $l) {
                if (!\is_array($l)) {
                    continue;
                }
                $code = strtolower(trim((string) ($l['code'] ?? '')));
                if ($code === '') {
                    continue;
                }
                $mois = [];
                $raw = $l['mois'] ?? [];
                for ($i = 0; $i < 12; ++$i) {
                    $mois[] = isset($raw[$i]) ? Montant::normaliser((string) $raw[$i]) : '0.00';
                }
                $out[$type->value][$code] = $mois;
            }
        }

        return $out;
    }

    /**
     * @return array<int, array<int, string>> moisIndex → (ligne → montant)
     */
    private function chargerSaisiesImputations(int $exerciceAnnee): array
    {
        $grille = $this->grilleService->obtenir($exerciceAnnee, TypeGrille::IMPUTATIONS->value);
        $roles = [];
        foreach (ImputationsModele::lignes() as $m) {
            $roles[$m['ligne']] = $m['role'];
        }
        $parMois = array_fill(0, 12, []);
        foreach ($grille['lignes'] ?? [] as $l) {
            if (!\is_array($l)) {
                continue;
            }
            $code = (string) ($l['code'] ?? '');
            if (!preg_match('/^l(\d+)$/', $code, $mm)) {
                continue;
            }
            $num = (int) $mm[1];
            if (!ImputationsModele::estSaisie($roles[$num] ?? '')) {
                continue;
            }
            $raw = $l['mois'] ?? [];
            for ($i = 0; $i < 12; ++$i) {
                $parMois[$i][$num] = isset($raw[$i]) ? Montant::normaliser((string) $raw[$i]) : '0.00';
            }
        }

        return $parMois;
    }

    /**
     * @param array<int, array<int, string>> $saisiesParMois
     */
    private function injecterPontSaisie(int $exerciceAnnee, array &$saisiesParMois): void
    {
        foreach ([TypeGrille::PERSONNEL] as $type) {
            $grille = $this->grilleService->obtenir($exerciceAnnee, $type->value);
            foreach ($grille['lignes'] ?? [] as $l) {
                if (!\is_array($l)) {
                    continue;
                }
                $code = (string) ($l['code'] ?? '');
                if (!preg_match('/^l(\d+)$/', $code, $mm)) {
                    continue;
                }
                $num = (int) $mm[1];
                $raw = $l['mois'] ?? [];
                for ($i = 0; $i < 12; ++$i) {
                    $v = isset($raw[$i]) ? Montant::normaliser((string) $raw[$i]) : '0.00';
                    if (bccomp($v, '0.00', 2) === 0) {
                        continue;
                    }
                    $actuel = $saisiesParMois[$i][$num] ?? '0.00';
                    if (bccomp($actuel, '0.00', 2) === 0) {
                        $saisiesParMois[$i][$num] = $v;
                    }
                }
            }
        }
    }

    /**
     * @param list<array<string, mixed>>      $modele
     * @param array<int, array<int, string>> $saisiesParMois
     */
    private function injecterCopieChaine(int $exerciceAnnee, array $modele, array &$saisiesParMois): void
    {
        $lignes = [];
        foreach ($modele as $m) {
            if ($m['role'] === ImputationsModele::ROLE_CHAINE) {
                $lignes[(int) $m['ligne']] = ['libelle' => (string) $m['libelle'], 'code_srot' => $m['code_srot']];
            }
        }
        if ($lignes === []) {
            return;
        }
        // Une ligne déjà copiée par une source ne l'est pas par la suivante.
        foreach ($this->copies as $source) {
            foreach ($source->copieDesLignes($exerciceAnnee, $lignes) as $ligne => $montants) {
                if (!isset($lignes[$ligne])) {
                    continue;
                }
                foreach ($montants as $i => $montant) {
                    $saisiesParMois[$i][$ligne] = $montant;
                }
                unset($lignes[$ligne]);
            }
        }
    }

    /**
     * @param list<array<string, mixed>> $lignes
     */
    private function propagerVersImputations(int $exerciceAnnee, array $lignes): void
    {
        $exist = $this->grilleService->obtenir($exerciceAnnee, TypeGrille::IMPUTATIONS->value);
        $parCode = [];
        foreach ($exist['lignes'] ?? [] as $l) {
            if (\is_array($l)) {
                $parCode[(string) ($l['code'] ?? '')] = $l;
            }
        }
        foreach ($lignes as $l) {
            $code = (string) ($l['code'] ?? '');
            if (!preg_match('/^l\d+$/', $code)) {
                continue;
            }
            $parCode[$code] = [
                'code' => $code,
                'libelle' => $l['libelle'] ?? '',
                'rubrique_code' => $l['rubrique_code'] ?? null,
                'mois' => $l['mois'] ?? array_fill(0, 12, '0.00'),
            ];
        }

        $lignesOut = [];
        $ordre = 0;
        foreach (ImputationsModele::lignes() as $m) {
            $code = 'l'.$m['ligne'];
            $ex = $parCode[$code] ?? null;
            $lignesOut[] = [
                'code' => $code,
                'libelle' => $m['libelle'],
                'ordre' => $ordre++,
                'rubrique_code' => $m['code_srot'],
                'niveau' => $m['role'] === 'AGREGAT' ? 0 : 1,
                'calculable' => $m['role'] === 'CALCULEE' || $m['role'] === 'AGREGAT',
                'role' => $m['role'],
                'mois' => $ex['mois'] ?? array_fill(0, 12, '0.00'),
            ];
        }
        $this->grilleService->enregistrer($exerciceAnnee, TypeGrille::IMPUTATIONS->value, [
            'unite_saisie' => 'FCFA',
            'lignes' => $lignesOut,
        ]);
    }

    /**
     * @param list<array<string, mixed>> $lignesImp
     */
    private function replierImputationsVersPages(int $exerciceAnnee, array $lignesImp): void
    {
        $parCode = [];
        foreach ($lignesImp as $l) {
            $parCode[(string) ($l['code'] ?? '')] = $l;
        }
        foreach ([TypeGrille::PERSONNEL] as $type) {
            $out = [];
            $ordre = 0;
            foreach (DepensesManuellesDefinition::lignes($type) as $def) {
                $ex = $parCode[$def['code']] ?? null;
                $out[] = [
                    'code' => $def['code'],
                    'libelle' => $def['libelle'],
                    'ordre' => $ordre++,
                    'rubrique_code' => $def['rubrique_code'],
                    'niveau' => $def['niveau'],
                    'calculable' => false,
                    'mois' => $ex['mois'] ?? array_fill(0, 12, '0.00'),
                ];
            }
            $this->grilleService->enregistrer($exerciceAnnee, $type->value, [
                'unite_saisie' => 'FCFA',
                'lignes' => $out,
            ]);
        }
    }

    private function parserType(string $type): TypeGrille
    {
        $t = TypeGrille::tryFrom(strtoupper(trim($type)));
        if (!$t instanceof TypeGrille || !DepensesManuellesDefinition::estTypeManuel($t)) {
            throw new DonneesInvalidesException(
                'Type invalide (DETTE_BRUTE, RECAP_BTA_OTA, FACILITES, AGIOS, FONDS_COVID, PERSONNEL, IMPUTATIONS).',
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
}
