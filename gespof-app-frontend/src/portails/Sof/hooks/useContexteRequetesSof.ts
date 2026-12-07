import { usePeriode } from "@/portails/Sof/hooks/PeriodeContext";
import type { ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";

/** Contexte de période à placer dans les clés de requête SOF (voir api/contexte-requetes). */
export function useContexteRequetesSof(): ContexteRequetesSof {
  return usePeriode().contexteRequetes;
}
