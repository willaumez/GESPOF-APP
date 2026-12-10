import { CLE_RACINE_SOF, type ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";
import type { SensFlechage } from "@/portails/Sof/types/regles-flechage.interface";

/**
 * Clés TanStack des référentiels d'exercice. Elles ne dépendent pas de la période de la barre
 * du haut (pas de contexte) : un changement de période ne les annule pas.
 */
export const clesReferentiels = {
  racine: [...CLE_RACINE_SOF, "referentiels"] as const,
  exercices: () => [...CLE_RACINE_SOF, "referentiels", "exercices"] as const,
  periodes: (annee: number) => [...CLE_RACINE_SOF, "referentiels", "periodes", annee] as const,
  completude: () => [...CLE_RACINE_SOF, "referentiels", "completude"] as const,
};

/**
 * Clés TanStack de la page « Règles de fléchage » : `['sof', 'referentiels', 'flechage',
 * contexte, ressource, …]`. Une publication invalide tout le préfixe `flechage`.
 */
export const clesFlechage = {
  racine: [...CLE_RACINE_SOF, "referentiels", "flechage"] as const,
  arbre: (contexte: ContexteRequetesSof, sens: SensFlechage, brouillon: boolean) =>
    [...CLE_RACINE_SOF, "referentiels", "flechage", contexte, "arbre", sens, brouillon] as const,
  parType: (contexte: ContexteRequetesSof, sens: SensFlechage, brouillon: boolean) =>
    [...CLE_RACINE_SOF, "referentiels", "flechage", contexte, "par-type", sens, brouillon] as const,
  brouillon: (contexte: ContexteRequetesSof) =>
    [...CLE_RACINE_SOF, "referentiels", "flechage", contexte, "brouillon"] as const,
  couverture: (contexte: ContexteRequetesSof) =>
    [...CLE_RACINE_SOF, "referentiels", "flechage", contexte, "couverture"] as const,
  impact: () => [...CLE_RACINE_SOF, "referentiels", "flechage", "impact"] as const,
  valeurs: (contexte: ContexteRequetesSof, colonne: string, domaine: string) =>
    [...CLE_RACINE_SOF, "referentiels", "flechage", contexte, "valeurs", colonne, domaine] as const,
  phrases: (table: string, version: number | null) =>
    [...CLE_RACINE_SOF, "referentiels", "flechage", "phrases", table, version] as const,
};
