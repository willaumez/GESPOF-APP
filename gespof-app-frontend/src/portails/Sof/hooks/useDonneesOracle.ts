import { useCallback, useEffect, useRef, useState } from "react";
import { toast } from "sonner";
import type { ProgressionAssurerLot } from "@/portails/Sof/api/extractions-assurer";
import {
  consulterExtractions,
  rechargerExtractions,
  type PresetSync,
  type ReponseSync,
  type StatutSync,
} from "@/portails/Sof/api/extractions-sync";
import { usePeriode } from "@/portails/Sof/hooks/PeriodeContext";
import { ecrireSyncPresetsHeader } from "@/portails/Sof/lib/periode-active";
import type { ProgressionExtraction } from "@/portails/Sof/components/recettes-douanieres/ExtractionProgress";

export type EtatOracle = "idle" | "chargement" | "pret" | "erreur";

/**
 * Overlay plein page : sync Oracle bloquante, ou premier chargement sans contenu.
 * Une fois les données affichées, un refresh métier ne masque plus la page
 * (évite le clignotement barre % ↔ tableau).
 */
export function sofPageEnChargement(
  oracleEnChargement: boolean,
  chargementMetier: boolean,
  aContenu: boolean,
): boolean {
  return oracleEnChargement || (chargementMetier && !aContenu);
}

export interface DonneesOracleEtat {
  etat: EtatOracle;
  /**
   * True uniquement pendant un rechargement forcé ou sync initiale absente bloquante.
   * La reprise RESUME n'bloque pas l'affichage.
   */
  enChargement: boolean;
  /** Reprise async en fond après week-end / inactivité. */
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

function sleep(ms: number): Promise<void> {
  return new Promise((r) => {
    window.setTimeout(r, ms);
  });
}

function progressionDepuisLot(
  p: ProgressionAssurerLot | null,
  fallback = "Rechargement des données…",
): ProgressionExtraction | null {
  if (!p) return null;
  const pct = Math.max(0, Math.min(100, p.pourcentage));
  return {
    actuel: pct,
    total: 100,
    pourcentage: pct,
    compte: p.preset || "sync",
    libelle: p.libelle || fallback,
    message: p.message ?? null,
  };
}

function formaterExtraitCourt(iso: string | null): string | null {
  if (!iso) return null;
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return iso;
  return d.toLocaleString("fr-FR", {
    day: "2-digit",
    month: "2-digit",
    hour: "2-digit",
    minute: "2-digit",
  });
}

/**
 * Lecture locale immédiate + sync fond / Recharger / reprise RESUME.
 */
export function useDonneesOracle(
  presets: string[],
  onPret?: () => void | Promise<void>,
): DonneesOracleEtat {
  const { dateDebutIso, dateFinIso, periodeSof } = usePeriode();
  const [etat, setEtat] = useState<EtatOracle>("idle");
  const [liste, setListe] = useState<PresetSync[]>([]);
  const [progression, setProgression] = useState<ProgressionExtraction | null>(
    null,
  );
  const [message, setMessage] = useState<string | null>(null);
  const [syncBloquant, setSyncBloquant] = useState(false);
  const [synchroEnCours, setSynchroEnCours] = useState(false);
  const generatrice = useRef(0);
  const onPretRef = useRef(onPret);
  onPretRef.current = onPret;
  /** Évite un 2ᵉ chargement page quand `etat` passe à pret (clignotement). */
  const periodeDejaChargeeRef = useRef<number | null>(null);

  const cles = presets.join(",");
  const plageCle =
    dateDebutIso && dateFinIso ? `${dateDebutIso}|${dateFinIso}` : null;
  const periodeId = periodeSof?.id ?? null;

  useEffect(() => {
    ecrireSyncPresetsHeader(presets.length ? presets : null);
    return () => {
      ecrireSyncPresetsHeader(null);
    };
  }, [cles]); // eslint-disable-line react-hooks/exhaustive-deps

  const chargerPage = useCallback(async () => {
    await onPretRef.current?.();
  }, []);

  const pollerReprise = useCallback(
    async (gen: number) => {
      for (let i = 0; i < 90; i++) {
        if (gen !== generatrice.current) return;
        await sleep(2000);
        try {
          const res = await consulterExtractions(presets);
          if (gen !== generatrice.current) return;
          setListe(res.presets);
          const encore =
            res.synchro_en_cours === true ||
            res.presets.some((p) => p.statut === "en_cours");
          if (!encore) {
            setSynchroEnCours(false);
            await chargerPage();
            return;
          }
          setSynchroEnCours(true);
        } catch {
          /* ignore poll errors */
        }
      }
      setSynchroEnCours(false);
    },
    [cles, chargerPage], // eslint-disable-line react-hooks/exhaustive-deps
  );

  const initialiser = useCallback(async () => {
    if (!plageCle || presets.length === 0) return;
    const gen = ++generatrice.current;
    setEtat("chargement");
    setMessage(null);
    setSynchroEnCours(false);
    // Marquer la période avant la 1ʳᵉ lecture pour que l'effet « periode »
    // ne relance pas onPret juste après setEtat("pret").
    if (periodeId != null) {
      periodeDejaChargeeRef.current = periodeId;
    }

    try {
      // 1) Lecture métier immédiate (snapshot local).
      await chargerPage();
      if (gen !== generatrice.current) return;

      // 2) Consulter : peut dispatcher RESUME async si périmé.
      const res: ReponseSync = await consulterExtractions(presets);
      if (gen !== generatrice.current) return;
      setListe(res.presets);

      const absentsSansJob = res.presets.every(
        (p) => p.statut === "absent",
      ) && !(res.synchro_en_cours || res.jobs?.length);

      // Premier chargement sans aucune donnée et sans job : sync bloquante courte.
      if (absentsSansJob) {
        setSyncBloquant(true);
        setProgression({
          actuel: 4,
          total: 100,
          pourcentage: 4,
          compte: "sync",
          libelle: "Chargement des données…",
        });
        const { assurerAbsentSiBesoin } = await import(
          "@/portails/Sof/api/extractions-sync"
        );
        const apres = await assurerAbsentSiBesoin(presets, (p) => {
          if (gen !== generatrice.current) return;
          setProgression(progressionDepuisLot(p, "Chargement des données…"));
        });
        if (gen !== generatrice.current) return;
        if (apres) setListe(apres.presets);
        await chargerPage();
        if (gen !== generatrice.current) return;
        setSyncBloquant(false);
        setProgression(null);
      } else if (
        res.synchro_en_cours ||
        res.presets.some((p) => p.statut === "en_cours" || p.statut === "perime")
      ) {
        // Reprise non bloquante.
        setSynchroEnCours(true);
        const lib = formaterExtraitCourt(
          res.derniere_synchro_at ??
            res.presets.map((p) => p.extrait_le).find(Boolean) ??
            null,
        );
        setMessage(
          lib
            ? `Données du ${lib} — mise à jour en cours…`
            : "Mise à jour des données en cours…",
        );
        void pollerReprise(gen);
      }

      const err = res.presets.find((p) => p.statut === "erreur");
      if (err) {
        setMessage(err.message ?? "Données Oracle indisponibles.");
        setEtat("erreur");
      } else {
        setEtat("pret");
      }
    } catch (e) {
      if (gen !== generatrice.current) return;
      const msg = e instanceof Error ? e.message : "Chargement impossible.";
      setMessage(msg);
      setSyncBloquant(false);
      setProgression(null);
      setEtat("erreur");
      toast.error(msg);
    }
  }, [plageCle, cles, chargerPage, pollerReprise]); // eslint-disable-line react-hooks/exhaustive-deps

  const executerRechargement = useCallback(async () => {
    if (!plageCle || presets.length === 0) return;
    const gen = ++generatrice.current;
    setSyncBloquant(true);
    setSynchroEnCours(false);
    setEtat("chargement");
    setMessage(null);
    setProgression({
      actuel: 2,
      total: 100,
      pourcentage: 2,
      compte: "sync",
      libelle: "Rechargement des données…",
    });

    try {
      const res = await rechargerExtractions(presets, (p) => {
        if (gen !== generatrice.current) return;
        setProgression(
          progressionDepuisLot(p, "Rechargement des données…"),
        );
      });
      if (gen !== generatrice.current) return;
      setListe(res.presets);

      const err = res.presets.find((p) => p.statut === "erreur");
      if (err) {
        const msg = err.message ?? "Rechargement impossible.";
        setMessage(msg);
        toast.error(msg);
      } else {
        toast.success("Données rechargées depuis Oracle.");
      }

      setProgression({
        actuel: 92,
        total: 100,
        pourcentage: 92,
        compte: "sync",
        libelle: "Rechargement des données…",
      });
      await chargerPage();
      if (gen !== generatrice.current) return;
      setProgression({
        actuel: 100,
        total: 100,
        pourcentage: 100,
        compte: "sync",
        libelle: "Rechargement des données…",
      });
      await sleep(120);
      if (gen !== generatrice.current) return;
      setProgression(null);
      setSyncBloquant(false);
      setEtat(err ? "erreur" : "pret");
    } catch (e) {
      if (gen !== generatrice.current) return;
      const msg = e instanceof Error ? e.message : "Rechargement impossible.";
      setMessage(msg);
      toast.error(msg);
      await chargerPage();
      if (gen !== generatrice.current) return;
      setProgression(null);
      setSyncBloquant(false);
      setEtat("erreur");
    }
  }, [plageCle, cles, chargerPage]); // eslint-disable-line react-hooks/exhaustive-deps

  useEffect(() => {
    periodeDejaChargeeRef.current = null;
  }, [plageCle, cles]);

  useEffect(() => {
    void initialiser();
  }, [initialiser]);

  // Recharge métier seulement si la période SROT arrive / change après coup
  // (pas à chaque passage etat → pret : ça provoquait le clignotement).
  useEffect(() => {
    if (periodeId == null) return;
    if (etat !== "pret" && etat !== "erreur") return;
    if (periodeDejaChargeeRef.current === periodeId) return;
    periodeDejaChargeeRef.current = periodeId;
    void onPretRef.current?.();
  }, [periodeId, etat]);

  const statutGlobal: StatutSync | null =
    liste.find((p) => p.statut === "erreur")?.statut ??
    liste.find((p) => p.statut === "excel")?.statut ??
    liste.find((p) => p.statut === "fige")?.statut ??
    liste.find((p) => p.statut === "absent")?.statut ??
    liste.find((p) => p.statut === "en_cours")?.statut ??
    liste.find((p) => p.statut === "perime")?.statut ??
    liste[0]?.statut ??
    null;

  const mode =
    liste.find((p) => p.mode === "apercu")?.mode ?? liste[0]?.mode ?? null;

  const extraitLe =
    liste
      .map((p) => p.extrait_le)
      .filter((d): d is string => !!d)
      .sort()
      .at(-1) ?? null;

  const enChargement = syncBloquant || progression != null;

  return {
    etat,
    enChargement,
    synchroEnCours,
    presets: liste,
    statutGlobal,
    mode,
    progression,
    message,
    extraitLe,
    rafraichir: () => void executerRechargement(),
    recharger: () => void executerRechargement(),
    remplacerParOracle: () => void executerRechargement(),
  };
}
