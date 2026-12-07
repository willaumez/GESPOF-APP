import { CLE_RACINE_SOF, type ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";

/** Clés TanStack Query du tableau de bord « Période en cours ». */
export const clesPeriodeEnCours = {
  racine: [...CLE_RACINE_SOF, "periode-en-cours"] as const,
  synthese: (contexte: ContexteRequetesSof) =>
    [...CLE_RACINE_SOF, "periode-en-cours", "synthese", contexte] as const,
};
