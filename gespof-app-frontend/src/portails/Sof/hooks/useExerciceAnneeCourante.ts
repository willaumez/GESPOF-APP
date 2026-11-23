import { usePeriode } from "@/portails/Sof/hooks/PeriodeContext";

/**
 * Année de l'exercice SOF actif = exercice Dev topbar
 * (période mémorisée 01/01/2022 → 20/02/2022 par défaut).
 */
export function useExerciceAnneeCourante(): {
  annee: number | null;
  chargement: boolean;
} {
  const { exerciceSof } = usePeriode();
  return {
    annee: exerciceSof?.annee ?? null,
    chargement: exerciceSof == null,
  };
}
