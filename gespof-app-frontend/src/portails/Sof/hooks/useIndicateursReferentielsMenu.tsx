import { useMemo } from "react";
import { useQuery } from "@tanstack/react-query";
import {
  IndicateursMenuProvider,
  type IndicateurMenu,
} from "@/shared/hooks/indicateurs-menu";
import { clesReferentiels } from "@/portails/Sof/api/referentiels/keys";
import { lireCompletudeReferentiels } from "@/portails/Sof/api/referentiels/referentiel";
import type { ReactNode } from "react";

/**
 * Charge la complétude des référentiels et expose les indicateurs sidebar
 * (point rouge sur les entrées vides).
 */
export function SofIndicateursReferentielsProvider({
  children,
}: {
  children: ReactNode;
}) {
  const { data } = useQuery({
    queryKey: clesReferentiels.completude(),
    queryFn: ({ signal }) => lireCompletudeReferentiels({ signal }),
    staleTime: 60_000,
  });

  const value = useMemo(() => {
    const out: Record<string, IndicateurMenu> = {};
    for (const id of data?.manquants ?? []) {
      out[id] = "manquant";
    }
    return out;
  }, [data?.manquants]);

  return (
    <IndicateursMenuProvider value={value}>{children}</IndicateursMenuProvider>
  );
}
