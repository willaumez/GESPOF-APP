/**
 * Suivi des traitements SOF longs (actualisation de page, productions RAP / exécution / résumé).
 *
 * Le POST crée un job côté serveur et répond tout de suite (202) ; le travail tourne dans un
 * worker Messenger. Le front interroge ensuite l'état du job à intervalle régulier jusqu'à un
 * état terminal. Quitter la page n'interrompt pas le traitement serveur : seul le suivi s'arrête.
 */

/** Intervalle d'interrogation : assez court pour une barre de progression, sans saturer l'API. */
export const INTERVALLE_SUIVI_JOB_MS = 2_500;

/** Au-delà, on rend la main : le traitement continue côté serveur, l'historique le montrera. */
export const DELAI_MAX_SUIVI_JOB_MS = 45 * 60_000;

/** Nombre d'échecs réseau consécutifs tolérés (redémarrage du serveur de dev, coupure brève…). */
const ECHECS_RESEAU_TOLERES = 4;

/** Forme commune des productions SOF (RAP, exécution des dépenses, résumé). */
export type EtatJobProduction = {
  etat_job: string;
  progression: number;
  message_job?: string | null;
};

export function estProductionTerminee(job: Pick<EtatJobProduction, "etat_job">): boolean {
  return String(job.etat_job).toUpperCase() !== "EN_COURS";
}

export type OptionsSuiviJob<T> = {
  /** Lit l'état courant du job (GET …/{id}). */
  lire: () => Promise<T>;
  estTermine: (job: T) => boolean;
  /** Appelé à chaque lecture réussie (barre de progression, toast…). */
  surProgression?: (job: T) => void;
  intervalleMs?: number;
  delaiMaxMs?: number;
  /** Arrête le suivi (ex. démontage de la page) ; le job serveur continue. */
  signal?: AbortSignal;
};

/** Même détection que pour les requêtes API annulées (AbortError, sans message utilisateur). */
export { estAnnulation } from "@/shared/lib/api";

function erreurAnnulation(): DOMException {
  return new DOMException("Suivi du traitement annulé.", "AbortError");
}

function pause(ms: number, signal?: AbortSignal): Promise<void> {
  return new Promise((resoudre, rejeter) => {
    if (signal?.aborted) {
      rejeter(erreurAnnulation());
      return;
    }
    const minuterie = setTimeout(() => {
      signal?.removeEventListener("abort", surAnnulation);
      resoudre();
    }, ms);
    const surAnnulation = () => {
      clearTimeout(minuterie);
      rejeter(erreurAnnulation());
    };
    signal?.addEventListener("abort", surAnnulation, { once: true });
  });
}

/**
 * Interroge le job jusqu'à un état terminal et le renvoie.
 * Rejette avec une AbortError si `signal` est annulé (à ignorer silencieusement).
 */
export async function suivreJob<T>({
  lire,
  estTermine,
  surProgression,
  intervalleMs = INTERVALLE_SUIVI_JOB_MS,
  delaiMaxMs = DELAI_MAX_SUIVI_JOB_MS,
  signal,
}: OptionsSuiviJob<T>): Promise<T> {
  const debut = Date.now();
  let echecs = 0;

  for (;;) {
    if (signal?.aborted) throw erreurAnnulation();

    let job: T;
    try {
      job = await lire();
      echecs = 0;
    } catch (erreur) {
      if (signal?.aborted) throw erreurAnnulation();
      echecs += 1;
      if (echecs >= ECHECS_RESEAU_TOLERES) throw erreur;
      await pause(intervalleMs, signal);
      continue;
    }

    if (signal?.aborted) throw erreurAnnulation();
    surProgression?.(job);
    if (estTermine(job)) return job;

    if (Date.now() - debut > delaiMaxMs) {
      throw new Error(
        "Le traitement n’est pas terminé : il continue sur le serveur, consultez l’historique.",
      );
    }
    await pause(intervalleMs, signal);
  }
}

/** Libellé de progression pour un toast : « message (42 %) ». */
export function libelleProgression(job: EtatJobProduction, defaut = "Traitement en cours…"): string {
  const message = job.message_job?.trim() || defaut;
  return `${message} (${Math.round(job.progression ?? 0)} %)`;
}
