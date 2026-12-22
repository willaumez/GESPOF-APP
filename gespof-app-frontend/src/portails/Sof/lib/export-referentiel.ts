import type { FeuilleExport } from "@/portails/Sof/components/export/ExportExcel";
import type { CriteresListe } from "@/portails/Sof/api/referentiels/referentielPetrole";
import type { Cellule } from "./export-recettes";

/**
 * Feuille d'export d'une liste de référentiel : le fichier produit par le serveur (mêmes colonnes que
 * l'import), toutes lignes comprises, réuni avec les autres feuilles cochées dans un seul classeur.
 */
export function feuilleReferentiel<R extends string>(
  ressource: R,
  libelle: string,
  cles: { racine: readonly unknown[] },
  exporter: (ressource: R, criteres: CriteresListe) => Promise<Blob>,
): FeuilleExport {
  return {
    id: ressource,
    libelle,
    cle: [...cles.racine, ressource],
    charger: async () => {
      const [XLSX, fichier] = await Promise.all([import("xlsx"), exporter(ressource, { statut: "tous" })]);
      const classeur = XLSX.read(await fichier.arrayBuffer(), { type: "array" });
      const feuille = classeur.Sheets[classeur.SheetNames[0] ?? ""];
      return feuille ? XLSX.utils.sheet_to_json<Cellule[]>(feuille, { header: 1, defval: null }) : [];
    },
  };
}
