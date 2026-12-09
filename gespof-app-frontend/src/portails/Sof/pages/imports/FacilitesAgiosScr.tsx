import { SofImportDepotPage } from "@/portails/Sof/components/SofImportDepotPage";
import type { ConfigImportDepot } from "@/portails/Sof/components/SofImportDepotPage";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";

const DEPOT_FACILITES_SCR: ConfigImportDepot = {
  titre: "Facilités — principal, tirages et remboursements (SCR)",
  description:
    "Fichier SCR (format F12). Alimente la feuille « Principal facilités ». L'import validé remplace les données précédentes de la source facilites-scr.",
  remplace: "Principal facilités",
  origine: "Service · SCR",
  filtres: [
    ["Source", "Service Contrôle des Risques"],
    ["Lot", "facilites-scr"],
  ],
  colonnes: "FACILITÉ, SENS, M01, M02, M03, M04, M05, M06, M07, M08, M09, M10, M11, M12".split(
    ", ",
  ),
  controles: ["Tirages et remboursements du principal."],
  sourceCode: "facilites-scr",
  formatCode: "G-FACILITES",
};

const DEPOT_AGIOS_SCR: ConfigImportDepot = {
  titre: "Agios et autres frais bancaires (SCR)",
  description:
    "Fichier SCR (format F12). Alimente la feuille « Agios et intérêts sur facilités ». L'import validé remplace les données précédentes de la source agios-scr.",
  remplace: "Agios et intérêts",
  origine: "Service · SCR",
  filtres: [
    ["Source", "Service Contrôle des Risques"],
    ["Lot", "agios-scr"],
  ],
  colonnes: "COMPTE, AGIOS, M01, M02, M03, M04, M05, M06, M07, M08, M09, M10, M11, M12".split(
    ", ",
  ),
  controles: ["Agios et frais bancaires mensuels."],
  sourceCode: "agios-scr",
  formatCode: "G-AGIOS",
};

/**
 * Deux zones de dépôt distinctes (facilites-scr / agios-scr) sur la même page.
 */
export default function Page() {
  return (
    <div className="flex flex-col gap-8">
      <SofPageHeader
        title="Facilités et agios (SCR)"
        description="Deux fichiers distincts : principal / tirages / remboursements, puis agios et frais bancaires."
      />
      <SofImportDepotPage config={DEPOT_FACILITES_SCR} sansEnTete />
      <SofImportDepotPage config={DEPOT_AGIOS_SCR} sansEnTete />
    </div>
  );
}
