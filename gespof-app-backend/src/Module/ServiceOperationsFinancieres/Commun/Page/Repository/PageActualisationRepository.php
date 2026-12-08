<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Page\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Page\PageActualisation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<PageActualisation>
 */
class PageActualisationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PageActualisation::class);
    }

    public function enCoursPourPage(string $pageCode, \DateTimeImmutable $debut, \DateTimeImmutable $fin): ?PageActualisation
    {
        /** @var PageActualisation|null $a */
        $a = $this->createQueryBuilder('a')
            ->andWhere('a.pageCode = :code')
            ->andWhere('a.dateDebut = :debut')
            ->andWhere('a.dateFin = :fin')
            ->andWhere('a.etat IN (:etats)')
            ->setParameter('code', $pageCode)
            ->setParameter('debut', $debut)
            ->setParameter('fin', $fin)
            ->setParameter('etats', [
                PageActualisation::ETAT_EN_COURS,
                PageActualisation::ETAT_A_VALIDER,
            ])
            ->orderBy('a.id', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $a;
    }

    /**
     * Supprime les jobs de préchargement terminés sans écart avant $avant : ils n'ont rien écrit,
     * ne servent qu'au suivi d'un utilisateur pendant quelques minutes et s'accumuleraient
     * (une ligne par page et par cycle). Les jobs avec écarts ou en erreur sont gardés.
     */
    public function supprimerAutomatiquesSansEcart(string $auteur, string $message, \DateTimeImmutable $avant): int
    {
        return (int) $this->createQueryBuilder('a')
            ->delete()
            ->andWhere('a.auteur = :auteur')
            ->andWhere('a.etat = :ok')
            ->andWhere('a.message = :message')
            ->andWhere('a.termineLe < :avant')
            ->setParameter('auteur', $auteur)
            ->setParameter('ok', PageActualisation::ETAT_OK)
            ->setParameter('message', $message)
            ->setParameter('avant', $avant)
            ->getQuery()
            ->execute();
    }
}
