import { requeteApi, type OptionsLecture } from "@/shared/lib/api";
import type {
  ArbreFlechageVue,
  DomaineFlechageCode,
  DomainesFlechageVue,
  ParTypeFlechageVue,
  PhrasesTableVue,
  ResultatTestFlechage,
  SensFlechage,
  ValeursFlechage,
} from "@/portails/Sof/types/regles-flechage.interface";
import { ENDPOINTS_REFERENTIELS } from "./endpoints";

/** Page « Règles de fléchage », en consultation : tables, testeur, valeurs connues. */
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
  /** Vrai : les brouillons en cours remplacent les versions en vigueur. */
  brouillon?: boolean;
}): Promise<{ resultat: ResultatTestFlechage }> {
  return requeteApi(`${BASE}/tester`, { method: "POST", body: JSON.stringify(donnees) });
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

/* --- Page simple ------------------------------------------------------------------------- */

/** Date de référence : fin de la période SROT (periode_id), sinon la date donnée. */
export type ReferenceFlechage = { periodeId?: number | null; date?: string | null };

function reference(ref: ReferenceFlechage): Record<string, string | number | undefined> {
  return ref.periodeId != null ? { periode_id: ref.periodeId } : { date: ref.date ?? undefined };
}

/** Nomenclature SROT du sens, avec les règles qui mènent à chaque ligne. */
export function lireArbreFlechage(
  params: ReferenceFlechage & { sens: SensFlechage; brouillon: boolean },
  options: OptionsLecture = {},
): Promise<ArbreFlechageVue> {
  return requeteApi(
    avecRequete(`${BASE}/arbre`, { sens: params.sens, brouillon: params.brouillon ? 1 : undefined, ...reference(params) }),
    options,
  );
}

/** Règles par type d'opération (jamais comptées, puis dans l'ordre) et réglages avancés. */
export function lireParTypeFlechage(
  params: ReferenceFlechage & { sens: SensFlechage; brouillon: boolean },
  options: OptionsLecture = {},
): Promise<ParTypeFlechageVue> {
  return requeteApi(
    avecRequete(`${BASE}/par-type`, { sens: params.sens, brouillon: params.brouillon ? 1 : undefined, ...reference(params) }),
    options,
  );
}

/** Règles d'une version d'une table de fléchage, en phrases (référentiels paramétrables). */
export function lirePhrasesTable(
  table: string,
  version: number | null,
  options: OptionsLecture = {},
): Promise<PhrasesTableVue> {
  return requeteApi(avecRequete(`${BASE}/phrases`, { table, version: version ?? undefined }), options);
}

/** Réglage avancé : année des n° d'AD de l'exercice (route de l'exercice, Chef SOF). */
export function enregistrerPrefixeAd(annee: number, prefixe: number): Promise<unknown> {
  return requeteApi(`${ENDPOINTS_REFERENTIELS.EXERCICES}/${annee}`, {
    method: "PUT",
    body: JSON.stringify({ prefixe_ad: prefixe }),
  });
}
