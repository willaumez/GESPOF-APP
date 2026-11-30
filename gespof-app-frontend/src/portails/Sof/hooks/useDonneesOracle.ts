import { useCallback, useEffect, useRef, useState } from "react";
import { toast } from "sonner";
import type { PresetSync, StatutSync } from "@/portails/Sof/api/extractions-sync";
import { usePeriode } from "@/portails/Sof/hooks/PeriodeContext";
import type { ProgressionExtraction } from "@/portails/Sof/components/recettes-douanieres/ExtractionProgress";

export type EtatOracle = "idle" | "chargement" | "pret" | "erreur";

export function sofPageEnChargement(
  oracleEnChargement: boolean,
  chargementMetier: boolean,
  aContenu: boolean,
): boolean {
  return oracleEnChargement || (chargementMetier && !aContenu);
}

export interface DonneesOracleEtat {
  etat: EtatOracle;
  enChargement: boolean;
  synchroEnCours: boolean;
  presets: PresetSync[];
  statutGlobal: StatutSync | null;
  mode: "enregistre" | "apercu" | null;
  progression: ProgressionExtraction | null;
  message: string | null;
  extraitLe: string | null;
  rafraichir: () => void;
  recharger: () => void;
  remplacerParOracle: () => void;
}

/** Recharge métier (GET Oracle live ou API page). */
export function useDonneesOracle(
  presets: string[],
  onPret?: () => void | Promise<void>,
): DonneesOracleEtat {
  const { dateDebutIso, dateFinIso, periodeSof } = usePeriode();
  const [etat, setEtat] = useState<EtatOracle>("idle");
  const [enChargement, setEnChargement] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const generatrice = useRef(0);
  const onPretRef = useRef(onPret);
  onPretRef.current = onPret;
  const periodeDejaChargeeRef = useRef<number | null>(null);

  const plageCle =
    dateDebutIso && dateFinIso ? `${dateDebutIso}|${dateFinIso}` : null;
  const periodeId = periodeSof?.id ?? null;
  const cles = presets.join(",");

  const chargerPage = useCallback(async () => {
    await onPretRef.current?.();
  }, []);

  const initialiser = useCallback(async () => {
    if (!plageCle || presets.length === 0) return;
    const gen = ++generatrice.current;
    setEtat("chargement");
    setEnChargement(true);
    setMessage(null);
    if (periodeId != null) {
      periodeDejaChargeeRef.current = periodeId;
    }

    try {
      await chargerPage();
      if (gen !== generatrice.current) return;
      setEtat("pret");
    } catch (e) {
      if (gen !== generatrice.current) return;
      const msg = e instanceof Error ? e.message : "Chargement impossible.";
      setMessage(msg);
      setEtat("erreur");
      toast.error(msg);
    } finally {
      if (gen === generatrice.current) {
        setEnChargement(false);
      }
    }
  }, [plageCle, cles, chargerPage, periodeId]); // eslint-disable-line react-hooks/exhaustive-deps

  const executerRechargement = useCallback(async () => {
    if (!plageCle || presets.length === 0) return;
    const gen = ++generatrice.current;
    setEnChargement(true);
    setEtat("chargement");
    setMessage(null);

    try {
      await chargerPage();
      if (gen !== generatrice.current) return;
      toast.success("Affichage actualisé.");
      setEtat("pret");
    } catch (e) {
      if (gen !== generatrice.current) return;
      const msg = e instanceof Error ? e.message : "Actualisation impossible.";
      setMessage(msg);
      toast.error(msg);
      setEtat("erreur");
    } finally {
      if (gen === generatrice.current) {
        setEnChargement(false);
      }
    }
  }, [plageCle, cles, chargerPage]); // eslint-disable-line react-hooks/exhaustive-deps

  useEffect(() => {
    periodeDejaChargeeRef.current = null;
  }, [plageCle, cles]);

  useEffect(() => {
    void initialiser();
  }, [initialiser]);

  useEffect(() => {
    if (periodeId == null) return;
    if (etat !== "pret" && etat !== "erreur") return;
    if (periodeDejaChargeeRef.current === periodeId) return;
    periodeDejaChargeeRef.current = periodeId;
    void onPretRef.current?.();
  }, [periodeId, etat]);

  return {
    etat,
    enChargement,
    synchroEnCours: false,
    presets: [],
    statutGlobal: null,
    mode: null,
    progression: null,
    message,
    extraitLe: null,
    rafraichir: () => void executerRechargement(),
    recharger: () => void executerRechargement(),
    remplacerParOracle: () => void executerRechargement(),
  };
}
