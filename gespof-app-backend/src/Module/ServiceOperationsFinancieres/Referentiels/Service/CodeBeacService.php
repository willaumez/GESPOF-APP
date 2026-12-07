<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Audit\JournalAuditService;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\CodeBeac;
use App\Module\ServiceOperationsFinancieres\Referentiels\Exception\RubriqueIntrouvableException;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\CodeBeacRepository;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * CRUD codes BEAC (qualification pétrolière).
 */
class CodeBeacService
{
    public function __construct(
        private readonly CodeBeacRepository $repository,
        private readonly EntityManagerInterface $em,
        private readonly JournalAuditService $journalAuditService,
    ) {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function lister(): array
    {
        return array_map(fn (CodeBeac $c): array => $c->serialiser(), $this->repository->listerTous());
    }

    /**
     * @param array<string, mixed> $donnees
     *
     * @return array<string, mixed>
     */
    public function creer(array $donnees): array
    {
        $code = $this->exigerCode($donnees);
        if ($this->repository->find($code) instanceof CodeBeac) {
            throw new DonneesInvalidesException(sprintf('Le code BEAC « %s » existe déjà.', $code));
        }
        $type = $this->exigerType($donnees);
        $libelle = trim((string) ($donnees['libelle'] ?? ''));
        $entite = new CodeBeac($code, $type, $libelle !== '' ? $libelle : null);
        $this->em->persist($entite);
        $this->em->flush();
        $apres = $entite->serialiser();
        $this->journalAuditService->enregistrer('CREER', 'code_beac', $code, null, null, $apres);

        return $apres;
    }

    /**
     * @param array<string, mixed> $donnees
     *
     * @return array<string, mixed>
     */
    public function enregistrer(string $code, array $donnees): array
    {
        $entite = $this->exiger($code);
        $avant = $entite->serialiser();
        if (array_key_exists('type', $donnees)) {
            $entite->setType($this->exigerType($donnees));
        }
        if (array_key_exists('libelle', $donnees)) {
            $lib = trim((string) $donnees['libelle']);
            $entite->setLibelle($lib !== '' ? $lib : null);
        }
        $this->em->flush();
        $apres = $entite->serialiser();
        $this->journalAuditService->enregistrer('MODIFIER', 'code_beac', $code, null, $avant, $apres);

        return $apres;
    }

    public function supprimer(string $code): void
    {
        $entite = $this->exiger($code);
        $avant = $entite->serialiser();
        $this->em->remove($entite);
        $this->em->flush();
        $this->journalAuditService->enregistrer('SUPPRIMER', 'code_beac', $code, null, $avant, null);
    }

    private function exiger(string $code): CodeBeac
    {
        $entite = $this->repository->find(strtoupper(trim($code)));
        if (!$entite instanceof CodeBeac) {
            throw new RubriqueIntrouvableException(sprintf('Code BEAC « %s » introuvable.', $code));
        }

        return $entite;
    }

    /**
     * @param array<string, mixed> $donnees
     */
    private function exigerCode(array $donnees): string
    {
        $code = trim((string) ($donnees['code'] ?? ''));
        if ($code === '') {
            throw new DonneesInvalidesException('Le code BEAC est obligatoire.');
        }

        return $code;
    }

    /**
     * @param array<string, mixed> $donnees
     */
    private function exigerType(array $donnees): string
    {
        $type = trim((string) ($donnees['type'] ?? ''));
        if ($type === '') {
            throw new DonneesInvalidesException('Le type associé est obligatoire.');
        }

        return $type;
    }
}