export type NatureReferentielParam = "LISTE" | "MODELE_GRILLE" | "TABLE_DECISION";

export type TypeColonneReferentielParam =
  | "texte"
  | "entier"
  | "decimal"
  | "montant"
  | "date"
  | "booleen"
  | "liste"
  | "reference";

export type RoleColonneReferentielParam =
  | "CLE"
  | "ATTRIBUT"
  | "ENTREE"
  | "DERIVEE"
  | "SORTIE";

export type StatutVersionReferentielParam = "BROUILLON" | "PUBLIEE" | "ARCHIVEE";

export type VarianteRegleParam = "TOUTES" | "COMPAT" | "CORRIGEE";

export interface ReferentielVersionParam {
  numero: number;
  statut: StatutVersionReferentielParam;
  date_effet: string;
  exercice_annee: number | null;
  empreinte: string | null;
  publie_le: string | null;
  motif?: string | null;
  auteur?: string | null;
  rapport_non_regression?: Record<string, unknown> | null;
}

export interface ReferentielColonneParam {
  code: string;
  libelle: string;
  type: TypeColonneReferentielParam;
  role: RoleColonneReferentielParam;
  obligatoire: boolean;
  systeme: boolean;
  ordre: number;
  valeurs_autorisees?: string[] | null;
  referentiel_cible?: string | null;
  expression?: string | null;
  unite?: string | null;
  valide_au?: string | null;
}

export interface ReferentielParamResume {
  code: string;
  libelle: string;
  nature: NatureReferentielParam;
  version_en_vigueur: ReferentielVersionParam | null;
  brouillon: ReferentielVersionParam | null;
  nombre_lignes: number;
}

export interface ReferentielParamDetail {
  code: string;
  libelle: string;
  nature: NatureReferentielParam;
  colonnes_cle: string[];
  par_exercice: boolean;
  description: string | null;
  colonnes: ReferentielColonneParam[];
}

export interface ReferentielLigneParam {
  cle: string;
  libelle?: string | null;
  valeurs: Record<string, unknown>;
  priorite: number | null;
  variante: VarianteRegleParam;
  motif?: string | null;
  ordre?: number;
  actif: boolean;
}

export interface RapportNonRegressionParam {
  total?: number;
  identiques?: number;
  ecarts?: number;
  ecarts_detail?: Array<{
    id?: number;
    origine?: string;
    entrees?: Record<string, unknown>;
    attendu?: Record<string, unknown>;
    obtenu?: Record<string, unknown>;
    priorite?: number;
    motif?: string | null;
  }>;
  regles_non_couvertes?: number[] | string[];
  message?: string;
}

export interface TestTableResultatParam {
  sorties: Record<string, unknown>;
  priorite: number | null;
  motif: string | null;
  contexte: Record<string, unknown>;
  version_id: number | null;
}
