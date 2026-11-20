import { useEffect, useState } from "react";
import { Loader2 } from "lucide-react";
import { toast } from "sonner";
import { SofEtatTablePage } from "@/portails/Sof/components/SofEtatTablePage";
import { obtenirRapSynthese } from "@/portails/Sof/api/execution";
import { usePeriode } from "@/portails/Sof/hooks/PeriodeContext";

export default function Page() {
  const { periodeSof } = usePeriode();
  const [lignes, setLignes] = useState<
    Array<Record<string, string | number | null>>
  >([]);
  const [sousTitre, setSousTitre] = useState<string>();
  const [chargement, setChargement] = useState(true);

  useEffect(() => {
    setChargement(true);
    obtenirRapSynthese(periodeSof?.id ?? null)
      .then((data) => {
        const matrice = data.synthese.matrice;
        if (matrice && matrice.length > 0) {
          setLignes(
            matrice.map((l) => ({
              bloc: l.bloc === "ANT" ? "Antérieurs" : "Exercice",
              c_categ: l.c_categ,
              libelle: l.libelle,
              fct: Number(l.fct) || 0,
              inv: Number(l.inv) || 0,
              total: Number(l.total) || 0,
              _fw: l.c_categ === "TOTAL" ? 1 : 0,
            })),
          );
        } else {
          setLignes(
            data.synthese.lignes.map((l) => ({
              bloc: l.exercice === "ANT" ? "Antérieurs" : "Exercice",
              c_categ: l.c_categ,
              libelle: l.type,
              fct: l.type === "FCT" ? Number(l.rap) || 0 : 0,
              inv: l.type === "INV" ? Number(l.rap) || 0 : 0,
              total: Number(l.rap) || 0,
              _fw: l.c_categ === "CDEL" ? 1 : 0,
            })),
          );
        }
        const t = data.synthese.totaux;
        setSousTitre(
          `Ant. ${Number(t.antérieurs).toLocaleString("fr-FR")} · Ex. ${Number(t.exercice).toLocaleString("fr-FR")} · Total ${Number(t.total).toLocaleString("fr-FR")}`,
        );
      })
      .catch((e) => {
        toast.error(e instanceof Error ? e.message : "Chargement impossible.");
        setLignes([]);
      })
      .finally(() => setChargement(false));
  }, [periodeSof?.id]);

  if (chargement) {
    return (
      <div className="flex min-h-[200px] items-center justify-center gap-2 text-[13px] text-[#64748b]">
        <Loader2 size={16} className="animate-spin" /> Chargement…
      </div>
    );
  }

  return (
    <SofEtatTablePage
      config={{
        titre: "Analyse des RAP",
        description:
          "RAP Synthèse : ENT / AGC / TPG / CDEL × FCT / INV (CSV 60).",
        remplace: "RAP Synthèse · SPEC §10.1 / §10.2.7",
        colonnes: [
          { key: "bloc", label: "Bloc", width: "100px" },
          { key: "c_categ", label: "Catég.", mono: true, width: "70px" },
          { key: "libelle", label: "Libellé" },
          { key: "fct", label: "FCT", align: "r", montant: true },
          { key: "inv", label: "INV", align: "r", montant: true },
          { key: "total", label: "Total", align: "r", montant: true },
        ],
        lignes,
        sousTitre,
      }}
    />
  );
}
