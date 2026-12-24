import { useState } from "react";
import { toast } from "sonner";
import { SofGrilleMensuellePage } from "@/portails/Sof/components/SofGrilleMensuellePage";
import {
  controleDepensesManuelles,
  initialiserMoisDepensesManuelles,
} from "@/portails/Sof/api/depenses/depenses-manuelles";
import { useDepensesManuellesPage } from "./useDepensesManuellesPage";

export default function Page() {
  const {
    annee,
    lignes,
    lectureSeule,
    chargement,
    enCours,
    onEnregistrer,
    recharger,
  } = useDepensesManuellesPage("IMPUTATIONS");
  const [initEnCours, setInitEnCours] = useState(false);

  async function onInitialiser() {
    if (!annee) return;
    const mois = new Date().getMonth() + 1;
    setInitEnCours(true);
    try {
      const res = await initialiserMoisDepensesManuelles(annee, mois);
      toast.success(res.message);
      await recharger();
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Initialisation impossible.");
    } finally {
      setInitEnCours(false);
    }
  }

  async function onControle() {
    if (!annee) return;
    try {
      const res = await controleDepensesManuelles(annee);
      toast.message(
        `${res.message} · Solde N = ${Number(res.solde_permanente.total).toLocaleString("fr-FR")} · Pensions AF = ${Number(res.pensions.total).toLocaleString("fr-FR")}`,
      );
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Contrôle impossible.");
    }
  }

  return (
    <SofGrilleMensuellePage
      config={{
        titre: "Imputations",
        description:
          "79 lignes (CSV 42) · SAISIE éditables · CALCULEE depuis Dette Brute, Récap BTA/OTA, Facilités, Agios, Riposte, Solidarité · lignes 77 à 80 : copie en lecture seule de la chaîne Retenues pension et CNAMGS.",
        remplace: "« Imputations Dépenses »",
        lignes,
        editable: !lectureSeule,
        chargement,
        enCours: enCours || initEnCours,
        onEnregistrer,
        actionsExtra: (
          <div className="flex flex-wrap gap-2">
            <button
              type="button"
              disabled={!annee || initEnCours}
              onClick={() => void onInitialiser()}
              className="inline-flex h-[38px] items-center rounded-md border border-[#cbd5e1] bg-white px-3.5 text-[13.5px] font-semibold text-[#0f172a] hover:brightness-95 disabled:opacity-50"
            >
              Initialiser le mois
            </button>
            <button
              type="button"
              disabled={!annee}
              onClick={() => void onControle()}
              className="inline-flex h-[38px] items-center rounded-md border border-[#cbd5e1] bg-white px-3.5 text-[13.5px] font-semibold text-[#0f172a] hover:brightness-95 disabled:opacity-50"
            >
              Contrôle solde / pensions
            </button>
          </div>
        ),
      }}
    />
  );
}
