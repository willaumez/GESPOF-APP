import { useEffect, useState } from "react";
import { Loader2 } from "lucide-react";
import { toast } from "sonner";
import { SofGrilleMensuellePage } from "@/portails/Sof/components/SofGrilleMensuellePage";
import type { LigneGrilleMensuelle } from "@/portails/Sof/components/SofGrilleMensuellePage";
import {
  enregistrerImpotsSaisie,
  obtenirImpotsSaisie,
} from "@/portails/Sof/api/recettes-impots";
import { useExerciceAnneeCourante } from "@/portails/Sof/hooks/useExerciceAnneeCourante";
import { moisVersNombres } from "@/portails/Sof/lib/grille-mensuelle";

export default function ImpotsSaisie() {
  const { annee, chargement: chargementAnnee } = useExerciceAnneeCourante();
  const [lignes, setLignes] = useState<LigneGrilleMensuelle[]>([]);
  const [controle, setControle] = useState<string | null>(null);
  const [chargement, setChargement] = useState(true);
  const [enCours, setEnCours] = useState(false);

  async function charger(a: number) {
    setChargement(true);
    try {
      const res = await obtenirImpotsSaisie(a);
      setLignes(
        res.lignes.map((l, i) => ({
          id: l.code || String(i),
          code: l.code,
          libelle: l.libelle,
          niveau: 0,
          calculable: false,
          mois: moisVersNombres(l.mois),
        })),
      );
      setControle(
        `${res.controle.message} · Total ${Number(res.controle.montant_impot_rd_fcfa).toLocaleString("fr-FR")} FCFA`,
      );
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Chargement impossible.");
      setLignes([]);
    } finally {
      setChargement(false);
    }
  }

  useEffect(() => {
    if (!chargementAnnee && annee) void charger(annee);
  }, [chargementAnnee, annee]);

  async function onEnregistrer(next: LigneGrilleMensuelle[]) {
    if (!annee) return;
    setEnCours(true);
    try {
      const res = await enregistrerImpotsSaisie(
        annee,
        next.map((l) => ({
          code: l.code || l.id,
          mois: l.mois.map((m) => String(m || 0)),
        })),
      );
      setLignes(
        res.lignes.map((l, i) => ({
          id: l.code || String(i),
          code: l.code,
          libelle: l.libelle,
          niveau: 0,
          calculable: false,
          mois: moisVersNombres(l.mois),
        })),
      );
      setControle(
        `${res.controle.message} · Total ${Number(res.controle.montant_impot_rd_fcfa).toLocaleString("fr-FR")} FCFA`,
      );
      toast.success("Impôts enregistrés · montant_mensuel MANUEL (FCFA) à jour.");
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Enregistrement impossible.");
      throw e;
    } finally {
      setEnCours(false);
    }
  }

  if (chargementAnnee || (chargement && !annee)) {
    return (
      <div className="flex min-h-[200px] items-center justify-center gap-2 text-[13px] text-[#64748b]">
        <Loader2 size={16} className="animate-spin" /> Chargement…
      </div>
    );
  }

  return (
    <SofGrilleMensuellePage
      config={{
        titre: "Impôts (saisie)",
        description:
          controle ??
          "Codes SOURCE = IMPOTS · saisie en millions · versement MANUEL en FCFA.",
        remplace: "RD Model › feuille Impôts",
        importLabel: "Importer",
        lignes,
        editable: true,
        chargement,
        enCours,
        onEnregistrer,
      }}
    />
  );
}
