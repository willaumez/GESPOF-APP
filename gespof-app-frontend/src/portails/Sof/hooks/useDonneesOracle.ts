import { useCallback, useEffect, useRef, useState } from "react";
import { isCancelledError, useQueryClient } from "@tanstack/react-query";
import { toast } from "sonner";
import {
  attendreActualisationPage,
  lancerActualisationPage,
  validerActualisationPage,
  type ActualisationResultat,
  type EtapeActualisation,
  type PageDonneesReponse,
} from "@/portails/Sof/api/commun/page-donnees";
import { clesPagesDonnees } from "@/portails/Sof/api/commun/keys";
import { optionsPageDonnees } from "@/portails/Sof/api/commun/queries";
import { usePeriode } from "@/portails/Sof/hooks/PeriodeContext";
import { useContexteRequetesSof } from "@/portails/Sof/hooks/useContexteRequetesSof";
import type { ProgressionExtraction } from "@/portails/Sof/components/recettes-douanieres/ExtractionProgress";
import type { PresetSync, StatutSync } from "@/portails/Sof/api/imports/extractions-sync";
import { estMessageBlocageComptes } from "@/portails/Sof/lib/comptes-extraction-prerequis";

export type EtatOracle = "idle" | "chargement" | "pret" | "vide" | "erreur";

export function sofPageEnChargement(
  oracleEnChargement: boolean,
  chargementMetier: boolean,
  aContenu: boolean,
): boolean {
  return oracleEnChargement || (chargementMetier && !aContenu);
}

function payloadSansDonnees(
  payload: Record<string, unknown> | null | undefined,
): boolean {
  if (payload == null) return true;
  if (Array.isArray(payload.lignes)) return payload.lignes.length === 0;
  if (Array.isArray(payload.groupes)) {
    return payload.groupes.every((g) => {
      if (!g || typeof g !== "object") return true;
      const lignes = (g as { lignes?: unknown }).lignes;
      return !Array.isArray(lignes) || lignes.length === 0;
    });
  }
  if (typeof payload.nombre === "number") return payload.nombre === 0;
  return false;
}

export interface DonneesOracleOptions {
  /** @deprecated Préchaudure live désactivée (PG-first). */
  prechauffer?: boolean;
  /** Code page catalogue SofPageOracleCatalogue — requis pour PG / Actualiser. */
  pageCode?: string;
}

export interface DonneesOracleEtat {
  etat: EtatOracle;
  enChargement: boolean;
  synchroEnCours: boolean;
  pageCode: string | null;
  presets: PresetSync[];
  statutGlobal: StatutSync | null;
  mode: "enregistre" | "apercu" | null;
  progression: ProgressionExtraction | null;
  etapeCourante: string | null;
  etapes: EtapeActualisation[];
  message: string | null;
  /** Bloque Actualiser / extraction Oracle tant que le référentiel comptes est vide. */
  blocageComptes: string | null;
  extraitLe: string | null;
  payload: Record<string, unknown> | null;
  dialogActualiser: boolean;
  etatActualisation: string | null;
  resultatActualisation: ActualisationResultat | null;
  validationEnCours: boolean;
  fermerDialogActualiser: () => void;
  validerEnregistrement: (opts?: { force?: boolean }) => void;
  rafraichir: () => void;
  recharger: () => void;
  /** Actualiser en relisant Oracle (sans réutiliser une lecture de moins de 30 min). */
  relireOracle: () => void;
  remplacerParOracle: () => void;
}

/**
 * PG-first : ouverture = lecture de l'instantané PostgreSQL, via le cache TanStack (clé par
 * page et par contexte : revenir sur la page ne relit pas l'API pendant 30 s). Les données
 * sont rafraîchies en arrière-plan côté serveur toutes les 30 min.
 * Actualiser = job Oracle + métier + sauvegarde (dialog %) ; une lecture Oracle de moins de
 * 30 min est réutilisée, sauf « Relire Oracle ». Ensuite, seule cette page est relue.
 */
export function useDonneesOracle(
  presets: string[],
  onPret?: (payload?: Record<string, unknown> | null) => void | Promise<void>,
  options?: DonneesOracleOptions,
): DonneesOracleEtat {
  const { dateDebutIso, dateFinIso, periodeSof } = usePeriode();
  const contexte = useContexteRequetesSof();
  const queryClient = useQueryClient();
  const [etat, setEtat] = useState<EtatOracle>("idle");
  const [enChargement, setEnChargement] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const [extraitLe, setExtraitLe] = useState<string | null>(null);
  const [payload, setPayload] = useState<Record<string, unknown> | null>(null);
  const [progression, setProgression] = useState<ProgressionExtraction | null>(
    null,
  );
  const [etapes, setEtapes] = useState<EtapeActualisation[]>([]);
  const [dialogActualiser, setDialogActualiser] = useState(false);
  const [etapeCourante, setEtapeCourante] = useState<string | null>(null);
  const [etatActualisation, setEtatActualisation] = useState<string | null>(
    null,
  );
  const [resultatActualisation, setResultatActualisation] =
    useState<ActualisationResultat | null>(null);
  const [validationEnCours, setValidationEnCours] = useState(false);
  const [jobActualisationId, setJobActualisationId] = useState<number | null>(
    null,
  );
  const [blocageComptes, setBlocageComptes] = useState<string | null>(null);
  const generatrice = useRef(0);
  const onPretRef = useRef(onPret);
  onPretRef.current = onPret;
  const periodeDejaChargeeRef = useRef<number | null>(null);
  /** Évite de relancer Actualiser en boucle sur la même plage vide. */
  const autoActualiserCleRef = useRef<string | null>(null);
  /** Empêche double-clic / relance pendant l’appel Valider. */
  const validationLockRef = useRef(false);
  const pageCode = options?.pageCode?.trim() || null;

  const plageCle =
    dateDebutIso && dateFinIso ? `${dateDebutIso}|${dateFinIso}` : null;
  const periodeId = periodeSof?.id ?? null;
  const cles = `${pageCode ?? ""}|${presets.join(",")}`;

  /** Relit les données de CETTE page seulement (après Actualiser / Valider). */
  const relirePage = useCallback(async (code: string): Promise<PageDonneesReponse> => {
    await queryClient.invalidateQueries({
      queryKey: clesPagesDonnees.page(contexte, code),
      refetchType: "none",
    });
    return queryClient.fetchQuery(optionsPageDonnees(contexte, code));
  }, [queryClient, contexte]);

  const appliquerReponse = useCallback(async (res: PageDonneesReponse) => {
    setExtraitLe(res.extrait_le);
    setMessage(res.message);
    const blocage = estMessageBlocageComptes(res.message) ? res.message : null;
    setBlocageComptes(blocage);
    setPayload(res.payload);
    const sansDonnees =
      res.statut !== "ok" ||
      res.payload == null ||
      payloadSansDonnees(res.payload);
    if (!sansDonnees) {
      setEtat("pret");
      await onPretRef.current?.(res.payload);
    } else {
      setEtat("vide");
      await onPretRef.current?.(null);
    }
  }, []);

  const chargerPg = useCallback(async () => {
    if (!plageCle || !pageCode) {
      // Sans pageCode : comportement legacy — onPret immédiat (pages non migrées).
      setEtat("chargement");
      setEnChargement(true);
      try {
        await onPretRef.current?.(undefined);
        setEtat("pret");
      } catch (e) {
        const msg = e instanceof Error ? e.message : "Chargement impossible.";
        setMessage(msg);
        setEtat("erreur");
        toast.error(msg);
      } finally {
        setEnChargement(false);
      }
      return;
    }

    const gen = ++generatrice.current;
    setEtat("chargement");
    setEnChargement(true);
    setMessage(null);
    setProgression(null);
    if (periodeId != null) {
      periodeDejaChargeeRef.current = periodeId;
    }

    try {
      const res = await queryClient.fetchQuery(optionsPageDonnees(contexte, pageCode));
      if (gen !== generatrice.current) return;
      await appliquerReponse(res);
    } catch (e) {
      // Changement de période : la requête de l'ancien contexte est annulée, sans message.
      if (gen !== generatrice.current || isCancelledError(e)) return;
      const msg = e instanceof Error ? e.message : "Chargement impossible.";
      setMessage(msg);
      setEtat("erreur");
      toast.error(msg);
    } finally {
      if (gen === generatrice.current) {
        setEnChargement(false);
      }
    }
  }, [plageCle, pageCode, periodeId, appliquerReponse, cles, queryClient, contexte]);

  const executerActualiser = useCallback(async (opts?: { relireOracle?: boolean }) => {
    if (!plageCle || !pageCode) {
      // Legacy force reload
      setEnChargement(true);
      try {
        await onPretRef.current?.(undefined);
        toast.success("Affichage actualisé.");
        setEtat("pret");
      } catch (e) {
        const msg = e instanceof Error ? e.message : "Actualisation impossible.";
        setMessage(msg);
        toast.error(msg);
        setEtat("erreur");
      } finally {
        setEnChargement(false);
      }
      return;
    }

    if (blocageComptes) {
      toast.error(blocageComptes);
      return;
    }

    const gen = ++generatrice.current;
    setEnChargement(true);
    setDialogActualiser(true);
    setEtat("chargement");
    setMessage(null);
    setEtatActualisation("EN_COURS");
    setResultatActualisation(null);
    setJobActualisationId(null);
    setEtapeCourante(null);
    setProgression({
      actuel: 0,
      total: 100,
      compte: "lot",
      libelle: "Démarrage…",
      pourcentage: 0,
    });
    setEtapes([]);

    try {
      const lance = await lancerActualisationPage(pageCode, opts);
      setJobActualisationId(lance.id);
      setEtapes(lance.etapes?.length ? lance.etapes : lance.detail_etapes ?? []);
      setEtatActualisation(lance.etat);
      if (lance.resultat) setResultatActualisation(lance.resultat);

      const appliquerFin = (
        final: Awaited<ReturnType<typeof attendreActualisationPage>>,
      ) => {
        setEtatActualisation(final.etat);
        setEtapeCourante(final.etape);
        setEtapes(
          final.etapes?.length ? final.etapes : final.detail_etapes ?? [],
        );
        setMessage(final.message);
        if (final.resultat) setResultatActualisation(final.resultat);
      };

      if (String(lance.etat).toUpperCase() === "A_VALIDER") {
        appliquerFin(lance);
        setEnChargement(false);
        setProgression(null);
        return;
      }

      const final = await attendreActualisationPage(lance.id, (s) => {
        if (gen !== generatrice.current) return;
        setEtapeCourante(s.etape);
        setEtatActualisation(s.etat);
        const brut = Math.max(0, Math.min(100, s.pourcentage ?? s.progression ?? 0));
        const etatUp = String(s.etat ?? "").toUpperCase();
        // Jamais 100 % tant que ce n’est pas terminé / à valider (évite le saut 5 → 100).
        const plafonne =
          etatUp === "OK"
            ? 100
            : etatUp === "A_VALIDER"
              ? Math.min(90, Math.max(brut, 90))
              : Math.min(95, brut);
        setProgression((prev) => {
          const precedent = prev?.pourcentage ?? prev?.actuel ?? 0;
          const mono = Math.max(precedent, plafonne);
          return {
            actuel: mono,
            total: 100,
            compte: "lot",
            libelle: s.message ?? s.etape ?? "Actualisation",
            pourcentage: mono,
            message: s.message ?? undefined,
          };
        });
        setEtapes(s.etapes?.length ? s.etapes : s.detail_etapes ?? []);
        setMessage(s.message);
        if (s.resultat) setResultatActualisation(s.resultat);
      });

      if (gen !== generatrice.current) return;

      appliquerFin(final);

      if (String(final.etat).toUpperCase() === "ERREUR") {
        setEtat("erreur");
        toast.error(final.message ?? "Actualisation en échec.");
        setDialogActualiser(false);
        return;
      }

      if (String(final.etat).toUpperCase() === "A_VALIDER") {
        setEnChargement(false);
        setProgression(null);
        // Dialog reste ouvert pour validation manuelle.
        return;
      }

      const res = await relirePage(pageCode);
      if (gen !== generatrice.current) return;
      await appliquerReponse(res);
      toast.success("Données actualisées et enregistrées.");
      setDialogActualiser(false);
    } catch (e) {
      if (gen !== generatrice.current) return;
      const msg = e instanceof Error ? e.message : "Actualisation impossible.";
      setMessage(msg);
      toast.error(msg);
      setEtat("erreur");
      setEtatActualisation("ERREUR");
      setDialogActualiser(false);
    } finally {
      if (gen === generatrice.current) {
        setEnChargement(false);
        setProgression(null);
      }
    }
  }, [plageCle, pageCode, appliquerReponse, relirePage, blocageComptes]);

  const validerEnregistrement = useCallback(
    async (opts?: { force?: boolean }) => {
      if (jobActualisationId == null || !pageCode) return;
      if (validationLockRef.current || validationEnCours) return;

      const force = Boolean(opts?.force);
      const resume = resultatActualisation?.tableau?.resume;
      const nbEcarts =
        (resume?.nouveaux ?? 0) +
        (resume?.modifies ?? 0) +
        (resume?.absents ?? 0);
      if (resume != null && nbEcarts === 0 && !force) {
        toast.message(
          "Aucun écart — double-cliquez sur Valider pour forcer (5 s).",
        );
        return;
      }

      validationLockRef.current = true;
      const gen = ++generatrice.current;
      setValidationEnCours(true);
      try {
        const final = await validerActualisationPage(jobActualisationId, {
          force,
        });
        if (gen !== generatrice.current) return;
        setEtatActualisation(final.etat);
        setEtapes(
          final.etapes?.length ? final.etapes : final.detail_etapes ?? [],
        );
        setMessage(final.message);
        if (final.etat === "ERREUR") {
          toast.error(final.message ?? "Enregistrement en échec.");
          return;
        }
        const res = await relirePage(pageCode);
        if (gen !== generatrice.current) return;
        await appliquerReponse(res);
        toast.success(final.message ?? "Données enregistrées.");
        setDialogActualiser(false);
        setResultatActualisation(null);
        setJobActualisationId(null);
      } catch (e) {
        if (gen !== generatrice.current) return;
        toast.error(
          e instanceof Error
            ? e.message
            : "Validation d’enregistrement impossible.",
        );
      } finally {
        validationLockRef.current = false;
        if (gen === generatrice.current) setValidationEnCours(false);
      }
    },
    [
      jobActualisationId,
      pageCode,
      appliquerReponse,
      relirePage,
      validationEnCours,
      resultatActualisation,
    ],
  );

  useEffect(() => {
    periodeDejaChargeeRef.current = null;
    autoActualiserCleRef.current = null;
  }, [plageCle, cles]);

  // Pendant un appel Oracle bloquant : faire progresser doucement la barre (sans dépasser le plafond d’étape).
  useEffect(() => {
    const etatUp = String(etatActualisation ?? "").toUpperCase();
    if (!dialogActualiser || etatUp !== "EN_COURS") return;
    const id = window.setInterval(() => {
      setProgression((prev) => {
        if (!prev) return prev;
        const actuel = prev.pourcentage ?? prev.actuel ?? 0;
        const plafond = etapeCourante?.startsWith("import:")
          ? 68
          : etapeCourante === "synthese"
            ? 87
            : etapeCourante === "agregation"
              ? 54
              : 92;
        if (actuel >= plafond) return prev;
        const suivant = Math.min(plafond, actuel + 1);
        return {
          ...prev,
          actuel: suivant,
          pourcentage: suivant,
        };
      });
    }, 1200);
    return () => window.clearInterval(id);
  }, [dialogActualiser, etatActualisation, etapeCourante]);

  useEffect(() => {
    void chargerPg();
  }, [chargerPg]);

  useEffect(() => {
    if (periodeId == null) return;
    if (etat !== "pret" && etat !== "erreur" && etat !== "vide") return;
    if (periodeDejaChargeeRef.current === periodeId) return;
    periodeDejaChargeeRef.current = periodeId;
    void chargerPg();
  }, [periodeId, etat, chargerPg]);

  // Pas de données PG → ouvrir automatiquement le dialog Actualiser (une fois / plage).
  // Sauf si le référentiel comptes est vide (extraction impossible).
  useEffect(() => {
    if (etat !== "vide" || !pageCode || !plageCle) return;
    if (blocageComptes) return;
    if (dialogActualiser || enChargement) return;
    const cle = `${pageCode}|${plageCle}`;
    if (autoActualiserCleRef.current === cle) return;
    autoActualiserCleRef.current = cle;
    void executerActualiser();
  }, [
    etat,
    pageCode,
    plageCle,
    dialogActualiser,
    enChargement,
    executerActualiser,
    blocageComptes,
  ]);

  const fermerDialogActualiser = useCallback(() => {
    ++generatrice.current;
    setDialogActualiser(false);
    setEnChargement(false);
    setProgression(null);
    setValidationEnCours(false);
    // Si toujours vide, ne pas relancer auto immédiatement (l’utilisateur a fermé).
    if (pageCode && plageCle) {
      autoActualiserCleRef.current = `${pageCode}|${plageCle}`;
    }
  }, [pageCode, plageCle]);

  return {
    etat,
    enChargement,
    synchroEnCours: dialogActualiser,
    pageCode,
    presets: [],
    statutGlobal: null,
    mode: payload ? "enregistre" : null,
    progression,
    etapeCourante,
    etapes,
    message,
    blocageComptes,
    extraitLe,
    payload,
    dialogActualiser,
    etatActualisation,
    resultatActualisation,
    validationEnCours,
    fermerDialogActualiser,
    validerEnregistrement: (opts?: { force?: boolean }) =>
      void validerEnregistrement(opts),
    rafraichir: () => void executerActualiser(),
    recharger: () => void executerActualiser(),
    relireOracle: () => void executerActualiser({ relireOracle: true }),
    remplacerParOracle: () => void executerActualiser(),
  };
}
