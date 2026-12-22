/**
 * Testeur en mots métier : champs par type d'opération, entrées envoyées au moteur
 * (FlechageDeterministeService) et lecture du résultat. Pur.
 */
import type {
  ResultatTestFlechage,
  TypeOperationCode,
  TypeOperationVue,
  RegleFlechageSimple,
} from "@/portails/Sof/types/regles-flechage.interface";
import { NATURES_OPERATION, POSTES_PAYEURS, TITRES } from "./libelles";

export type ChampTest = {
  cle: string;
  libelle: string;
  options?: { valeur: string; libelle: string }[];
  /** Liste de valeurs connues (catégories), saisie libre permise. */
  suggestions?: "CATEGORIE";
  aide?: string;
};

const EXERCICES = [
  { valeur: "EX", libelle: "De l'exercice" },
  { valeur: "ANT", libelle: "Antérieur" },
];

export const CHAMPS: Record<TypeOperationCode, ChampTest[]> = {
  REGLEMENTS: [
    { cle: "type", libelle: "Exercice de l'ordonnance", options: EXERCICES },
    { cle: "titre", libelle: "Titre", options: TITRES.map((t) => ({ valeur: String(t.valeur), libelle: t.libelle })) },
    { cle: "nature", libelle: "Nature (6 chiffres)" },
    { cle: "categorie", libelle: "Poste payeur", options: POSTES_PAYEURS },
    { cle: "mdr", libelle: "Mode de règlement" },
  ],
  ABCD: [
    { cle: "compte", libelle: "Compte d'imputation", aide: "Finit par l'année sur 2 chiffres : avance de l'exercice." },
    { cle: "nature", libelle: "Nature IG" },
    { cle: "c_nop", libelle: "Nature d'opération", options: NATURES_OPERATION },
  ],
  CDEL_CODE: [
    { cle: "c_ref1", libelle: "N° d'AD", aide: "Commence par l'année de l'exercice : crédit délégué de l'exercice." },
    { cle: "c_nop", libelle: "Nature d'opération", options: NATURES_OPERATION },
  ],
  CORR_DEPENSES: [
    { cle: "categorie", libelle: "Catégorie", suggestions: "CATEGORIE" },
    { cle: "compte", libelle: "Compte" },
  ],
  CORR_RECETTES: [
    { cle: "categorie", libelle: "Catégorie", suggestions: "CATEGORIE" },
    { cle: "compte", libelle: "Compte" },
  ],
};

export const SAISIES_DEFAUT: Record<TypeOperationCode, Record<string, string>> = {
  REGLEMENTS: { type: "ANT", titre: "2", nature: "661901", categorie: "REG", mdr: "120" },
  ABCD: { compte: "", nature: "", c_nop: "N" },
  CDEL_CODE: { c_ref1: "", c_nop: "N" },
  CORR_DEPENSES: { categorie: "Assurance Maladie CNAMGS", compte: "" },
  CORR_RECETTES: { categorie: "Assurance Maladie CNAMGS", compte: "" },
};

/** Entrées du moteur pour un type d'opération ; l'année sert à l'exercice des avances. */
export function entreesTest(type: TypeOperationCode, saisie: Record<string, string>, annee: number): Record<string, unknown> {
  const v = (cle: string) => (saisie[cle] ?? "").trim();
  switch (type) {
    case "REGLEMENTS":
      return { categorie: v("categorie"), type: v("type"), titre: v("titre"), nature: v("nature"), mdr: v("mdr") };
    case "ABCD":
      return { compte: v("compte"), c_nop: v("c_nop"), nature: v("nature"), annee };
    case "CDEL_CODE":
      return { c_ref1: v("c_ref1"), c_nop: v("c_nop") };
    case "CORR_DEPENSES":
    case "CORR_RECETTES":
      return { categorie: v("categorie"), compte: v("compte") };
  }
}

export type LectureResultat =
  | { genre: "ligne"; code: string; libelle: string | null; regle: RegleFlechageSimple | null }
  | { genre: "jamais"; regle: RegleFlechageSimple | null }
  | { genre: "a-traiter"; regle: RegleFlechageSimple | null };

/**
 * Lecture d'un résultat du testeur : la ligne SROT obtenue, ou « jamais compté », ou « à
 * traiter », avec la règle appliquée retrouvée dans les règles par type (table, priorité).
 */
export function lireResultat(resultat: ResultatTestFlechage, types: TypeOperationVue[]): LectureResultat {
  const etapeCode = [...resultat.trace]
    .reverse()
    .find((e) => !e.ignoree && e.sorties !== undefined && "CODE" in e.sorties);
  const regle = etapeCode ? trouverRegle(types, etapeCode.table, etapeCode.priorite ?? null) : null;

  if (resultat.trouve && resultat.code) {
    return { genre: "ligne", code: resultat.code, libelle: resultat.libelle, regle };
  }
  const sortie = (etapeCode?.sorties?.CODE ?? "").toUpperCase();
  const aTraiter =
    sortie === "NONE" || resultat.motif === "AUCUNE_VERSION" || resultat.motif === "CATEGORIE_SANS_REGLE";
  return aTraiter ? { genre: "a-traiter", regle } : { genre: "jamais", regle };
}

function trouverRegle(types: TypeOperationVue[], table: string, priorite: number | null): RegleFlechageSimple | null {
  if (priorite === null) return null;
  for (const t of types) {
    if (t.type !== table) continue;
    return [...t.exclusions, ...t.regles].find((r) => r.priorite === priorite) ?? null;
  }
  return null;
}
