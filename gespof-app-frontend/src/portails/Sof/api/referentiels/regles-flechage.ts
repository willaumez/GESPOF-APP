import { requeteApi, type OptionsLecture } from "@/shared/lib/api";
import { requeteApiDifferee } from "@/portails/Sof/lib/requete-differee";
import type {
  ArbreFlechageVue,
  BrouillonFlechageVue,
  DomaineFlechageCode,
  DomainesFlechageVue,
  CouvertureFlechageVue,
  ImpactFlechageVue,
  ParTypeFlechageVue,
  PhrasesTableVue,
  ResultatTestFlechage,
  SaisieRegleFlechage,
  SensFlechage,
  SimulationFlechage,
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
  /** Vrai : les brouillons en cours remplacent les versions en vigueur. */
  brouillon?: boolean;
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

/* --- Page simple ------------------------------------------------------------------------- */

/** Date de référence : fin de la période SROT (periode_id), sinon la date donnée. */
export type ReferenceFlechage = { periodeId?: number | null; date?: string | null };

function reference(ref: ReferenceFlechage): Record<string, string | number | undefined> {
  return ref.periodeId != null ? { periode_id: ref.periodeId } : { date: ref.date ?? undefined };
}

function corpsReference(ref: ReferenceFlechage): Record<string, unknown> {
  return ref.periodeId != null ? { periode_id: ref.periodeId } : ref.date ? { date: ref.date } : {};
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

/** Modifications du brouillon, en phrases (Chef SOF). */
export function lireBrouillonFlechage(
  ref: ReferenceFlechage,
  options: OptionsLecture = {},
): Promise<BrouillonFlechageVue> {
  return requeteApi(avecRequete(`${BASE}/brouillon`, reference(ref)), options);
}

/** « Tout annuler ». */
export function annulerBrouillonFlechage(): Promise<{ annules: number }> {
  return requeteApi(`${BASE}/brouillon`, { method: "DELETE" });
}

export function ajouterRegleBrouillon(
  saisie: SaisieRegleFlechage,
  ref: ReferenceFlechage,
): Promise<{ regle: unknown; placee_avant: { phrase: string } | null }> {
  return requeteApi(`${BASE}/brouillon/regles`, {
    method: "POST",
    body: JSON.stringify({ saisie, ...corpsReference(ref) }),
  });
}

/** Change la ligne SROT (ou le titre, pour le titre selon la nature) et la note d'une règle. */
export function modifierRegleBrouillon(
  table: string,
  cle: string,
  donnees: { code?: string; titre?: number; note?: string },
  ref: ReferenceFlechage,
): Promise<unknown> {
  return requeteApi(`${BASE}/brouillon/regles/${encodeURIComponent(table)}/${encodeURIComponent(cle)}`, {
    method: "PATCH",
    body: JSON.stringify({ ...donnees, ...corpsReference(ref) }),
  });
}

export function retirerRegleBrouillon(table: string, cle: string, ref: ReferenceFlechage): Promise<unknown> {
  return requeteApi(
    avecRequete(`${BASE}/brouillon/regles/${encodeURIComponent(table)}/${encodeURIComponent(cle)}`, reference(ref)),
    { method: "DELETE" },
  );
}

/**
 * Applique une saisie (ou un changement de ligne) sans l'enregistrer. effet false : phrase et
 * place seulement (aperçu en direct) ; sans saisie : effet de tout le brouillon.
 */
export function simulerBrouillon(
  donnees: {
    saisie?: SaisieRegleFlechage;
    modification?: { table: string; cle: string; code?: string; titre?: number };
    effet: boolean;
  },
  ref: ReferenceFlechage,
  options: { signal?: AbortSignal } = {},
): Promise<SimulationFlechage> {
  return requeteApi(`${BASE}/brouillon/simuler`, {
    method: "POST",
    body: JSON.stringify({ ...donnees, ...corpsReference(ref) }),
    signal: options.signal,
  });
}

/** Publie tous les brouillons ensemble (date d'effet AAAA-MM-JJ, motif obligatoire). */
export function publierBrouillonFlechage(donnees: {
  date_effet: string;
  motif: string;
}): Promise<{ date_effet: string; publie: { table: string; numero: number }[] }> {
  return requeteApi(`${BASE}/brouillon/publier`, { method: "POST", body: JSON.stringify(donnees) });
}

/** Réglage avancé : année des n° d'AD de l'exercice (route de l'exercice, Chef SOF). */
export function enregistrerPrefixeAd(annee: number, prefixe: number): Promise<unknown> {
  return requeteApi(`${ENDPOINTS_REFERENTIELS.EXERCICES}/${annee}`, {
    method: "PUT",
    body: JSON.stringify({ prefixe_ad: prefixe }),
  });
}
