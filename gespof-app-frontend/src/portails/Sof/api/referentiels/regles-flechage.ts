import { requeteApi, type OptionsLecture } from "@/shared/lib/api";
import { requeteApiDifferee } from "@/portails/Sof/lib/requete-differee";
import type {
  DomaineFlechageCode,
  DomainesFlechageVue,
  CouvertureFlechageVue,
  ImpactFlechageVue,
  ResultatTestFlechage,
  ValeursFlechage,
} from "@/portails/Sof/types/regles-flechage.interface";
import { ENDPOINTS_REFERENTIELS } from "./endpoints";

/** Page « Règles de fléchage » : tables en base, testeur, couverture, impact. */
const BASE = ENDPOINTS_REFERENTIELS.REGLES_FLECHAGE;

function avecRequete(chemin: string, params: Record<string, string | number | undefined>): string {
  const q = new URLSearchParams();
  for (const [cle, valeur] of Object.entries(params)) {
    if (valeur !== undefined && valeur !== "") q.set(cle, String(valeur));
  }
  const qs = q.toString();
  return qs ? `${chemin}?${qs}` : chemin;
}

/** Onglets, chaînes et tables en vigueur à la fin du mois de la période (ou à la date). */
export function lireDomainesFlechage(
  params: { periodeId?: number; date?: string },
  options: OptionsLecture = {},
): Promise<DomainesFlechageVue> {
  return requeteApi(
    avecRequete(`${BASE}/domaines`, { periode_id: params.periodeId, date: params.date }),
    { signal: options.signal },
  );
}

export function testerFlechage(donnees: {
  domaine: DomaineFlechageCode;
  entrees: Record<string, unknown>;
  date?: string;
  periode_id?: number;
}): Promise<{ resultat: ResultatTestFlechage }> {
  return requeteApi(`${BASE}/tester`, { method: "POST", body: JSON.stringify(donnees) });
}

/**
 * Couverture : fléchage de toutes les lignes de la période côté serveur, donc en traitement
 * différé (route autorisée dans TraitementDiffereService).
 */
export function lireCouvertureFlechage(
  periodeId?: number,
  options: { signal?: AbortSignal } = {},
): Promise<{ couverture: CouvertureFlechageVue }> {
  return requeteApiDifferee(avecRequete(`${BASE}/couverture`, { periode_id: periodeId }), {
    signal: options.signal,
  });
}

/** Valeurs connues d'une colonne (règles en vigueur ∪ dernier lot Correspondants). */
export function lireValeursFlechage(
  colonne: string,
  domaine: DomaineFlechageCode,
  date?: string,
  options: OptionsLecture = {},
): Promise<ValeursFlechage> {
  return requeteApi(avecRequete(`${BASE}/valeurs`, { colonne, domaine, date }), {
    signal: options.signal,
  });
}

/** Périodes non clôturées fléchées avec une version antérieure à celle en vigueur. */
export function lireImpactFlechage(
  table?: string,
  options: OptionsLecture = {},
): Promise<ImpactFlechageVue> {
  return requeteApi(avecRequete(`${BASE}/impact`, { table }), { signal: options.signal });
}
