/**
 * Référentiels paramétrables en mots : genres, statuts de version, état en phrase, tables de
 * fléchage (lisibles en phrases dans « Règles de fléchage »).
 */
import type {
  NatureReferentielParam,
  ReferentielVersionParam,
  StatutVersionReferentielParam,
} from "@/portails/Sof/types/referentiel-parametrable.interface";

export const NATURES_EN_MOTS: Record<NatureReferentielParam, { un: string; plusieurs: string }> = {
  LISTE: { un: "Liste de valeurs", plusieurs: "Listes de valeurs" },
  MODELE_GRILLE: { un: "Grille", plusieurs: "Grilles" },
  TABLE_DECISION: { un: "Table de règles", plusieurs: "Tables de règles" },
};

export const STATUTS_EN_MOTS: Record<StatutVersionReferentielParam, string> = {
  BROUILLON: "brouillon",
  PUBLIEE: "publiée",
  ARCHIVEE: "archivée",
};

/** Les 8 tables de décision du fléchage. */
export const TABLES_FLECHAGE = [
  "REGLEMENTS",
  "ABCD",
  "TITRE_AB",
  "TITRE_AVANCES",
  "CORR_RECETTES",
  "CORR_DEPENSES",
  "CDEL_EXERCICE",
  "CDEL_CODE",
] as const;

export function estTableFlechage(code: string): boolean {
  return (TABLES_FLECHAGE as readonly string[]).includes(code);
}

/** AAAA-MM-JJ → JJ/MM/AAAA (sans Date : pas de décalage de fuseau). */
export function dateEnMots(iso: string | null | undefined): string {
  if (!iso) return "—";
  const [a, m, j] = iso.slice(0, 10).split("-");
  return a && m && j ? `${j}/${m}/${a}` : iso;
}

/** « En vigueur depuis le 01/01/2024 (version 3) » ; « Aucune version en vigueur ». */
export function etatEnMots(enVigueur: ReferentielVersionParam | null): string {
  return enVigueur
    ? `En vigueur depuis le ${dateEnMots(enVigueur.date_effet)} (version ${enVigueur.numero})`
    : "Aucune version en vigueur";
}

/** Version affichée : « Version 4, brouillon non publié » ; « Version 3, publiée, effet au 01/01/2024 ». */
export function versionEnMots(v: ReferentielVersionParam): string {
  if (v.statut === "BROUILLON") return `Version ${v.numero}, brouillon non publié`;
  return `Version ${v.numero}, ${STATUTS_EN_MOTS[v.statut]}, effet au ${dateEnMots(v.date_effet)}`;
}
