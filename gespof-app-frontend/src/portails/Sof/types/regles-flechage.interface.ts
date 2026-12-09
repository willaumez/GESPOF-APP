/**
 * Page « Règles de fléchage » : réponses de /api/v1/sof/referentiel/regles-flechage/*
 * (RegleFlechageLecteur, RegleFlechageService, ImpactFlechageLecteur côté back).
 */

export type DomaineFlechageCode =
  | "corresp_recette"
  | "corresp_depense"
  | "avance"
  | "reglement"
  | "credit_delegue";

export type OngletFlechageCode = "corr" | "av" | "ord" | "cd";

export type VarianteRegleFlechage = "TOUTES" | "COMPAT" | "CORRIGEE";

export interface VarianteFlechageVue {
  compat_excel: boolean;
  variante: "COMPAT" | "CORRIGEE";
  libelle: string;
  /** « parametre » : PARAMETRES_EXERCICE publié ; « environnement » : SOF_COMPAT_EXCEL. */
  source: "parametre" | "environnement";
}

export interface EtapeFlechageVue {
  etape: number;
  table: string;
  /** Colonne de la table → valeur ou nom dans le contexte de la chaîne. */
  entrees: Record<string, string>;
  condition: string | null;
  sortie: string;
  /** Étape appliquée avant la chaîne (CDEL_EXERCICE). */
  avant_chaine: boolean;
}

export interface ChaineFlechageVue {
  code: string;
  domaine: DomaineFlechageCode;
  libelle: string;
  nomenclature: "recettes" | "depenses";
  etapes: EtapeFlechageVue[];
}

export interface ColonneTableVue {
  code: string;
  libelle: string | null;
  role: "ENTREE" | "DERIVEE" | "SORTIE" | string;
  type: string;
  expression: string | null;
  ordre: number;
}

export interface VersionTableVue {
  numero: number;
  date_effet: string;
  publie_le: string | null;
  auteur: string | null;
  motif: string | null;
  empreinte: string | null;
}

export interface LigneRegleVue {
  cle: string;
  priorite: number | null;
  variante: VarianteRegleFlechage;
  valeurs: Record<string, unknown>;
  motif: string | null;
  actif: boolean;
}

export interface TableDecisionVue {
  code: string;
  libelle: string;
  source_origine: string | null;
  description: string | null;
  colonnes: ColonneTableVue[];
  version_en_vigueur: VersionTableVue | null;
  brouillon: { numero: number; date_effet: string } | null;
  lignes: LigneRegleVue[];
}

export interface OngletFlechageVue {
  onglet: OngletFlechageCode;
  libelle: string;
  domaines: DomaineFlechageCode[];
  chaines: ChaineFlechageVue[];
  tables: TableDecisionVue[];
}

export interface DomainesFlechageVue {
  /** Date de référence (AAAA-MM-JJ) : fin du mois de la période, sinon date demandée. */
  date: string;
  variante: VarianteFlechageVue;
  domaines: OngletFlechageVue[];
  libelles_codes: { depenses: Record<string, string>; recettes: Record<string, string> };
}

export interface EtapeTraceFlechage {
  etape?: number;
  table: string;
  version?: number | null;
  priorite?: number | null;
  motif?: string | null;
  sorties?: Record<string, string>;
  ignoree?: boolean;
  condition?: string;
  erreur?: string;
}

export interface ResultatTestFlechage {
  trouve: boolean;
  code: string | null;
  libelle: string | null;
  motif: string | null;
  titre: number | null;
  titre_bud: number | null;
  titre_ab: number | null;
  type_exercice: string | null;
  nature: number | null;
  anomalies: string[];
  meta: Record<string, unknown>;
  domaine: DomaineFlechageCode;
  date: string;
  compat_excel: boolean;
  variante: VarianteFlechageVue;
  trace: EtapeTraceFlechage[];
  message: string;
}

export interface CouvertureDomaineFlechage {
  domaine: DomaineFlechageCode;
  onglet: OngletFlechageCode;
  libelle: string;
  page: "ordonnances" | "avances" | "credits-delegues" | "correspondants";
  periode: { id: number; exercice_annee: number; mois: number; mois_libelle: string | null } | null;
  nombre_lignes: number;
  montant_total: string;
  nombre_non_flechees: number;
  montant_non_flechees: string;
  par_motif: { motif: string; nombre: number; montant: string }[];
}

export interface CouvertureFlechageVue {
  lot_id: number | null;
  lot_importe_le: string | null;
  recettes: { categorie: string; trouve: boolean; code: string | null }[];
  depenses: { categorie: string; trouve: boolean; code: string | null }[];
  sans_regle: { sens: string; categorie: string }[];
  message: string | null;
  domaines: CouvertureDomaineFlechage[];
}

export interface ValeursFlechage {
  colonne: string;
  domaine: DomaineFlechageCode;
  valeurs: { valeur: string; dans_regles: boolean; dans_lot: boolean }[];
}

export interface ImpactFlechageVue {
  table: string | null;
  nombre_periodes: number;
  periodes: {
    periode: { id: number; annee: number; mois: number; statut: string };
    lignes: number;
    pages: {
      source_table: string;
      /** Page Dépenses automatisées à recalculer ; null : Recettes › Correspondants. */
      page: "ordonnances" | "avances" | "credits-delegues" | "correspondants" | null;
      table: string;
      version_appliquee: number | null;
      version_en_vigueur: number;
      lignes: number;
    }[];
  }[];
}
