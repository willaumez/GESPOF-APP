import { CLE_RACINE_SOF } from "@/portails/Sof/api/commun/contexte-requetes";

/**
 * Clés TanStack des référentiels d'exercice. Elles ne dépendent pas de la période de la barre
 * du haut (pas de contexte) : un changement de période ne les annule pas.
 */
export const clesReferentiels = {
  racine: [...CLE_RACINE_SOF, "referentiels"] as const,
  exercices: () => [...CLE_RACINE_SOF, "referentiels", "exercices"] as const,
  periodes: (annee: number) => [...CLE_RACINE_SOF, "referentiels", "periodes", annee] as const,
};
