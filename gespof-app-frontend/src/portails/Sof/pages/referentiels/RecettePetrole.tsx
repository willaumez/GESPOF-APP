import { useState } from "react";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { cn } from "@/shared/lib/utils";
import ComptesExtraction from "@/portails/Sof/pages/referentiels/ComptesExtraction";
import SocietesPetrolieres from "@/portails/Sof/pages/referentiels/SocietesPetrolieres";

type Onglet = "comptes" | "societes";

const ONGLETS: Array<{ id: Onglet; label: string }> = [
  { id: "comptes", label: "Comptes" },
  { id: "societes", label: "Sociétés" },
];

/**
 * Configuration › Recette-pétrole : comptes famille PETROLE + sociétés pétrolières.
 */
export default function RecettePetrole() {
  const [onglet, setOnglet] = useState<Onglet>("comptes");

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        title="Recette-pétrole"
        description="Comptes d’extraction pétrole et sociétés pétrolières (qualification)."
      />

      <div
        className="flex flex-wrap gap-1.5 rounded-lg border border-[#e2e8f0] bg-white p-1.5"
        role="tablist"
        aria-label="Recette-pétrole"
      >
        {ONGLETS.map((o) => {
          const actif = onglet === o.id;
          return (
            <button
              key={o.id}
              type="button"
              role="tab"
              aria-selected={actif}
              onClick={() => setOnglet(o.id)}
              className={cn(
                "h-[34px] rounded-md px-3.5 text-[13px] font-semibold transition-colors",
                actif
                  ? "bg-[#1e6650] text-white"
                  : "text-[#334155] hover:bg-[#e3f1ea] hover:text-[#1e6650]",
              )}
            >
              {o.label}
            </button>
          );
        })}
      </div>

      {onglet === "comptes" ? (
        <ComptesExtraction embarque familleFixe="PETROLE" />
      ) : (
        <SocietesPetrolieres embarque />
      )}
    </div>
  );
}
