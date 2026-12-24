import type {
  DepenseAutomatiseeSlug,
  LigneDetailDepenseAutomatisee,
} from "@/portails/Sof/api/depenses/depenses-automatisees";

export type DetailColumn = {
  key: string;
  label: string;
  align?: "left" | "right";
  mono?: boolean;
  render?: (ligne: LigneDetailDepenseAutomatisee) => string | null | undefined;
};

export type DepensesAutomatiseesPageConfig = {
  slug: DepenseAutomatiseeSlug;
  title: string;
  description: string;
  detailColumns: DetailColumn[];
  showTitreFilter?: boolean;
  /** Code source ImportSource (lot 5) — ex. dc-xrgv. */
  importSourceCode?: string;
  /** Lot 19 — extractions Oracle assurées à l'ouverture. */
  oraclePresets?: string[];
  /** Catalogue SofPageOracleCatalogue (PG-first / Actualiser). */
  pageCode?: string;
  showDoublonsFilter?: boolean;
};

export const DEPENSES_AUTOMATISEES_CONFIG: Record<
  DepenseAutomatiseeSlug,
  DepensesAutomatiseesPageConfig
> = {
  avances: {
    slug: "avances",
    title: "Avances au budget",
    description:
      "Dépenses calculées à partir des imports IG avances et des règles de fléchage.",
    importSourceCode: "ig-avances-etat",
    oraclePresets: ["ig-avances-etat", "ig-avances-postes"],
    pageCode: "depenses.avances",
    detailColumns: [
      { key: "compte", label: "Compte", mono: true },
      { key: "mode", label: "Mode", mono: true },
      { key: "mois_libelle", label: "Mois" },
      { key: "nature", label: "Nature" },
      { key: "montant", label: "Montant", align: "right", mono: true },
      { key: "exercice", label: "Exercice", mono: true },
      { key: "titre_budgetaire", label: "Titre budgétaire", mono: true },
      { key: "code", label: "Code", mono: true },
    ],
  },
};
