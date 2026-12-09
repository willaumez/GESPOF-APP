import { CLE_RACINE_SOF, type ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";

/** Clés TanStack Query du domaine SROT. */
export const clesSrot = {
  racine: [...CLE_RACINE_SOF, "srot"] as const,
  situation: (contexte: ContexteRequetesSof) =>
    [...CLE_RACINE_SOF, "srot", "situation", contexte] as const,
};
