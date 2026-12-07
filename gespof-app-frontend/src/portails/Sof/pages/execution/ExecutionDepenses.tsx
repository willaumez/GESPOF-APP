import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { Download, Loader2 } from "lucide-react";
import { useNavigate, useSearchParams } from "react-router-dom";
import { useQueryClient } from "@tanstack/react-query";
import { toast } from "sonner";
import {
  lancerProductionExecutionDepenses,
  obtenirProductionExecutionDepenses,
  telechargerExecutionDepensesXlsx,
  telechargerProductionExecutionDepenses,
} from "@/portails/Sof/api/execution/execution";
import { clesExecution } from "@/portails/Sof/api/execution/keys";
import {
  useHistoriqueProductionsDepensesQuery,
  useOngletExecutionQuery,
  type ResultatOngletExecution,
} from "@/portails/Sof/api/execution/queries";
import { useToastErreurRequete } from "@/shared/hooks/useToastErreurRequete";
import {
  estAnnulation,
  estProductionTerminee,
  libelleProgression,
  suivreJob,
} from "@/portails/Sof/lib/suivi-job";
import { useAuth } from "@/shared/hooks/use-auth";
import {
  SofEtatTablePage,
  type ColonneEtat,
} from "@/portails/Sof/components/SofEtatTablePage";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { SofOraclePageChrome } from "@/portails/Sof/components/SofOraclePageChrome";
import {
  SofPageSizeSelect,
  SofTablePager,
} from "@/portails/Sof/components/SofTablePager";
import { useDonneesOracle } from "@/portails/Sof/hooks/useDonneesOracle";
import { usePeriode } from "@/portails/Sof/hooks/PeriodeContext";
import { formatMontant } from "@/shared/lib/format";

const PRESETS_EXEC = [
  "dc-xrgv",
  "dc-xlop",
  "ig-avances-etat",
  "ig-avances-postes",
  "ig-cdel-4742",
];

const ONGLETS = [
  {
    id: "titres-natures",
    label: "Titres et natures",
    description: "Titre × grande nature — dotation, ordonnancé, règlements, restes.",
  },
  {
    id: "missions",
    label: "Missions et programmes",
    description: "Agrégation mission × programme (union LF ∪ ordonnances ∪ règlements ∪ RAP).",
  },
  {
    id: "titres",
    label: "Titres",
    description: "Par titre budgétaire, avec blocs avances / CDEL / agences / ajustements.",
  },
  {
    id: "hors-ordonnances",
    label: "Hors ordonnances",
    description: "Règlements absents à la fois des RAP antérieurs et des ordonnances visées.",
  },
  {
    id: "controles",
    label: "Contrôles",
    description: "Sources manquantes, couples hors LF, restes négatifs, écart SROT.",
  },
] as const;

type OngletId = (typeof ONGLETS)[number]["id"];

const COLS_EXEC: ColonneEtat[] = [
  {
    key: "libelle",
    label: "Libellé",
    sticky: true,
    fitContent: true,
  },
  { key: "dotation", label: "Dotation", align: "r", montant: true, minWidth: 132 },
  { key: "ordonne", label: "Ordonnancé", align: "r", montant: true, minWidth: 132 },
  { key: "pct_ord", label: "% Ord", align: "r", mono: true, minWidth: 84 },
  { key: "regl_ex", label: "Règl. sur Ex.", align: "r", montant: true, minWidth: 132 },
  { key: "pct_regl_ex", label: "% Règ. Ex", align: "r", mono: true, minWidth: 96 },
  { key: "restes_ex", label: "Restes sur Ex.", align: "r", montant: true, minWidth: 132 },
  { key: "instances_ant", label: "Instances / Ant.", align: "r", montant: true, minWidth: 140 },
  { key: "regl_ant", label: "Règl. / Ant.", align: "r", montant: true, minWidth: 132 },
  { key: "pct_regl_ant", label: "% Règ. Ant", align: "r", mono: true, minWidth: 96 },
  { key: "restes_ant", label: "Restes / Ant.", align: "r", montant: true, minWidth: 132 },
  { key: "total_reglements", label: "Total règlements", align: "r", montant: true, minWidth: 148 },
];

const COLS_HORS: ColonneEtat[] = [
  { key: "ordonnance", label: "Ordonnance", mono: true, minWidth: 140 },
  { key: "date", label: "Date", mono: true, minWidth: 110 },
  { key: "beneficiaire", label: "Bénéficiaire", minWidth: 200 },
  { key: "titre", label: "Titre", mono: true, minWidth: 72 },
  { key: "montant", label: "Montant", align: "r", montant: true, minWidth: 140 },
];

const COLS_CTRL: ColonneEtat[] = [
  { key: "code", label: "Code", mono: true, minWidth: 130 },
  { key: "niveau", label: "Niveau", mono: true, minWidth: 130 },
  { key: "message", label: "Message", minWidth: 320 },
];

function estOnglet(v: string | null): v is OngletId {
  return ONGLETS.some((o) => o.id === v);
}

function niveauLigneExec(
  l: Record<string, string | number | null | boolean>,
): number {
  const code = String(l.code ?? "");
  if (
    l.est_titre === true ||
    l.est_total === true ||
    l.bloc === "total" ||
    l.bloc === "complement" ||
    code === "TOTAL" ||
    code.startsWith("MIS_")
  ) {
    return 0;
  }
  // Nature sous titre, ou programme sous mission (les titres sont déjà sortis plus haut).
  if (l.g_nat != null && l.g_nat !== "") {
    return 1;
  }
  if (String(l.prog ?? "").trim() !== "") {
    return 1;
  }
  return 0;
}

function mapLignesExec(
  raw: Array<Record<string, string | number | null | boolean>>,
): Array<Record<string, string | number | null>> {
  return raw.map((l) => {
    const fw =
      l._fw === 1 ||
      l.bloc === "total" ||
      l.est_titre === true ||
      l.est_total === true
        ? 1
        : 0;
    return {
      code: String(l.code ?? ""),
      libelle: String(l.libelle ?? ""),
      dotation: Number(l.dotation) || 0,
      ordonne: Number(l.ordonne) || 0,
      pct_ord: l.pct_ord != null ? `${l.pct_ord} %` : "—",
      regl_ex: Number(l.regl_ex) || 0,
      pct_regl_ex: l.pct_regl_ex != null ? `${l.pct_regl_ex} %` : "—",
      restes_ex: Number(l.restes_ex) || 0,
      instances_ant: Number(l.instances_ant) || 0,
      regl_ant: Number(l.regl_ant) || 0,
      pct_regl_ant: l.pct_regl_ant != null ? `${l.pct_regl_ant} %` : "—",
      restes_ant: Number(l.restes_ant) || 0,
      total_reglements: Number(l.total_reglements) || 0,
      _fw: fw,
      _niveau: niveauLigneExec(l),
    };
  });
}

type LigneTableau = Record<string, string | number | null>;

/** Référence stable (évite de recalculer les mémos à chaque rendu). */
const AUCUNE_LIGNE: LigneTableau[] = [];

/** Ce que la page affiche pour un onglet, dérivé de la réponse brute de l'API. */
type VueOnglet = {
  lignes: LigneTableau[];
  /** Liste complète (pagination locale) — onglet Contrôles. */
  lignesControles: LigneTableau[];
  /** Nombre de pages calculé par le serveur (onglet hors-ordonnances). */
  pagesServeur: number;
  sousTitre?: string;
  kpisHors: { nb: number; part: string; total: string } | null;
  manques: string[];
  bandeauSources: string;
};

const VUE_VIDE: VueOnglet = {
  lignes: [],
  lignesControles: [],
  pagesServeur: 0,
  sousTitre: undefined,
  kpisHors: null,
  manques: [],
  bandeauSources: "",
};

function resumerSources(
  sources?: Record<
    string,
    { nombre?: number; total?: string; extrait_le?: string | null }
  >,
): string {
  const parts: string[] = [];
  for (const [, s] of Object.entries(sources ?? {})) {
    const lib = (s as { libelle?: string }).libelle ?? "";
    const err = (s as { erreur?: string }).erreur;
    const lien = (s as { lien?: string | null }).lien;
    if (err) {
      parts.push(`${lib || "Source"} manquante${lien ? ` → ${lien}` : ""}`);
      continue;
    }
    if (s.nombre != null) {
      const heure = s.extrait_le
        ? new Date(s.extrait_le).toLocaleString("fr-FR", {
            day: "2-digit",
            month: "2-digit",
            hour: "2-digit",
            minute: "2-digit",
          })
        : null;
      parts.push(
        `${lib || "Source"}: ${s.nombre.toLocaleString("fr-FR")} l.${s.total != null ? ` · ${formatMontant(Number(s.total) || 0)}` : ""}${heure ? ` · ${heure}` : ""}`,
      );
    }
  }
  return parts.join(" · ");
}

function vueOnglet(resultat: ResultatOngletExecution | undefined): VueOnglet {
  if (!resultat) return VUE_VIDE;

  switch (resultat.onglet) {
    case "titres-natures": {
      const data = resultat.donnees;
      return {
        ...VUE_VIDE,
        manques: data.manques ?? [],
        bandeauSources: resumerSources(data.sources),
        lignes: mapLignesExec(data.lignes),
        sousTitre: data.manques?.length
          ? data.manques.join(" · ")
          : `${data.lignes.length} lignes`,
      };
    }
    case "titres": {
      const data = resultat.donnees;
      const neg = data.nb_restes_negatifs ?? 0;
      return {
        ...VUE_VIDE,
        manques: data.manques ?? [],
        bandeauSources: resumerSources(data.sources),
        lignes: mapLignesExec(data.lignes),
        sousTitre:
          neg > 0
            ? `${data.lignes.length} lignes · ${neg} reste(s) négatif(s) signalé(s)`
            : `${data.lignes.length} lignes`,
      };
    }
    case "missions": {
      const data = resultat.donnees;
      return {
        ...VUE_VIDE,
        manques: data.manques ?? [],
        bandeauSources: resumerSources(data.sources),
        lignes: mapLignesExec(data.lignes),
        sousTitre: data.hors_lf?.length
          ? `${data.hors_lf.length} couple(s) hors LF`
          : `${data.lignes.length} lignes`,
      };
    }
    case "hors-ordonnances": {
      const data = resultat.donnees;
      const base = {
        ...VUE_VIDE,
        manques: data.manques ?? [],
        bandeauSources: resumerSources(data.sources),
      };
      // SPEC §5.1 : sans sources (XRGV/XLOP/RAP), pas de KPI trompeur.
      if (!data.kpis) {
        return {
          ...base,
          sousTitre: data.manques?.length
            ? `${data.manques.join(" · ")} — Imports / Paramétrage RAP`
            : "Sources manquantes",
        };
      }
      return {
        ...base,
        lignes: data.lignes.map((l) => ({
          ordonnance: String(l.ordonnance ?? ""),
          date: String(l.date ?? "—"),
          beneficiaire: String(l.beneficiaire ?? "—"),
          titre: String(l.titre ?? "—"),
          montant: Number(l.montant) || 0,
        })),
        pagesServeur: data.pages,
        kpisHors: {
          nb: data.kpis.nb_lignes,
          part: String(data.kpis.part_pct),
          total: String(data.kpis.total_hors),
        },
        sousTitre: `${data.kpis.nb_lignes.toLocaleString("fr-FR")} lignes · ${data.kpis.part_pct} % des règlements · ${formatMontant(Number(data.kpis.total_hors) || 0)} FCFA`,
      };
    }
    case "controles": {
      const data = resultat.donnees;
      return {
        ...VUE_VIDE,
        manques: data.manques ?? [],
        bandeauSources: resumerSources(data.sources),
        lignesControles: data.controles.map((c) => ({
          code: c.code,
          niveau: c.niveau,
          message: c.message,
        })),
        sousTitre: data.manques?.length
          ? data.manques.join(" · ")
          : `${data.controles.length} contrôle(s)`,
      };
    }
  }
}

export default function Page() {
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const [searchParams, setSearchParams] = useSearchParams();
  const { periodeSof, exerciceSof, contexteRequetes } = usePeriode();
  const { hasAnyRole } = useAuth();
  const chef = hasAnyRole(["CHEF_SOF"]);

  const ongletParam = searchParams.get("onglet");
  const onglet: OngletId = estOnglet(ongletParam)
    ? ongletParam
    : "titres-natures";

  const [exportEnCours, setExportEnCours] = useState(false);
  const [page, setPage] = useState(1);
  const [pageSize, setPageSize] = useState(50);
  const [prodBusy, setProdBusy] = useState(false);

  // Changement de période : retour à la première page (motif « réinitialiser pendant le rendu »).
  const [contexteVu, setContexteVu] = useState(contexteRequetes);
  if (contexteVu !== contexteRequetes) {
    setContexteVu(contexteRequetes);
    setPage(1);
  }

  const paginationActive =
    onglet === "hors-ordonnances" || onglet === "controles";

  useEffect(() => {
    if (!ongletParam || !estOnglet(ongletParam)) {
      setSearchParams(
        (prev) => {
          const next = new URLSearchParams(prev);
          next.set("onglet", "titres-natures");
          return next;
        },
        { replace: true },
      );
    }
  }, [ongletParam, setSearchParams]);

  // --- Historique des productions (relu toutes les 2,5 s tant qu'une production tourne) ---
  const annee = exerciceSof?.annee ?? null;
  const historique = useHistoriqueProductionsDepensesQuery(annee, !prodBusy);
  const histoProd = historique.data?.productions ?? [];
  const rafraichirHistorique = useCallback(
    () =>
      queryClient.invalidateQueries({
        queryKey: clesExecution.productionsDepenses(contexteRequetes, annee),
      }),
    [queryClient, contexteRequetes, annee],
  );

  // Le suivi s'arrête si on quitte la page ; la production continue côté serveur (worker).
  const suiviProdRef = useRef<AbortController | null>(null);
  useEffect(() => () => suiviProdRef.current?.abort(), []);

  const lancerProduction = async () => {
    setProdBusy(true);
    suiviProdRef.current?.abort();
    const controleur = new AbortController();
    suiviProdRef.current = controleur;
    let toastId: string | number | undefined;
    try {
      const cree = await lancerProductionExecutionDepenses(periodeSof?.id ?? null);
      void rafraichirHistorique();
      toastId = toast.loading(`Situation d’exécution : ${libelleProgression(cree)}`);
      const fin = await suivreJob({
        lire: () => obtenirProductionExecutionDepenses(cree.id),
        estTermine: estProductionTerminee,
        surProgression: (p) =>
          toast.loading(`Situation d’exécution : ${libelleProgression(p)}`, {
            id: toastId,
          }),
        signal: controleur.signal,
      });
      toast.dismiss(toastId);
      if (fin.etat_job === "OK") {
        toast.success("Situation produite.");
      } else {
        toast.error(
          (fin.erreur ?? [fin.message_job ?? "Production en échec."]).join(" · "),
        );
      }
      void rafraichirHistorique();
    } catch (e) {
      if (toastId !== undefined) toast.dismiss(toastId);
      if (estAnnulation(e)) return; // page quittée : la production continue côté serveur
      toast.error(e instanceof Error ? e.message : "Production impossible.");
    } finally {
      setProdBusy(false);
    }
  };

  // --- Instantané Oracle / PostgreSQL de la page (hook partagé useDonneesOracle) ---
  // Premier chargement : les requêtes d'onglet partent d'elles-mêmes (et profitent du cache).
  // Ensuite (Actualiser + Valider, Recharger) : les onglets de la période sont relus.
  const instantaneDejaCharge = useRef(false);
  const oracle = useDonneesOracle(
    PRESETS_EXEC,
    async (payload) => {
      if (!instantaneDejaCharge.current) {
        instantaneDejaCharge.current = true;
        return;
      }
      if (payload !== null) {
        await queryClient.invalidateQueries({
          queryKey: clesExecution.depenses(contexteRequetes),
        });
      }
    },
    { pageCode: "execution.depenses" },
  );

  // --- Données de l'onglet (TanStack Query) ---
  const instantanePret = oracle.etat === "pret" || oracle.etat === "erreur";
  const requete = useOngletExecutionQuery(
    onglet === "hors-ordonnances"
      ? { onglet, page, taille: pageSize }
      : { onglet },
    instantanePret,
  );
  useToastErreurRequete(requete.error, "Chargement impossible.");

  const vue = useMemo(() => vueOnglet(requete.data), [requete.data]);
  const sansDonnees = oracle.etat === "vide";
  const lignes = sansDonnees ? AUCUNE_LIGNE : vue.lignes;
  const lignesControles = sansDonnees ? AUCUNE_LIGNE : vue.lignesControles;
  const sousTitre = sansDonnees
    ? "Aucune donnée enregistrée — Actualiser."
    : vue.sousTitre;
  const manques = sansDonnees ? [] : vue.manques;
  const bandeauSources = sansDonnees ? "" : vue.bandeauSources;
  const kpisHors = sansDonnees ? null : vue.kpisHors;
  // Chargement initial (instantané ou onglet) ; un rafraîchissement garde le tableau affiché.
  const chargement = !sansDonnees && (!instantanePret || requete.isLoading);

  // Pagination : serveur (hors-ordonnances) ou locale (contrôles).
  const pages =
    onglet === "controles"
      ? lignesControles.length === 0
        ? 0
        : Math.ceil(lignesControles.length / pageSize)
      : onglet === "hors-ordonnances"
        ? vue.pagesServeur
        : 0;
  const pageAffichee =
    onglet === "controles" && pages > 0 ? Math.min(page, pages) : page;

  const allerPage = (p: number) => setPage(p);

  const changerTaillePage = (n: number) => {
    setPageSize(n);
    setPage(1);
  };

  const lignesAffichees = useMemo(() => {
    if (onglet !== "controles") return lignes;
    const debut = (pageAffichee - 1) * pageSize;
    return lignesControles.slice(debut, debut + pageSize);
  }, [onglet, lignes, lignesControles, pageAffichee, pageSize]);

  const meta = useMemo(
    () => ONGLETS.find((o) => o.id === onglet) ?? ONGLETS[0],
    [onglet],
  );

  const colonnes =
    onglet === "hors-ordonnances"
      ? COLS_HORS
      : onglet === "controles"
        ? COLS_CTRL
        : COLS_EXEC;

  return (
    <div className="flex flex-col gap-6">
      <SofPageHeader
        title="Exécution des dépenses"
        description={meta.description}
        onRecharger={() => oracle.recharger()}
        rechargementEnCours={requete.isFetching || oracle.enChargement}
        synchroEnCours={oracle.synchroEnCours}
        extraitLe={oracle.extraitLe}
        messageSync={bandeauSources || oracle.message || null}
        onImporter={() => navigate("/sof/imports/extractions")}
        importDisabled={chargement || oracle.enChargement}
        actions={
          <div className="flex flex-wrap items-center gap-2">
            {chef ? (
              <button
                type="button"
                disabled={prodBusy || chargement}
                onClick={() => void lancerProduction()}
                className="inline-flex h-[38px] items-center gap-1.5 rounded-md px-3.5 text-[13.5px] font-semibold text-white disabled:opacity-50"
                style={{
                  background:
                    "linear-gradient(180deg, #2a7f62 0%, #1e6650 100%)",
                }}
              >
                {prodBusy ? (
                  <Loader2 className="size-4 animate-spin" />
                ) : null}
                Produire la situation
              </button>
            ) : null}
            <button
              type="button"
              disabled={exportEnCours || chargement}
              onClick={() => {
                setExportEnCours(true);
                telechargerExecutionDepensesXlsx(periodeSof?.id ?? null)
                  .then(() => toast.success("Export Excel téléchargé."))
                  .catch((e) =>
                    toast.error(
                      e instanceof Error ? e.message : "Export impossible.",
                    ),
                  )
                  .finally(() => setExportEnCours(false));
              }}
              className="inline-flex h-[38px] items-center gap-1.5 rounded-md border border-[#cbd5e1] bg-white px-3.5 text-[13.5px] font-semibold text-[#0f172a] hover:brightness-95 disabled:opacity-50"
            >
              {exportEnCours ? (
                <Loader2 className="size-4 animate-spin" />
              ) : (
                <Download className="size-4" />
              )}
              Exporter .xlsx
            </button>
          </div>
        }
      />

      <SofOraclePageChrome oracle={oracle}>
      {manques.length > 0 ? (
        <div className="rounded-lg border border-[#f59e0b]/40 bg-[#fffbeb] px-3.5 py-2.5 text-[12.5px] text-[#92400e]">
          {manques.map((m) => (
            <div key={m}>{m}</div>
          ))}
        </div>
      ) : null}

      {histoProd.length > 0 ? (
        <div className="rounded-xl border border-[#e2e8f0] bg-white px-4 py-3">
          <p className="m-0 mb-2 text-[12.5px] font-semibold text-[#0f172a]">
            Historique des productions
          </p>
          <ul className="m-0 list-none space-y-1.5 p-0">
            {histoProd.slice(0, 5).map((p) => (
              <li
                key={p.id}
                className="flex flex-wrap items-center justify-between gap-2 text-[12.5px] text-[#475569]"
              >
                <span>
                  v{p.version} · {p.date_valeur} · {p.etat_job} ·{" "}
                  {p.statut}
                </span>
                {p.fichier_excel && p.etat_job === "OK" ? (
                  <button
                    type="button"
                    className="text-[#1e6650] underline"
                    onClick={() => {
                      telechargerProductionExecutionDepenses(p.id).catch((e) =>
                        toast.error(
                          e instanceof Error ? e.message : "Téléchargement impossible.",
                        ),
                      );
                    }}
                  >
                    Excel
                  </button>
                ) : null}
              </li>
            ))}
          </ul>
        </div>
      ) : null}

      {kpisHors ? (
        <div className="flex flex-wrap gap-3 text-[12.5px] text-[#475569]">
          <span className="rounded-md border border-[#e2e8f0] bg-white px-3 py-1.5">
            Lignes hors :{" "}
            <strong className="text-[#0f172a]">
              {kpisHors.nb.toLocaleString("fr-FR")}
            </strong>
          </span>
          <span className="rounded-md border border-[#e2e8f0] bg-white px-3 py-1.5">
            Part : <strong className="text-[#0f172a]">{kpisHors.part} %</strong>
          </span>
          <span className="rounded-md border border-[#e2e8f0] bg-white px-3 py-1.5">
            Total :{" "}
            <strong className="text-[#0f172a]">
              {formatMontant(Number(kpisHors.total) || 0)}
            </strong>
          </span>
        </div>
      ) : null}

      <div className="flex flex-wrap gap-1 border-b border-[#e2e8f0]">
        {ONGLETS.map((t) => (
          <button
            key={t.id}
            type="button"
            onClick={() => {
              setPage(1);
              setSearchParams(
                (prev) => {
                  const next = new URLSearchParams(prev);
                  next.set("onglet", t.id);
                  return next;
                },
                { replace: true },
              );
            }}
            className="px-3.5 py-2 text-[13.5px] font-medium"
            style={{
              color: onglet === t.id ? "#1e6650" : "#64748b",
              borderBottom:
                onglet === t.id ? "2px solid #2a7f62" : "2px solid transparent",
            }}
          >
            {t.label}
          </button>
        ))}
      </div>

      <SofEtatTablePage
        config={{
          masquerEntete: true,
          chargement,
          titre: meta.label,
          titreCarte: meta.label,
          description: meta.description,
          colonnes,
          lignes: lignesAffichees,
          sousTitre,
          sousTitreInline: true,
          totalKeys: onglet === "hors-ordonnances" ? ["montant"] : undefined,
          headRight: paginationActive ? (
            <div className="flex flex-wrap items-center gap-2">
              <SofPageSizeSelect
                value={pageSize}
                onChange={changerTaillePage}
                disabled={chargement}
              />
              <SofTablePager
                page={pageAffichee}
                pages={pages}
                onPage={allerPage}
                disabled={chargement}
              />
            </div>
          ) : undefined,
          pied:
            paginationActive && pages > 1 ? (
              <SofTablePager
                page={pageAffichee}
                pages={pages}
                onPage={allerPage}
                disabled={chargement}
              />
            ) : undefined,
        }}
      />
      </SofOraclePageChrome>
    </div>
  );
}
