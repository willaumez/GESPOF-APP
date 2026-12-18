import { useEffect, useState } from "react";
import { toast } from "sonner";
import { SofGrilleMensuellePage } from "@/portails/Sof/components/SofGrilleMensuellePage";
import type { LigneGrilleMensuelle } from "@/portails/Sof/components/SofGrilleMensuellePage";
import { obtenirImpotsSaisie } from "@/portails/Sof/api/recettes/recettes-impots";
import { useExerciceAnneeCourante } from "@/portails/Sof/hooks/useExerciceAnneeCourante";
import { moisVersNombres } from "@/portails/Sof/lib/grille-mensuelle";

/** Montants reportés sur les lignes des impôts : lecture seule, la saisie est remplacée par la chaîne du mois. */
export default function ImpotsSaisie() {
  const { annee, chargement: chargementAnnee } = useExerciceAnneeCourante();
  const [lignes, setLignes] = useState<LigneGrilleMensuelle[]>([]);
  const [controle, setControle] = useState<string | null>(null);
  const [chargement, setChargement] = useState(true);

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

  return (
    <SofGrilleMensuellePage
      config={{
        titre: "Impôts",
        description: `Consultation, en millions : ces montants viennent de Recettes › Fiscales › Traitement du mois.${controle ? ` ${controle}` : ""}`,
        lignes,
        editable: false,
        chargement: chargementAnnee || chargement || !annee,
      }}
    />
  );
}
