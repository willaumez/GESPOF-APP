import { useCallback, useEffect, useRef, useState } from "react";
import {
  avancerLancementExtraction,
  assurerExtractions,
  type PresetAssurer,
  type StatutAssurer,
} from "@/portails/Sof/api/extractions-assurer";
import { usePeriode } from "@/portails/Sof/hooks/PeriodeContext";
import type { ProgressionExtraction } from "@/portails/Sof/components/recettes-douanieres/ExtractionProgress";

export type EtatOracle =
  | "idle"
  | "chargement"
  | "pret"
  | "erreur";

export interface DonneesOracleEtat {
  etat: EtatOracle;
  presets: PresetAssurer[];
  statutGlobal: StatutAssurer | null;
  mode: "enregistre" | "apercu" | null;
  progression: ProgressionExtraction | null;
  message: string | null;
  rafraichir: () => void;
  remplacerParOracle: () => void;
}

/**
 * Lot 18 — à l'ouverture et au changement de plage topbar, appelle assurer
 * puis recharge la page via onPret.
 */
export function useDonneesOracle(
  presets: string[],
  onPret?: () => void | Promise<void>,
): DonneesOracleEtat {
  const { dateDebutIso, dateFinIso, periodeSof } = usePeriode();
  const [etat, setEtat] = useState<EtatOracle>("idle");
  const [liste, setListe] = useState<PresetAssurer[]>([]);
  const [progression, setProgression] = useState<ProgressionExtraction | null>(
    null,
  );
  const [message, setMessage] = useState<string | null>(null);
  const generatrice = useRef(0);
  const onPretRef = useRef(onPret);
  onPretRef.current = onPret;

  const cles = presets.join(",");
  const plageCle =
    dateDebutIso && dateFinIso ? `${dateDebutIso}|${dateFinIso}` : null;
  /** Mois SROT aligné sur la topbar Dev — peut arriver après le 1er assurer. */
  const periodeId = periodeSof?.id ?? null;

  const executer = useCallback(
    async (forcer: boolean) => {
      if (!plageCle || presets.length === 0) return;
      const gen = ++generatrice.current;
      setEtat("chargement");
      setMessage(null);
      setProgression({
        actuel: 0,
        total: presets.length,
        compte: "lot",
        libelle: "Chargement Oracle…",
      });
      try {
        let res = await assurerExtractions(presets, forcer);
        if (gen !== generatrice.current) return;

        // Si un lancement est encore en cours, poller avancer.
        const enCours = res.presets.find(
          (p) => p.statut === "en_cours" && p.lancement_id,
        );
        if (enCours?.lancement_id) {
          let ticks = 40;
          while (ticks-- > 0) {
            setProgression({
              actuel: Math.max(1, 40 - ticks),
              total: 40,
              compte: enCours.preset,
              libelle: enCours.libelle || "Chargement Oracle…",
            });
            const lan = await avancerLancementExtraction(enCours.lancement_id);
            if (gen !== generatrice.current) return;
            if (lan.statut !== "EN_COURS") break;
          }
          res = await assurerExtractions(presets, false);
          if (gen !== generatrice.current) return;
        }

        setListe(res.presets);
        const err = res.presets.find((p) => p.statut === "erreur");
        if (err) {
          setMessage(err.message ?? "Chargement impossible.");
          setEtat("erreur");
        } else {
          setEtat("pret");
        }
        setProgression(null);
        await onPretRef.current?.();
      } catch (e) {
        if (gen !== generatrice.current) return;
        setMessage(e instanceof Error ? e.message : "Chargement impossible.");
        setEtat("erreur");
        setProgression(null);
        // Recharge quand même le dernier lot.
        await onPretRef.current?.();
      }
    },
    [plageCle, cles], // eslint-disable-line react-hooks/exhaustive-deps
  );

  useEffect(() => {
    void executer(false);
  }, [executer]);

  // Si la période SROT (topbar Dev) se résout après l'assurer, relancer le
  // chargement métier — sinon les pages gardent un état vide (période null / 2026).
  useEffect(() => {
    if (periodeId == null) return;
    if (etat !== "pret" && etat !== "erreur") return;
    void onPretRef.current?.();
  }, [periodeId, etat]);

  const statutGlobal: StatutAssurer | null =
    liste.find((p) => p.statut === "erreur")?.statut ??
    liste.find((p) => p.statut === "excel")?.statut ??
    liste.find((p) => p.statut === "fige")?.statut ??
    liste.find((p) => p.statut === "apercu")?.statut ??
    liste.find((p) => p.statut === "en_cours")?.statut ??
    liste[0]?.statut ??
    null;

  const mode =
    liste.find((p) => p.mode === "apercu")?.mode ??
    liste[0]?.mode ??
    null;

  return {
    etat,
    presets: liste,
    statutGlobal,
    mode,
    progression,
    message,
    rafraichir: () => void executer(true),
    remplacerParOracle: () => void executer(true),
  };
}
