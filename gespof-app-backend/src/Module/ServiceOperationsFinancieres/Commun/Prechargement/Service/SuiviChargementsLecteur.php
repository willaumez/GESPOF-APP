<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Oracle\AnnulationChargements;
use App\Module\ServiceOperationsFinancieres\Commun\Page\Service\SynchronisationAutomatiquePageService;
use App\Module\ServiceOperationsFinancieres\Commun\Periode\Repository\PeriodeRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Support\EtatPrechargement;
use App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Support\OrdrePrechargement;
use App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Support\SuiviChargementsCalcul as Calcul;
use App\Module\ServiceOperationsFinancieres\Commun\TraitementDiffere\TraitementDiffereService;
use App\Module\ServiceOperationsFinancieres\Enum\StatutPeriode;
use App\Module\ServiceOperationsFinancieres\Message\ExecuterTraitementDiffereMessage;
use App\Module\ServiceOperationsFinancieres\Message\PrechargerLectureOracleMessage;
use App\Module\ServiceOperationsFinancieres\Message\SynchroniserPageSofMessage;
use App\Shared\Config\AppConfig;
use Doctrine\DBAL\Connection;
use Symfony\Component\Clock\ClockInterface;

/**
 * Suivi des chargements en arrière-plan (outil de développement) : cycle de préchargement, files
 * Messenger, et état de chaque chargement. Lecture seule : rien n'est lancé ni modifié, et Oracle
 * n'est pas sollicité.
 */
final class SuiviChargementsLecteur
{
    private const TRAVAUX_MAX = 30;

    public function __construct(
        private readonly PrechargementSofService $prechargement,
        private readonly TraitementDiffereService $traitements,
        private readonly PeriodeRepository $periodes,
        private readonly FilesChargements $files,
        private readonly AnnulationChargements $annulation,
        private readonly Connection $connexion,
        private readonly ClockInterface $horloge,
        private readonly AppConfig $config,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function lire(): array
    {
        $maintenant = $this->horloge->now()->getTimestamp();
        $etat = $this->prechargement->etat();
        $messages = $this->files->lister();

        $files = [];
        foreach (FilesChargements::LIBELLES as $code => $libelle) {
            $resume = Calcul::resumeFile(array_values(array_filter($messages, static fn (array $m): bool => $m['file'] === $code)), $maintenant);
            $files[] = ['code' => $code, 'libelle' => $libelle, ...$resume, 'plus_ancien' => self::iso($resume['plus_ancien'])];
        }

        $chaine = $etat['chaine'];

        return [
            'maintenant' => self::iso($maintenant),
            'cycle' => [
                'actif' => ($chaine['statut'] ?? null) === 'active',
                'motif' => $chaine['motif'] ?? null,
                'dernier' => self::iso($chaine['dernier_cycle'] ?? null),
                'prochain' => self::iso($chaine['prochain'] ?? null),
                'intervalle_secondes' => $this->config->prechargementIntervalleSecondes(),
                'sessions' => $etat['sessions'],
            ],
            'files' => $files,
            'elements' => Calcul::apresAnnulation(Calcul::sansEchecsRemplaces([
                ...$this->unites($etat['unites'], $messages, $maintenant),
                ...$this->traitementsDifferes($messages, $maintenant),
                ...$this->travauxEnregistres($maintenant),
            ]), self::iso($this->annulation->demandeeLe()), self::iso($this->annulation->historiqueEffaceLe())),
        ];
    }

    /**
     * Pages copiées dans PostgreSQL et lectures Oracle du préchargement.
     *
     * @param list<array<string, mixed>>                                                             $unites
     * @param list<array{id: int, file: string, contenu: object|null, disponible_le: int, pris_le: int|null, perdu: bool}> $messages
     *
     * @return list<array<string, mixed>>
     */
    private function unites(array $unites, array $messages, int $maintenant): array
    {
        $parUnite = [];
        foreach ($messages as $m) {
            $c = $m['contenu'];
            $cle = match (true) {
                $c instanceof SynchroniserPageSofMessage => EtatPrechargement::cleUnite('page', $c->pageCode, $c->debut, $c->fin),
                $c instanceof PrechargerLectureOracleMessage => EtatPrechargement::cleUnite(OrdrePrechargement::typeCible($c->cible), $c->cible, $c->debut, $c->fin),
                default => null,
            };
            if ($cle !== null) {
                $parUnite[$cle] = $m;
            }
        }

        $elements = [];
        foreach ($unites as $u) {
            $cle = EtatPrechargement::cleUnite($u['type'], $u['code'], $u['debut'], $u['fin']);
            $etat = Calcul::etatUnite($u['unite'], $parUnite[$cle] ?? null, $maintenant);
            if ($etat !== null) {
                if ($u['type'] === 'page' && $etat['etat'] === Calcul::ERREUR) {
                    $etat = Calcul::erreurSansSuite($etat, $this->periodeOuverte($u['fin']));
                }
                $elements[] = $this->element($cle, $u['type'], $u['code'], Calcul::libelle($u['code']), $u['debut'], $u['fin'], $etat);
            }
        }

        return $elements;
    }

    /** La période d'une plage est le mois de sa date de fin. */
    private function periodeOuverte(string $fin): bool
    {
        return $this->periodes->trouver((int) substr($fin, 0, 4), (int) substr($fin, 5, 2))?->getStatut() === StatutPeriode::OUVERTE;
    }

    /**
     * Extractions et imports Oracle lancés depuis une page (derniers traitements connus du cache).
     *
     * @param list<array{id: int, file: string, contenu: object|null, disponible_le: int, pris_le: int|null, perdu: bool}> $messages
     *
     * @return list<array<string, mixed>>
     */
    private function traitementsDifferes(array $messages, int $maintenant): array
    {
        $ids = $this->traitements->recents();
        foreach ($messages as $m) {
            if ($m['contenu'] instanceof ExecuterTraitementDiffereMessage) {
                $ids[] = $m['contenu']->traitementId;
            }
        }

        $elements = [];
        foreach (array_unique($ids) as $id) {
            $t = $this->traitements->resume($id);
            if ($t === null) {
                continue;
            }
            $etat = $t['etat'];
            $depuis = strtotime((string) ($t['debut_le'] ?? $t['cree_le']));
            if ($etat === Calcul::EN_COURS && $maintenant - $depuis > Calcul::DUREE_MAX_SECONDES) {
                $etat = Calcul::INTERROMPU;
            }
            $elements[] = $this->element('traitement.'.$id, 'traitement', $t['route'], Calcul::libelle($t['route']), $t['debut'], $t['fin'], [
                'etat' => $etat,
                'depuis' => $t['fin_le'] === null ? $depuis : null,
                'termine_le' => $t['fin_le'] !== null ? strtotime($t['fin_le']) : null,
                'duree_secondes' => $etat === Calcul::INTERROMPU ? null : $t['duree_secondes'],
                'message' => $etat === Calcul::INTERROMPU ? 'Le worker s’est arrêté avant la fin (voir var/log/dev.log). Relancez depuis la page : cette ligne disparaîtra.' : $t['message'],
            ]);
        }

        return $elements;
    }

    /**
     * Actualisations manuelles et productions des dernières 24 h (tables existantes).
     *
     * @return list<array<string, mixed>>
     */
    private function travauxEnregistres(int $maintenant): array
    {
        $lignes = $this->connexion->fetchAllAssociative(
            "SELECT * FROM (
                SELECT 'actualisation' AS type, id, page_code AS code, date_debut AS debut, date_fin AS fin, etat, message, progression, cree_le, termine_le
                FROM sof_page_actualisation WHERE auteur IS DISTINCT FROM :automatique
                UNION ALL
                SELECT 'production', id, 'RAP ' || lower(type), date_debut, date_fin, etat_job, message_job, progression, cree_le, NULL FROM sof_rap_production
                UNION ALL
                SELECT 'production', id, 'Exécution des dépenses', date_debut, date_valeur, etat_job, message_job, progression, produit_le, NULL FROM sof_exec_depenses_production
                UNION ALL
                SELECT 'production', id, 'Résumé de l''exécution', NULL, date_valeur, etat_job, message_job, progression, produit_le, NULL FROM sof_resume_execution_production
             ) t WHERE cree_le >= :depuis ORDER BY cree_le DESC LIMIT ".self::TRAVAUX_MAX,
            [
                'automatique' => SynchronisationAutomatiquePageService::AUTEUR,
                'depuis' => date('Y-m-d H:i:s', $maintenant - Calcul::CONSERVATION_SECONDES),
            ],
        );

        return array_map(function (array $l) use ($maintenant): array {
            $cree = strtotime((string) $l['cree_le']);
            $fin = $l['termine_le'] !== null ? strtotime((string) $l['termine_le']) : null;
            $etat = match ((string) $l['etat']) {
                'EN_COURS' => $maintenant - $cree > 2 * Calcul::DUREE_MAX_SECONDES ? Calcul::INTERROMPU : Calcul::EN_COURS,
                'ERREUR' => Calcul::ERREUR,
                default => Calcul::OK,
            };
            $enCours = $etat === Calcul::EN_COURS;

            return $this->element(
                sprintf('%s.%s.%d', $l['type'], $l['code'], $l['id']),
                (string) $l['type'],
                (string) $l['code'],
                Calcul::libelle((string) $l['code']),
                $l['debut'] !== null ? (string) $l['debut'] : null,
                $l['fin'] !== null ? (string) $l['fin'] : null,
                [
                    'etat' => $etat,
                    'depuis' => $enCours || $etat === Calcul::INTERROMPU ? $cree : null,
                    'termine_le' => $enCours || $etat === Calcul::INTERROMPU ? null : ($fin ?? $cree),
                    'duree_secondes' => $enCours ? $maintenant - $cree : ($fin !== null ? $fin - $cree : null),
                    'message' => $l['message'] !== null ? (string) $l['message'] : null,
                ],
                $enCours ? (int) $l['progression'] : null,
            );
        }, $lignes);
    }

    /**
     * @param array{etat: string, depuis: int|null, termine_le: int|null, duree_secondes: int|null, message: string|null} $etat
     *
     * @return array<string, mixed>
     */
    private function element(string $id, string $type, string $code, string $libelle, ?string $debut, ?string $fin, array $etat, ?int $progression = null): array
    {
        return [
            'id' => $id,
            'type' => $type,
            'code' => $code,
            'libelle' => $libelle,
            'debut' => $debut,
            'fin' => $fin,
            'etat' => $etat['etat'],
            'depuis' => self::iso($etat['depuis']),
            'termine_le' => self::iso($etat['termine_le']),
            'duree_secondes' => $etat['duree_secondes'],
            'progression' => $progression,
            'message' => $etat['message'] !== null ? mb_strimwidth($etat['message'], 0, 500, '…') : null,
        ];
    }

    private static function iso(?int $timestamp): ?string
    {
        return $timestamp !== null ? date(\DATE_ATOM, $timestamp) : null;
    }
}
