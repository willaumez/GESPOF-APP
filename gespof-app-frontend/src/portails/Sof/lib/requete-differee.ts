import { envoyerFormulaireApi, ErreurApi, messageErreurHttp, requeteApi, type ContexteSof } from "@/shared/lib/api";
import { suivreJob } from "@/portails/Sof/lib/suivi-job";

/**
 * Appels SOF longs (imports et extractions Oracle, jusqu'à 2–3 min) exécutés en différé.
 *
 * L'endpoint d'origine est inchangé : au lieu de l'appeler directement (requête HTTP bloquée
 * plusieurs minutes), on demande au back de le rejouer dans un worker Messenger, puis on suit
 * le traitement jusqu'à récupérer **exactement la même réponse JSON** (ou la même erreur).
 * Les en-têtes de période SOF sont transmis automatiquement par requeteApi.
 */
const ENDPOINT = "/api/v1/sof/traitements-differes";

export type TraitementDiffere = {
  id: string;
  route: string;
  etat: "EN_ATTENTE" | "EN_COURS" | "OK" | "ERREUR";
  message: string | null;
  cree_le: string;
  debut_le: string | null;
  fin_le: string | null;
  duree_secondes: number | null;
  statut_http: number | null;
  reponse: unknown;
};

export type OptionsRequeteDifferee = {
  method?: "GET" | "POST";
  /** Corps JSON (chaîne), comme pour requeteApi. */
  body?: string;
  /** Arrête le suivi (le traitement continue côté serveur). */
  signal?: AbortSignal;
  surProgression?: (traitement: TraitementDiffere) => void;
  /** Période du traitement, à la place de celle du localStorage (voir enTetesSof). */
  contexteSof?: ContexteSof;
};

export function estTraitementTermine(t: Pick<TraitementDiffere, "etat">): boolean {
  return t.etat === "OK" || t.etat === "ERREUR";
}

function messageDeLaReponse(reponse: unknown): string | null {
  if (reponse === null || typeof reponse !== "object") return null;
  const corps = reponse as Record<string, unknown>;
  const m = corps.message ?? corps.error ?? corps.detail;
  return typeof m === "string" ? m : null;
}

/** Même contrat que requeteApi : résout avec le JSON de l'endpoint, rejette avec une ErreurApi. */
export async function requeteApiDifferee<T>(
  chemin: string,
  options: OptionsRequeteDifferee = {},
): Promise<T> {
  const cree = await requeteApi<TraitementDiffere>(ENDPOINT, {
    method: "POST",
    body: JSON.stringify({
      methode: options.method ?? "GET",
      chemin,
      corps: options.body ?? null,
    }),
    ...(options.contexteSof ? { contexteSof: options.contexteSof } : {}),
  });
  return attendreReponse<T>(cree, options);
}

/**
 * Import de fichier hors de la requête HTTP : le formulaire d'origine (champ « fichier » et autres
 * champs) est déposé, un worker rejoue l'import, et on suit l'avancement (lignes lues) jusqu'à la
 * même réponse JSON que l'endpoint d'origine. L'URL de l'import ne change pas.
 */
export async function envoyerFormulaireDiffere<T>(
  chemin: string,
  formulaire: FormData,
  options: Pick<OptionsRequeteDifferee, "signal" | "surProgression" | "contexteSof"> = {},
): Promise<T> {
  const depot = new FormData();
  depot.append("methode", "POST");
  depot.append("chemin", chemin);
  formulaire.forEach((valeur, nom) => depot.append(nom, valeur));
  const cree = await envoyerFormulaireApi<TraitementDiffere>(ENDPOINT, depot, {
    signal: options.signal,
    ...(options.contexteSof ? { contexteSof: options.contexteSof } : {}),
  });

  return attendreReponse<T>(cree, options);
}

/** Suit un traitement créé jusqu'à la fin : la réponse d'origine, ou la même erreur. */
async function attendreReponse<T>(
  cree: TraitementDiffere,
  options: Pick<OptionsRequeteDifferee, "signal" | "surProgression">,
): Promise<T> {
  options.surProgression?.(cree);

  const fin = estTraitementTermine(cree)
    ? cree
    : await suivreJob({
        lire: () => requeteApi<TraitementDiffere>(`${ENDPOINT}/${encodeURIComponent(cree.id)}`),
        estTermine: estTraitementTermine,
        surProgression: options.surProgression,
        signal: options.signal,
      });

  const statut = fin.statut_http;
  if (fin.etat === "OK" && statut !== null && statut >= 200 && statut < 300) {
    return fin.reponse as T;
  }
  if (statut === null) {
    // Aucun worker disponible ou traitement interrompu : message explicite du serveur.
    throw new ErreurApi(503, fin.message ?? "Traitement interrompu. Relancez l'opération.");
  }
  throw new ErreurApi(statut, messageErreurHttp(statut, messageDeLaReponse(fin.reponse) ?? fin.message));
}
