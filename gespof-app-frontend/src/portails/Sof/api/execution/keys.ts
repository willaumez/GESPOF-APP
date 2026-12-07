import { CLE_RACINE_SOF, type ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";

export type OngletExecutionDepenses =
  | "titres"
  | "titres-natures"
  | "missions"
  | "hors-ordonnances"
  | "controles";

/** Page et taille ne concernent que l'onglet paginé côté serveur (hors-ordonnances). */
export type ParametresOngletExecution = Readonly<{
  onglet: OngletExecutionDepenses;
  page?: number;
  taille?: number;
}>;

/** Clés TanStack Query du domaine Exécution. */
export const clesExecution = {
  racine: [...CLE_RACINE_SOF, "execution"] as const,
  /** Toutes les données d'onglet de la page Exécution des dépenses, pour une période. */
  depenses: (contexte: ContexteRequetesSof) =>
    [...CLE_RACINE_SOF, "execution", "depenses", contexte] as const,
  onglet: (contexte: ContexteRequetesSof, parametres: ParametresOngletExecution) =>
    [...CLE_RACINE_SOF, "execution", "depenses", contexte, parametres] as const,
  productionsDepenses: (contexte: ContexteRequetesSof, exercice: number | null) =>
    [...CLE_RACINE_SOF, "execution", "productions-depenses", contexte, { exercice }] as const,
};
