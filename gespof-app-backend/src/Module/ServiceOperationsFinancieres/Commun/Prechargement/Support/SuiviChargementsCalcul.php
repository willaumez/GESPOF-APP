<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Support;

use App\Module\ServiceOperationsFinancieres\Commun\Oracle\SofPageOracleCatalogue;

/**
 * Règles du suivi des chargements en arrière-plan (outil de développement). Pur : testé par
 * SuiviChargementsCalculTest. Dates : timestamps Unix.
 */
final class SuiviChargementsCalcul
{
    public const EN_ATTENTE = 'EN_ATTENTE';
    public const EN_COURS = 'EN_COURS';
    public const OK = 'OK';
    public const SAUTE = 'SAUTE';
    public const ERREUR = 'ERREUR';
    /** Pris par un worker qui a disparu, ou absent de la file : repris au prochain cycle. */
    public const INTERROMPU = 'INTERROMPU';

    public const WORKER_ACTIF = 'actif';
    public const WORKER_ABSENT = 'absent';
    /** File vide : on ne peut pas savoir si un worker l'écoute. */
    public const WORKER_REPOS = 'repos';

    /** Au-delà, un message pris n'est plus considéré comme en cours. */
    public const DUREE_MAX_SECONDES = 1800;
    /** Un message prêt depuis plus longtemps, sans rien en cours : aucun worker n'écoute la file. */
    public const ATTENTE_SANS_WORKER_SECONDES = 60;
    /** Un chargement terminé reste listé pendant 24 h. */
    public const CONSERVATION_SECONDES = 86400;

    private const LIBELLES = [
        SofPageOracleCatalogue::EXECUTION_DEPENSES => 'Exécution des dépenses',
        SofPageOracleCatalogue::EXECUTION_RAP => 'Restes à payer (RAP)',
        SofPageOracleCatalogue::DEPENSES_ORDONNANCES => 'Règlements des ordonnances',
        SofPageOracleCatalogue::DEPENSES_AVANCES => 'Avances',
        SofPageOracleCatalogue::DEPENSES_CDEL => 'Crédits délégués',
        SofPageOracleCatalogue::DEPENSES_CORRESPONDANTS => 'Correspondants (dépenses)',
        SofPageOracleCatalogue::DEPENSES_PERSONNEL_RCDD => 'Personnel (RCDD)',
        SofPageOracleCatalogue::CUT_MVM => 'Mouvements de fonds',
        'traitement-douanes' => 'Recettes douanières, traitement du mois',
        'traitement-petrole' => 'Recettes pétrolières, traitement du mois',
        'traitement-fiscal' => 'Recettes fiscales, traitement du mois',
        'traitement-tva' => 'Remboursements de TVA',
        'traitement-correspondants' => 'Correspondants, traitement du mois',
        'douanes-lot' => 'Douanes, tous les comptes',
        'douanes-rusid' => 'Douanes, RUSID',
        'petrole-op-beac' => 'Pétrole, OP BEAC',
        'petrole-etat-par-compte' => 'Pétrole, état par compte',
        'petrole-1812-201' => 'Pétrole, compte 1812-201',
        'depenses-etats-liquidation' => 'États de liquidation',
        'sof_pet_traitement_extraire' => 'Extraction, recettes pétrolières',
        'sof_dou_traitement_extraire' => 'Extraction, recettes douanières',
        'sof_fis_traitement_extraire' => 'Extraction, recettes fiscales',
        'sof_tva_traitement_extraire' => 'Extraction, remboursements de TVA',
        'sof_corr_traitement_extraire' => 'Extraction, correspondants',
    ];

    public static function libelle(string $code): string
    {
        return self::LIBELLES[$code] ?? $code;
    }

    /** État d'un message encore dans la file. $perdu : son worker n'existe plus. */
    public static function etatMessage(?int $prisLe, int $maintenant, bool $perdu = false): string
    {
        if ($prisLe === null) {
            return self::EN_ATTENTE;
        }

        return $perdu || $maintenant - $prisLe > self::DUREE_MAX_SECONDES ? self::INTERROMPU : self::EN_COURS;
    }

    /**
     * État d'une page ou d'une lecture préchargée, ou null si elle n'a rien à montrer.
     *
     * @param array{en_file_depuis?: int|null, derniere?: array<string, mixed>|null}|null $unite
     * @param array{pris_le: int|null, perdu?: bool}|null                                             $message message de cette unité encore dans la file
     *
     * @return array{etat: string, depuis: int|null, termine_le: int|null, duree_secondes: int|null, message: string|null}|null
     */
    public static function etatUnite(?array $unite, ?array $message, int $maintenant): ?array
    {
        $derniere = $unite['derniere'] ?? null;
        $enFile = $unite['en_file_depuis'] ?? null;
        if ($enFile !== null) {
            $etat = $message === null ? self::INTERROMPU : self::etatMessage($message['pris_le'], $maintenant, $message['perdu'] ?? false);
            $depuis = $etat === self::EN_COURS ? $message['pris_le'] : $enFile;

            return [
                'etat' => $etat,
                'depuis' => $depuis,
                'termine_le' => null,
                'duree_secondes' => $etat === self::EN_COURS ? max(0, $maintenant - (int) $depuis) : null,
                'message' => $etat === self::INTERROMPU
                    ? 'Aucun worker ne traite plus ce chargement : il repartira à un prochain cycle.'
                    : (isset($derniere['message']) ? sprintf('Précédent : %s', $derniere['message']) : null),
            ];
        }
        $le = $derniere['le'] ?? null;
        if ($derniere === null || $le === null || $maintenant - (int) $le > self::CONSERVATION_SECONDES) {
            return null;
        }

        return [
            'etat' => match ($derniere['statut'] ?? null) {
                'erreur' => self::ERREUR,
                'saute' => self::SAUTE,
                default => self::OK,
            },
            'depuis' => null,
            'termine_le' => (int) $le,
            'duree_secondes' => isset($derniere['duree']) ? (int) $derniere['duree'] : null,
            'message' => isset($derniere['message']) ? (string) $derniere['message'] : null,
        ];
    }

    /**
     * Retire les échecs et interruptions suivis d'un essai plus récent du même chargement.
     *
     * @param list<array<string, mixed>> $elements dates au format ISO, même fuseau
     *
     * @return list<array<string, mixed>>
     */
    public static function sansEchecsRemplaces(array $elements): array
    {
        $cible = static fn (array $e): string => implode('|', [$e['type'], $e['code'], $e['debut'], $e['fin']]);
        $moment = static fn (array $e): string => (string) ($e['termine_le'] ?? $e['depuis']);
        $dernier = [];
        foreach ($elements as $e) {
            $dernier[$cible($e)] = max($dernier[$cible($e)] ?? '', $moment($e));
        }

        return array_values(array_filter($elements, static fn (array $e): bool => !\in_array($e['etat'], [self::ERREUR, self::INTERROMPU], true)
            || $moment($e) === $dernier[$cible($e)]));
    }

    /**
     * Signale l'arrêt demandé des chargements en cours, et retire de la liste ceux qui étaient finis
     * quand l'historique a été vidé.
     *
     * @param list<array<string, mixed>> $elements  dates au format ISO, même fuseau
     * @param string|null                $annuleLe  dernière demande « Tout annuler »
     * @param string|null                $effaceLe  dernier « Vider l'historique »
     *
     * @return list<array<string, mixed>>
     */
    public static function apresAnnulation(array $elements, ?string $annuleLe, ?string $effaceLe): array
    {
        $gardes = [];
        foreach ($elements as $e) {
            $actif = \in_array($e['etat'], [self::EN_ATTENTE, self::EN_COURS], true);
            if (!$actif && $effaceLe !== null && (string) ($e['termine_le'] ?? $e['depuis']) <= $effaceLe) {
                continue;
            }
            if ($e['etat'] === self::EN_COURS && $e['type'] !== 'production' && $annuleLe !== null && (string) $e['depuis'] <= $annuleLe) {
                $e['message'] = 'Annulation demandée : arrêt à la fin de la lecture Oracle en cours.';
            }
            $gardes[] = $e;
        }

        return $gardes;
    }

    /**
     * Une page n'est copiée que si sa période est ouverte : sans période ouverte, une ancienne
     * erreur n'aura pas de nouvel essai, et n'est donc plus à traiter.
     *
     * @param array{etat: string, depuis: int|null, termine_le: int|null, duree_secondes: int|null, message: string|null} $etat
     *
     * @return array{etat: string, depuis: int|null, termine_le: int|null, duree_secondes: int|null, message: string|null}
     */
    public static function erreurSansSuite(array $etat, bool $periodeOuverte): array
    {
        if ($etat['etat'] !== self::ERREUR || $periodeOuverte) {
            return $etat;
        }

        return ['etat' => self::SAUTE, 'message' => sprintf('Mois non ouvert, pas de nouvel essai. Dernier échec : %s', $etat['message'])] + $etat;
    }

    /**
     * Compte d'une file et présence probable d'un worker.
     *
     * @param list<array{disponible_le: int, pris_le: int|null, perdu?: bool}> $messages
     *
     * @return array{en_attente: int, en_cours: int, differes: int, plus_ancien: int|null, worker: string}
     */
    public static function resumeFile(array $messages, int $maintenant): array
    {
        $enAttente = $enCours = $differes = 0;
        $plusAncien = null;
        foreach ($messages as $m) {
            if (self::etatMessage($m['pris_le'], $maintenant, $m['perdu'] ?? false) === self::EN_COURS) {
                ++$enCours;
            } elseif ($m['pris_le'] === null && $m['disponible_le'] > $maintenant) {
                ++$differes;
            } elseif ($m['pris_le'] === null) {
                ++$enAttente;
                $plusAncien = min($plusAncien ?? $m['disponible_le'], $m['disponible_le']);
            }
        }

        return [
            'en_attente' => $enAttente,
            'en_cours' => $enCours,
            'differes' => $differes,
            'plus_ancien' => $plusAncien,
            'worker' => match (true) {
                $enCours > 0 => self::WORKER_ACTIF,
                $plusAncien !== null && $maintenant - $plusAncien > self::ATTENTE_SANS_WORKER_SECONDES => self::WORKER_ABSENT,
                default => self::WORKER_REPOS,
            },
        ];
    }
}
