<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Oracle\AnnulationChargements;
use App\Module\ServiceOperationsFinancieres\Commun\Page\Repository\PageActualisationRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Support\EtatPrechargement;
use App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Support\OrdrePrechargement;
use App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Support\SuiviChargementsCalcul as Calcul;
use App\Module\ServiceOperationsFinancieres\Commun\TraitementDiffere\TraitementDiffereService;
use App\Module\ServiceOperationsFinancieres\Entite\Page\PageActualisation;
use App\Module\ServiceOperationsFinancieres\Message\ActualiserPageMessage;
use App\Module\ServiceOperationsFinancieres\Message\CyclePrechargementSofMessage;
use App\Module\ServiceOperationsFinancieres\Message\ExecuterTraitementDiffereMessage;
use App\Module\ServiceOperationsFinancieres\Message\PrechargerLectureOracleMessage;
use App\Module\ServiceOperationsFinancieres\Message\RelireOraclePageMessage;
use App\Module\ServiceOperationsFinancieres\Message\SynchroniserPageSofMessage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * « Tout annuler » du suivi de développement : retire des files les chargements en attente et
 * demande l'arrêt de ceux en cours. Ne touche ni aux données enregistrées, ni aux productions
 * (RAP, exécution, résumé), ni au prochain cycle automatique.
 */
final class AnnulateurChargements
{
    private const MESSAGE = 'Chargement annulé.';

    public function __construct(
        private readonly FilesChargements $files,
        private readonly EtatPrechargement $etat,
        private readonly PrechargementSofService $prechargement,
        private readonly TraitementDiffereService $traitements,
        private readonly PageActualisationRepository $actualisations,
        private readonly EntityManagerInterface $em,
        private readonly AnnulationChargements $annulation,
        private readonly ClockInterface $horloge,
    ) {
    }

    public function toutAnnuler(): void
    {
        // D'abord : un message pris pendant le parcours s'arrête à sa première vérification.
        $this->annulation->demander();
        $this->nettoyer(enAttente: true);
    }

    /**
     * Vide la liste des chargements terminés, et retire des files ceux dont le worker a disparu :
     * Messenger les relivrerait plus tard. Ce qui attend ou tourne n'est pas touché.
     */
    public function viderHistorique(): void
    {
        $this->nettoyer(enAttente: false);
    }

    private function nettoyer(bool $enAttente): void
    {
        $maintenant = $this->horloge->now()->getTimestamp();

        $enCours = [];
        foreach ($this->files->lister() as $m) {
            if (!$this->annulable($m['contenu'])) {
                continue;
            }
            if (!$enAttente && $m['pris_le'] === null) {
                $enCours[] = $this->cleUnite($m['contenu']);
                continue;
            }
            // Pris par un worker disparu : à retirer aussi, sinon Messenger le relivrerait plus tard.
            if (Calcul::etatMessage($m['pris_le'], $maintenant, $m['perdu']) === Calcul::EN_COURS
                || !$this->files->retirer($m['id'], $m['pris_le'] !== null)) {
                $enCours[] = $this->cleUnite($m['contenu']);
                continue;
            }
            $this->marquerAnnule($m['contenu']);
        }

        // Unités dites « en file » sans message : restes d'un worker disparu.
        foreach ($this->prechargement->etat()['unites'] as $u) {
            $cle = EtatPrechargement::cleUnite($u['type'], $u['code'], $u['debut'], $u['fin']);
            if (($u['unite']['en_file_depuis'] ?? null) !== null && !\in_array($cle, $enCours, true)) {
                $this->etat->retirerDeLaFile($cle);
            }
        }
        $this->em->flush();
        $this->annulation->effacerHistorique();
    }

    private function annulable(?object $m): bool
    {
        return match (true) {
            // Le cycle automatique différé entretient la chaîne : il reste programmé.
            $m instanceof CyclePrechargementSofMessage => $m->declencheur !== CyclePrechargementSofMessage::CYCLE,
            $m instanceof SynchroniserPageSofMessage,
            $m instanceof PrechargerLectureOracleMessage,
            $m instanceof ExecuterTraitementDiffereMessage,
            $m instanceof ActualiserPageMessage,
            $m instanceof RelireOraclePageMessage => true,
            default => false,
        };
    }

    private function cleUnite(?object $m): ?string
    {
        return match (true) {
            $m instanceof SynchroniserPageSofMessage => EtatPrechargement::cleUnite(OrdrePrechargement::PAGE, $m->pageCode, $m->debut, $m->fin),
            $m instanceof PrechargerLectureOracleMessage => EtatPrechargement::cleUnite(OrdrePrechargement::typeCible($m->cible), $m->cible, $m->debut, $m->fin),
            default => null,
        };
    }

    private function marquerAnnule(?object $m): void
    {
        if ($m instanceof ExecuterTraitementDiffereMessage) {
            $this->traitements->annuler($m->traitementId);
        } elseif ($m instanceof ActualiserPageMessage || $m instanceof RelireOraclePageMessage) {
            $job = $this->actualisations->find($m->actualisationId);
            if ($job instanceof PageActualisation && $job->getEtat() === PageActualisation::ETAT_EN_COURS) {
                $job->echouer(self::MESSAGE);
            }
        }
    }
}
