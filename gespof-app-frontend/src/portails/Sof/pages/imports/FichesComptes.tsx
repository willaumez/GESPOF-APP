import { useQuery } from "@tanstack/react-query";
import { SofImportDepotPage } from "@/portails/Sof/components/SofImportDepotPage";
import { apiReferentielRetenues, clesReferentielRetenues } from "@/portails/Sof/api/referentiels";
import { DEPOT_FICHES_COMPTES } from "@/portails/Sof/pages/imports/depotConfigs";

/** Comptes actifs du référentiel Retenues pension et CNAMGS (au plus 100 : le référentiel en a une dizaine). */
const CRITERES = { statut: "actifs", par_page: 100 };

export default function Page() {
  const comptes = useQuery({
    queryKey: clesReferentielRetenues.liste("comptes", CRITERES),
    queryFn: ({ signal }) => apiReferentielRetenues.lister("comptes", CRITERES, signal),
  });
  const liste = comptes.data
    ? comptes.data.items.map((c) => c.compte).join(", ") || "Aucun compte actif"
    : comptes.isError
      ? "Référentiel indisponible"
      : "Chargement…";

  return (
    <SofImportDepotPage
      config={{ ...DEPOT_FICHES_COMPTES, filtres: [["Comptes actifs (référentiel Retenues)", liste]] }}
    />
  );
}
