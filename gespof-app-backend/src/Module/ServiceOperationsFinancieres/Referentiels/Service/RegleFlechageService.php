<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Service;

use App\Module\ServiceOperationsFinancieres\Entite\Import\LotImport;
use App\Module\ServiceOperationsFinancieres\Enum\DomaineFlechage;
use App\Module\ServiceOperationsFinancieres\Enum\FormatImport;
use App\Module\ServiceOperationsFinancieres\Enum\SensMontantCompte;
use App\Module\ServiceOperationsFinancieres\Enum\StatutLotImport;
use App\Module\ServiceOperationsFinancieres\Imports\Repository\LotImportRepository;
use App\Module\ServiceOperationsFinancieres\Recettes\Correspondants\CorrespondantMouvementRepository;
use App\Shared\Exception\DonneesInvalidesException;

/**
 * Lecture / test des tables de décision de fléchage (CRUD sof_regle_flechage retiré — lot 2).
 */
class RegleFlechageService
{
    public function __construct(
        private readonly LotImportRepository $lotImportRepository,
        private readonly CorrespondantMouvementRepository $correspondantMouvementRepository,
        private readonly FlechageDeterministeService $flechageDeterministe,
    ) {
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    public function tablesDecision(): array
    {
        return $this->flechageDeterministe->tablesDecision();
    }

    /**
     * @param array<string, mixed> $donnees
     *
     * @return array<string, mixed>
     */
    public function tester(array $donnees): array
    {
        $domaineBrut = strtolower(trim((string) ($donnees['domaine'] ?? '')));
        $sens = strtolower(trim((string) ($donnees['sens'] ?? 'depense')));

        $domaine = match (true) {
            $domaineBrut !== '' => $this->parserDomaine($domaineBrut),
            str_starts_with($sens, 'rec') => DomaineFlechage::CORRESP_RECETTE,
            default => DomaineFlechage::CORRESP_DEPENSE,
        };

        // Testeur : date saisie (AAAA-MM-JJ), sinon aujourd'hui.
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($donnees['date'] ?? ''))
            ?: new \DateTimeImmutable('today');
        $res = $this->flechageDeterministe->flecher($domaine, $donnees, $date);
        $code = $res['code'];
        $trouve = $code !== '' && $code !== 'NONE';

        return [
            'trouve' => $trouve,
            'code' => $trouve ? $code : null,
            'motif' => $res['motif'],
            'titre' => $res['titre'],
            'meta' => $res['meta'],
            'domaine' => $domaine->value,
            'compat_excel' => $this->flechageDeterministe->compatExcel(),
            'message' => $trouve
                ? sprintf('Code obtenu : %s (%s).', $code, $res['meta']['table'] ?? 'table')
                : sprintf('Aucune règle déterministe (%s).', $res['motif'] ?? 'NONE'),
        ];
    }

    /**
     * @return array{
     *   lot_id: int|null,
     *   lot_importe_le: ?string,
     *   recettes: list<array{categorie: string, trouve: bool, code: ?string}>,
     *   depenses: list<array{categorie: string, trouve: bool, code: ?string}>,
     *   sans_regle: list<array{sens: string, categorie: string}>,
     *   message: ?string
     * }
     */
    public function couvertureCorrespondants(): array
    {
        $lot = $this->dernierLotCorrespondants();
        if (!$lot instanceof LotImport || $lot->getId() === null) {
            return [
                'lot_id' => null,
                'lot_importe_le' => null,
                'recettes' => [],
                'depenses' => [],
                'sans_regle' => [],
                'message' => 'Aucun lot Correspondants (DSI) actif trouvé.',
            ];
        }

        $mouvements = $this->correspondantMouvementRepository->listerParLot($lot->getId());
        $catsRec = [];
        $catsDep = [];
        foreach ($mouvements as $m) {
            $cat = trim((string) $m->getCategorie());
            if ($cat === '') {
                continue;
            }
            if ($m->getSens() === SensMontantCompte::RECETTE) {
                $catsRec[$cat] = true;
            } else {
                $catsDep[$cat] = true;
            }
        }

        $recettes = $this->evaluerCategories(array_keys($catsRec), 'recette');
        $depenses = $this->evaluerCategories(array_keys($catsDep), 'depense');
        $sans = [];
        foreach ($recettes as $r) {
            if (!$r['trouve']) {
                $sans[] = ['sens' => 'RECETTE', 'categorie' => $r['categorie']];
            }
        }
        foreach ($depenses as $d) {
            if (!$d['trouve']) {
                $sans[] = ['sens' => 'DEPENSE', 'categorie' => $d['categorie']];
            }
        }

        return [
            'lot_id' => $lot->getId(),
            'lot_importe_le' => $lot->getImporteLe()->format('c'),
            'recettes' => $recettes,
            'depenses' => $depenses,
            'sans_regle' => $sans,
            'message' => null,
        ];
    }

    /**
     * @param list<string> $categories
     *
     * @return list<array{categorie: string, trouve: bool, code: ?string}>
     */
    private function evaluerCategories(array $categories, string $sens): array
    {
        sort($categories);
        $out = [];
        foreach ($categories as $cat) {
            $res = $this->tester(['sens' => $sens, 'categorie' => $cat, 'compte' => '', 'nature' => '']);
            $out[] = [
                'categorie' => $cat,
                'trouve' => (bool) ($res['trouve'] ?? false),
                'code' => isset($res['code']) ? (string) $res['code'] : null,
            ];
        }

        return $out;
    }

    private function dernierLotCorrespondants(): ?LotImport
    {
        /** @var list<LotImport> $candidats */
        $candidats = $this->lotImportRepository->createQueryBuilder('l')
            ->andWhere('l.format = :format')
            ->andWhere('l.statut = :actif')
            ->setParameter('format', FormatImport::F10)
            ->setParameter('actif', StatutLotImport::ACTIF)
            ->orderBy('l.importeLe', 'DESC')
            ->setMaxResults(40)
            ->getQuery()
            ->getResult();

        foreach ($candidats as $lot) {
            $p = $lot->getParametres();
            if (($p['source'] ?? null) === 'srv-correspondants') {
                return $lot;
            }
        }

        return null;
    }

    private function parserDomaine(string $valeur): DomaineFlechage
    {
        $normalise = strtolower(str_replace([' ', '-'], '_', trim($valeur)));
        $domaine = DomaineFlechage::tryFrom($normalise);
        if ($domaine instanceof DomaineFlechage) {
            return $domaine;
        }

        throw new DonneesInvalidesException(
            'Domaine invalide (corresp_recette, corresp_depense, avance, reglement, credit_delegue).',
        );
    }
}
