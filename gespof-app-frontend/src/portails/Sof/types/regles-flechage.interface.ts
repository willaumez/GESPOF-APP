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
  page: "ordonnances" | "avances" | "credits-delegues" | "correspondants" | "correspondants-recettes";
  periode: { id: number; exercice_annee: number; mois: number; mois_libelle: string | null } | null;
  nombre_lignes: number;
  montant_total: string;
  nombre_non_flechees: number;
  montant_non_flechees: string;
  par_motif: { motif: string; nombre: number; montant: string }[];
  par_valeur?: GroupeNonFleche[];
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

/* ------------------------------------------------------------------------------------------
 * Page simple (arbre SROT, par type d'opération, éditeur guidé) : routes /arbre, /par-type,
 * /phrases, /brouillon* (RegleFlechageVueLecteur, RegleFlechageEditeurService côté back).
 * ---------------------------------------------------------------------------------------- */

export type SensFlechage = "D" | "R";

/** Tables qui donnent une ligne SROT (types d'opération). */
export type TypeOperationCode = "REGLEMENTS" | "ABCD" | "CDEL_CODE" | "CORR_DEPENSES" | "CORR_RECETTES";

export interface EtatFlechage {
  /** Date de référence (AAAA-MM-JJ) : fin de la période affichée. */
  date: string;
  /** « Version N du … » : N = dates d'effet publiées jusqu'à la date. */
  version: { numero: number; date_effet: string } | null;
  brouillon: { tables: { code: string; numero: number; date_effet: string }[]; modifications: number } | null;
}

export interface RegleFlechageSimple {
  table: string;
  type: string;
  /** Étiquette courte du type d'opération (« Règlement », « Avance »…). */
  court: string;
  cle: string;
  priorite: number;
  variante: VarianteRegleFlechage;
  segment: "exclusion" | "anterieur" | "exercice" | "principal" | "defaut";
  phrase: string;
  note: string | null;
  /** Sortie brute : code SROT, « NONE », vide, titre… */
  code: string;
  /** Sortie en mots (« jamais compté », « à traiter », « titre 3 · Biens et services »…). */
  sortie: string;
  libelle_code: string | null;
  exclusion: boolean;
  etat: "en_vigueur" | "ajoutee" | "modifiee";
  /** Numéro d'ordre d'application (vue par type). */
  ordre?: number;
  /** Raison d'une exclusion, en clair. */
  raison?: string | null;
  /** Réglages avancés : titre de sortie (TITRE_AB). */
  titre?: string | null;
}

export interface NoeudSrot {
  code: string;
  libelle: string;
  niveau: number;
  /** Regroupement : titre non cliquable. */
  groupe: boolean;
  /** Ligne de détail (« Dont … ») ou inactive. */
  detail: boolean;
  /** Sans code SROT définitif : affiché « — », jamais une destination. */
  provisoire: boolean;
  choisissable: boolean;
  chemin: string[];
  regles: RegleFlechageSimple[];
  enfants: NoeudSrot[];
}

export interface ArbreFlechageVue {
  sens: SensFlechage;
  etat: EtatFlechage;
  avec_brouillon: boolean;
  noeuds: NoeudSrot[];
  regles_hors_nomenclature: RegleFlechageSimple[];
  note: string | null;
}

export interface TypeOperationVue {
  type: TypeOperationCode;
  libelle: string;
  court: string;
  description: string;
  /** Faux pour les crédits délégués : on change seulement la ligne de leurs deux règles. */
  ajout: boolean;
  version: { numero: number; date_effet: string } | null;
  brouillon: { numero: number } | null;
  exclusions: RegleFlechageSimple[];
  regles: RegleFlechageSimple[];
}

export interface ReglagesFlechageVue {
  tables: {
    table: "TITRE_AB" | "TITRE_AVANCES" | "CDEL_EXERCICE";
    libelle: string;
    modifiable: boolean;
    version: { numero: number; date_effet: string } | null;
    regles: RegleFlechageSimple[];
  }[];
  prefixe_ad: { annee: number; valeur: number; exercice_existe: boolean };
  compat_excel: VarianteFlechageVue;
}

export interface ParTypeFlechageVue {
  sens: SensFlechage;
  etat: EtatFlechage;
  avec_brouillon: boolean;
  types: TypeOperationVue[];
  titres: { valeur: number; libelle: string }[];
  reglages: ReglagesFlechageVue | null;
}

/** Saisie de l'éditeur guidé (traduite en cellules par le back). */
export interface SaisieRegleFlechage {
  type: Exclude<TypeOperationCode, "CDEL_CODE">;
  exercice?: "exercice" | "anterieur";
  titre?: number;
  natures?: { mode: "toutes" | "commencant" | "exactes"; valeurs: string };
  natures_ig?: string;
  categorie?: string;
  compte?: string;
  code: string;
  note?: string;
}

export interface ApercuRegleFlechage {
  table: string;
  phrase: string;
  code: string;
  libelle_code: string | null;
  placee_avant: { phrase: string; plus_generale: boolean } | null;
}

export interface EffetFlechage {
  par_type: {
    table: string;
    libelle: string;
    cas_test: { total: number; changent: number; exemples: { texte: string; avant: string; apres: string }[] };
  }[];
  operations: {
    disponible: boolean;
    de: string;
    a: string;
    nombre: number;
    changent: number;
    montant_change: string;
    repartition: {
      de: { code: string; libelle: string };
      vers: { code: string; libelle: string };
      nombre: number;
      montant: string;
    }[];
  } | null;
  sans_effet: boolean;
}

export type SimulationFlechage = Partial<ApercuRegleFlechage> & { effet?: EffetFlechage };

export interface ModificationBrouillon {
  table: string;
  type: string;
  nature: "ajout" | "retrait" | "changement" | "note";
  cle: string | null;
  phrase: string;
}

export interface BrouillonFlechageVue {
  brouillon: {
    tables: { table: string; libelle: string; numero: number; date_effet: string; base: number | null }[];
    modifications: ModificationBrouillon[];
    nombre: number;
    /** 1er jour du mois qui suit la période (AAAA-MM-JJ). */
    date_effet_proposee: string;
  } | null;
}

export interface PhrasesTableVue {
  table: string;
  libelle: string;
  type_operation: boolean;
  version: { numero: number; statut: string; date_effet: string; publie_le: string | null };
  regles: RegleFlechageSimple[];
}

/** Opérations non fléchées d'une période, groupées par valeur (onglet « À traiter »). */
export interface GroupeNonFleche {
  valeurs: Record<string, string>;
  table: string | null;
  regle: number | null;
  motif: string;
  nombre: number;
  montant: string;
  /** Vrai : aucune règle ne les range ; faux : exclusion volontaire. */
  a_traiter: boolean;
  libelle: string;
}
