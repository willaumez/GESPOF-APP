import { API_CONFIG } from "@/shared/config/app";
import {
  lireDateDebutHeader,
  lireDateFinHeader,
  lirePeriodeActiveHeader,
} from "@/portails/Sof/lib/periode-active";
import { lireJeton } from "./auth-stockage";

/**
 * En-têtes SOF explicites (période AAAA-MM, plage AAAA-MM-JJ). Les hooks TanStack Query les
 * passent depuis leur clé de requête : la requête porte ainsi exactement la période de sa clé
 * (sinon : valeurs mémorisées dans le localStorage par PeriodeContext).
 */
export type ContexteSof = {
  periode?: string | null;
  debut?: string | null;
  fin?: string | null;
};

function appliquerEnTetesSof(
  headers: Record<string, string>,
  chemin: string,
  contexte?: ContexteSof,
): void {
  if (!chemin.startsWith("/api/v1/sof/")) return;
  const periodeSof = contexte ? contexte.periode : lirePeriodeActiveHeader();
  const debut = contexte ? contexte.debut : lireDateDebutHeader();
  const fin = contexte ? contexte.fin : lireDateFinHeader();
  if (periodeSof) headers["X-SOF-Periode"] = periodeSof;
  if (debut) headers["X-SOF-Date-Debut"] = debut;
  if (fin) headers["X-SOF-Date-Fin"] = fin;
}

export type OptionsRequete = {
  method?: string;
  body?: string;
  jeton?: string | null;
  /** Délai max ; par défaut TIMEOUT_LECTURE (30 s) pour un GET, TIMEOUT (120 s) sinon. */
  timeoutMs?: number;
  /**
   * Annulation externe (TanStack Query, démontage de page, changement de période). Une
   * annulation volontaire rejette avec l'AbortError d'origine : à ignorer, pas de message.
   */
  signal?: AbortSignal;
  /** En-têtes SOF à envoyer à la place de ceux du localStorage (voir ContexteSof). */
  contexteSof?: ContexteSof;
};

/** Options passées par les hooks TanStack Query aux fonctions de lecture des fichiers api/. */
export type OptionsLecture = Pick<OptionsRequete, "signal" | "contexteSof">;

export class ErreurApi extends Error {
  status: number;
  /** Corps JSON de la réponse d'erreur (ex. `erreurs` par champ de formulaire), s'il existe. */
  corps?: Record<string, unknown>;

  constructor(status: number, message: string, corps?: Record<string, unknown>) {
    super(message);
    this.name = "ErreurApi";
    this.status = status;
    this.corps = corps;
  }
}

/**
 * Émis quand le backend rejette le jeton de session (401 alors qu'un jeton
 * était envoyé) : AuthProvider écoute cet événement pour fermer la session,
 * ce qui laisse les routes protégées rediriger vers la connexion.
 */
export const EVENEMENT_SESSION_EXPIREE = "gespof:session-expiree";

export const MESSAGE_SESSION_EXPIREE =
  "Cette session n'est plus active. Vous avez été connecté sur un autre appareil ou navigateur, ou elle a expiré.";

export const MESSAGE_SERVEUR_INACCESSIBLE =
  "Serveur inaccessible. Vérifiez votre connexion ou réessayez plus tard.";

export const MESSAGE_ERREUR_SERVEUR =
  "Le serveur rencontre une erreur. Réessayez dans un instant.";

/** Message lisible à partir d'un code HTTP et d'un éventuel libellé API. */
export function messageErreurHttp(
  status: number,
  messageApi?: string | null,
): string {
  const api =
    typeof messageApi === "string" && messageApi.trim() !== ""
      ? messageApi.trim()
      : null;

  // Ne pas exposer les messages techniques du type « Internal Server Error ».
  const apiUtilisable =
    api &&
    !/^internal server error$/i.test(api) &&
    !/^erreur http\b/i.test(api) &&
    !/^http\s*\d{3}/i.test(api)
      ? api
      : null;

  if (status === 401) {
    return apiUtilisable ?? "Identifiants incorrects.";
  }
  if (status === 403) {
    return "Vous n'avez pas les droits nécessaires pour cette action.";
  }
  if (status === 404) {
    return apiUtilisable ?? "Ressource introuvable.";
  }
  if (status === 408 || status === 504) {
    return apiUtilisable ?? "La requête a expiré. Réessayez dans un instant.";
  }
  if (status === 502 || status === 503) {
    return MESSAGE_SERVEUR_INACCESSIBLE;
  }
  if (status >= 500) {
    return MESSAGE_ERREUR_SERVEUR;
  }
  return apiUtilisable ?? MESSAGE_SERVEUR_INACCESSIBLE;
}

/** Vrai pour une annulation volontaire (signal externe) : ne rien afficher à l'utilisateur. */
export function estAnnulation(erreur: unknown): boolean {
  return erreur instanceof DOMException && erreur.name === "AbortError";
}

function lireMessageCorps(corps: Record<string, unknown>): string | null {
  const m = corps.message ?? corps.error ?? corps.detail;
  return typeof m === "string" ? m : null;
}

/**
 * Signal combiné « annulation externe OU délai dépassé » — équivalent de
 * AbortSignal.any([externe, AbortSignal.timeout(delai)]), écrit à la main pour fonctionner sur
 * tous les navigateurs, et pour savoir lequel des deux a déclenché l'arrêt.
 */
function signalCombine(externe: AbortSignal | undefined, delaiMs: number) {
  const controleur = new AbortController();
  let delaiDepasse = false;
  const minuterie = setTimeout(() => {
    delaiDepasse = true;
    controleur.abort();
  }, delaiMs);
  const surAnnulationExterne = () => controleur.abort();
  if (externe?.aborted) {
    controleur.abort();
  } else {
    externe?.addEventListener("abort", surAnnulationExterne, { once: true });
  }

  return {
    signal: controleur.signal,
    delaiDepasse: () => delaiDepasse,
    liberer: () => {
      clearTimeout(minuterie);
      externe?.removeEventListener("abort", surAnnulationExterne);
    },
  };
}

type Lecteur<T> = (reponse: Response) => Promise<T>;

/**
 * Socle commun : en-têtes (jeton, SOF), délai + annulation, erreurs HTTP → ErreurApi,
 * session expirée (401 avec le jeton de session) → événement global.
 */
async function executer<T>(
  chemin: string,
  init: RequestInit & { headers: Record<string, string> },
  options: {
    jeton: string | null | undefined;
    jetonExplicite: boolean;
    delaiMs: number;
    signal?: AbortSignal;
    contexteSof?: ContexteSof;
    messageDelai: string;
    message404?: string;
  },
  lire: Lecteur<T>,
): Promise<T> {
  if (options.jeton) init.headers["Authorization"] = `Bearer ${options.jeton}`;
  appliquerEnTetesSof(init.headers, chemin, options.contexteSof);

  if (options.signal?.aborted) {
    throw new DOMException("Requête annulée.", "AbortError");
  }
  const combine = signalCombine(options.signal, options.delaiMs);

  try {
    const reponse = await fetch(`${API_CONFIG.BASE_URL}${chemin}`, {
      ...init,
      signal: combine.signal,
    });

    if (!reponse.ok) {
      // 401 avec le jeton de session (et non un jeton explicite comme au
      // login) : le backend ne reconnaît plus la session, on la ferme.
      if (reponse.status === 401 && !!options.jeton && !options.jetonExplicite) {
        window.dispatchEvent(new Event(EVENEMENT_SESSION_EXPIREE));
        throw new ErreurApi(reponse.status, MESSAGE_SESSION_EXPIREE);
      }

      const corps = (await reponse.json().catch(() => ({}))) as Record<string, unknown>;
      const messageApi = lireMessageCorps(corps);
      throw new ErreurApi(
        reponse.status,
        reponse.status === 404 && options.message404
          ? (messageApi ?? options.message404)
          : messageErreurHttp(reponse.status, messageApi),
        corps,
      );
    }

    return await lire(reponse);
  } catch (erreur) {
    if (erreur instanceof ErreurApi) {
      throw erreur;
    }
    if (combine.signal.aborted) {
      if (combine.delaiDepasse()) {
        throw new ErreurApi(408, options.messageDelai);
      }
      // Annulation volontaire : on rejette avec une AbortError, sans message utilisateur.
      throw new DOMException("Requête annulée.", "AbortError");
    }
    // fetch échoué (réseau coupé, CORS, serveur down…)
    throw new ErreurApi(0, MESSAGE_SERVEUR_INACCESSIBLE);
  } finally {
    combine.liberer();
  }
}

export async function requeteApi<T>(chemin: string, options: OptionsRequete = {}): Promise<T> {
  const { method = "GET", body, timeoutMs, signal, contexteSof } = options;
  const jetonExplicite = "jeton" in options;

  return executer<T>(
    chemin,
    { method, body, headers: { "Content-Type": "application/json" } },
    {
      jeton: jetonExplicite ? options.jeton : lireJeton(),
      jetonExplicite,
      delaiMs:
        timeoutMs ??
        (method.toUpperCase() === "GET" ? API_CONFIG.TIMEOUT_LECTURE : API_CONFIG.TIMEOUT),
      signal,
      contexteSof,
      messageDelai:
        "La requête a expiré (délai dépassé). Réessayez, réduisez la plage de dates, ou rechargez plus tard.",
    },
    async (reponse) => {
      if (reponse.status === 204) return undefined as T;
      return (await reponse.json()) as T;
    },
  );
}

/**
 * Envoi d'un formulaire multipart déjà construit (fichier et champs), avec le jeton de session et
 * les en-têtes de période SOF ; réponse JSON.
 */
export async function envoyerFormulaireApi<T>(
  chemin: string,
  formulaire: FormData,
  options: Pick<OptionsRequete, "timeoutMs" | "signal" | "contexteSof"> = {},
): Promise<T> {
  return executer<T>(
    chemin,
    { method: "POST", body: formulaire, headers: {} },
    {
      jeton: lireJeton(),
      jetonExplicite: false,
      delaiMs: options.timeoutMs ?? API_CONFIG.TIMEOUT,
      signal: options.signal,
      contexteSof: options.contexteSof,
      messageDelai: "L'envoi du fichier a expiré. Réessayez dans un instant.",
    },
    async (reponse) => (await reponse.json()) as T,
  );
}

/** Envoi multipart (ex. photo de profil, champ `fichier` + fichiers annexes). */
export async function envoyerFichier<T>(
  chemin: string,
  fichier: File,
  options: Pick<OptionsRequete, "jeton" | "timeoutMs" | "signal"> & {
    nomChamp?: string;
    /** Fichiers supplémentaires (ex. `bandeau` pour le cover profil). */
    annexes?: Record<string, File>;
  } = {},
): Promise<T> {
  const formData = new FormData();
  formData.append(options.nomChamp ?? "fichier", fichier);
  if (options.annexes) {
    for (const [nom, annexe] of Object.entries(options.annexes)) {
      formData.append(nom, annexe);
    }
  }
  const jetonExplicite = "jeton" in options;

  return executer<T>(
    chemin,
    { method: "POST", body: formData, headers: {} },
    {
      jeton: jetonExplicite ? options.jeton : lireJeton(),
      jetonExplicite,
      delaiMs: options.timeoutMs ?? API_CONFIG.TIMEOUT,
      signal: options.signal,
      messageDelai: "La requête a expiré. Réessayez dans un instant.",
    },
    async (reponse) => {
      if (reponse.status === 204) return undefined as T;
      return (await reponse.json()) as T;
    },
  );
}

export async function requeteApiBlob(
  chemin: string,
  options: Pick<OptionsRequete, "timeoutMs" | "signal"> = {},
): Promise<Blob> {
  return executer<Blob>(
    chemin,
    { headers: {} },
    {
      jeton: lireJeton(),
      // Comportement historique : tout 401 avec un jeton ferme la session.
      jetonExplicite: false,
      delaiMs: options.timeoutMs ?? API_CONFIG.TIMEOUT,
      signal: options.signal,
      messageDelai: "La génération Excel a expiré. Réessayez dans un instant.",
      message404: "Le fichier Excel est introuvable sur le serveur.",
    },
    (reponse) => reponse.blob(),
  );
}
