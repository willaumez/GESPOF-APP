import type { ContexteSof } from "@/shared/lib/api";
import { formatPeriodeActiveHeader } from "@/portails/Sof/lib/periode-active";

/**
 * Contexte de période présent dans CHAQUE clé de requête TanStack du portail SOF :
 * `['sof', <domaine>, <ressource>, contexte, …paramètres]`.
 *
 * - Le cache ne mélange jamais deux périodes (la clé change avec la période).
 * - La requête envoie les en-têtes X-SOF-* de SA clé (voir enTetesSof), et non ceux du
 *   localStorage, écrits par PeriodeContext après le rendu.
 * - Au changement de période, PeriodeContext annule les requêtes d'un autre contexte.
 */
export type ContexteRequetesSof = Readonly<{
  /** Période SROT (sof_periode.id) ; null tant qu'elle n'est pas résolue. */
  periodeId: number | null;
  /** En-tête X-SOF-Periode (AAAA-MM). */
  periode: string | null;
  /** En-têtes X-SOF-Date-Debut / X-SOF-Date-Fin (AAAA-MM-JJ). */
  debut: string | null;
  fin: string | null;
}>;

export const CLE_RACINE_SOF = ["sof"] as const;

export function construireContexteRequetesSof(
  periodeSof: { id: number; exercice_annee?: number; mois?: number } | null,
  debut: string | null,
  fin: string | null,
): ContexteRequetesSof {
  // Même règle que l'en-tête mémorisé par PeriodeContext : période SROT, sinon mois de la date de fin.
  const periode =
    periodeSof?.exercice_annee && periodeSof.mois
      ? formatPeriodeActiveHeader(periodeSof.exercice_annee, periodeSof.mois)
      : fin && /^\d{4}-\d{2}/.test(fin)
        ? fin.slice(0, 7)
        : null;

  return { periodeId: periodeSof?.id ?? null, periode, debut, fin };
}

/** En-têtes X-SOF-* à transmettre à requeteApi (option `contexteSof`). */
export function enTetesSof(contexte: ContexteRequetesSof): ContexteSof {
  return { periode: contexte.periode, debut: contexte.debut, fin: contexte.fin };
}

function estContexte(valeur: unknown): valeur is ContexteRequetesSof {
  return (
    typeof valeur === "object" &&
    valeur !== null &&
    "periodeId" in valeur &&
    "periode" in valeur &&
    "debut" in valeur &&
    "fin" in valeur
  );
}

/** Contexte contenu dans une clé de requête SOF (null si la clé n'en a pas). */
export function contexteDeCle(cle: readonly unknown[]): ContexteRequetesSof | null {
  if (cle[0] !== CLE_RACINE_SOF[0]) return null;
  return (cle.find(estContexte) as ContexteRequetesSof | undefined) ?? null;
}

export function memeContexte(a: ContexteRequetesSof, b: ContexteRequetesSof): boolean {
  return a.periodeId === b.periodeId && a.periode === b.periode && a.debut === b.debut && a.fin === b.fin;
}
