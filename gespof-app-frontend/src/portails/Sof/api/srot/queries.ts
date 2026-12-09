import { queryOptions, useQuery } from "@tanstack/react-query";
import { obtenirSituationSrot } from "@/portails/Sof/api/srot/srot";
import { enTetesSof, type ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";
import { useContexteRequetesSof } from "@/portails/Sof/hooks/useContexteRequetesSof";
import { clesSrot } from "./keys";

/** Options réutilisées par le hook et par le préchargement au survol du menu. */
export function optionsSituationSrot(contexte: ContexteRequetesSof) {
  return queryOptions({
    queryKey: clesSrot.situation(contexte),
    queryFn: ({ signal }) =>
      obtenirSituationSrot(contexte.periodeId, { signal, contexteSof: enTetesSof(contexte) }),
    enabled: contexte.periodeId != null,
  });
}

export function useSituationSrotQuery() {
  return useQuery(optionsSituationSrot(useContexteRequetesSof()));
}
