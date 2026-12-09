import { CLE_RACINE_SOF, type ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";

/** Clés TanStack Query du tableau de bord « Période en cours ». */
export const clesPeriodeEnCours = {
  racine: [...CLE_RACINE_SOF, "periode-en-cours"] as const,
  synthese: (contexte: ContexteRequetesSof) =>
    [...CLE_RACINE_SOF, "periode-en-cours", "synthese", contexte] as const,
};

/**
 * Clés des données enregistrées d'une page Oracle (GET /pages/{code}/donnees). Une par page et
 * par contexte : Actualiser / Valider n'invalident que celle de la page concernée.
 */
export const clesPagesDonnees = {
  racine: [...CLE_RACINE_SOF, "pages", "donnees"] as const,
  page: (contexte: ContexteRequetesSof, pageCode: string) =>
    [...CLE_RACINE_SOF, "pages", "donnees", contexte, pageCode] as const,
};
