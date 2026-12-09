import { useCallback, useEffect, useState } from "react";
import { toast } from "sonner";
import type { LigneGrilleMensuelle } from "@/portails/Sof/components/SofGrilleMensuellePage";
import {
  enregistrerDepensesManuelles,
  obtenirDepensesManuelles,
  type TypeDepensesManuelles,
} from "@/portails/Sof/api/depenses/depenses-manuelles";
import { useExerciceAnneeCourante } from "@/portails/Sof/hooks/useExerciceAnneeCourante";
import { moisVersNombres } from "@/portails/Sof/lib/grille-mensuelle";
import type { GrilleSof } from "@/portails/Sof/types/parametrage.interface";

function apiVersLignes(grille: GrilleSof): LigneGrilleMensuelle[] {
  return grille.lignes.map((l, i) => ({
    id: l.code || String(l.id ?? i),
    code: l.rubrique_code ?? undefined,
    libelle: l.libelle,
    niveau: l.niveau,
    calculable: l.calculable,
    mois: moisVersNombres(l.mois),
  }));
}

function lignesVersPayload(lignes: LigneGrilleMensuelle[]) {
  return lignes.map((l, i) => ({
    code: l.id,
    libelle: l.libelle,
    ordre: i,
    rubrique_code: l.code ?? null,
    niveau: l.niveau ?? 0,
    calculable: Boolean(l.calculable),
    mois: l.mois.map((m) => String(m || 0)),
  }));
}

export function useDepensesManuellesPage(type: TypeDepensesManuelles) {
  const { annee, chargement: chargementAnnee } = useExerciceAnneeCourante();
  const [lignes, setLignes] = useState<LigneGrilleMensuelle[]>([]);
  const [lectureSeule, setLectureSeule] = useState(false);
  const [chargement, setChargement] = useState(true);
  const [enCours, setEnCours] = useState(false);

  const charger = useCallback(async () => {
    if (!annee) return;
    setChargement(true);
    try {
      const { grille } = await obtenirDepensesManuelles(annee, type);
      setLignes(apiVersLignes(grille));
      // Imputations : saisie partielle (lignes non calculables) — plus lecture seule totale.
      setLectureSeule(Boolean(grille.lecture_seule) && !grille.saisie_partielle);
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Chargement impossible.");
      setLignes([]);
    } finally {
      setChargement(false);
    }
  }, [annee, type]);

  useEffect(() => {
    if (!chargementAnnee && annee) void charger();
  }, [chargementAnnee, annee, charger]);

  async function onEnregistrer(next: LigneGrilleMensuelle[]) {
    if (!annee || lectureSeule) return;
    setEnCours(true);
    try {
      const { grille } = await enregistrerDepensesManuelles(annee, type, {
        lignes: lignesVersPayload(next),
      });
      setLignes(apiVersLignes(grille));
      toast.success("Grille enregistrée · SROT (MANUEL) mise à jour.");
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Enregistrement impossible.");
      throw e;
    } finally {
      setEnCours(false);
    }
  }

  function vider() {
    setLignes([]);
    setLectureSeule(false);
    setChargement(false);
  }

  return {
    annee,
    lignes,
    lectureSeule,
    chargement: chargementAnnee || chargement,
    enCours,
    onEnregistrer,
    recharger: charger,
    vider,
  };
}
