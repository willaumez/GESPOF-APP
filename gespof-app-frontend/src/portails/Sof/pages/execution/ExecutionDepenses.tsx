import { useCallback, useEffect, useMemo, useState } from "react";
import { Download, Loader2 } from "lucide-react";
import { Link, useNavigate, useSearchParams } from "react-router-dom";
import { toast } from "sonner";
import {
  obtenirExecutionControles,
  obtenirExecutionMissions,
  obtenirExecutionTitres,
  obtenirExecutionTitresNatures,
  obtenirHorsOrdonnances,
  telechargerExecutionDepensesXlsx,
  type EtatChaineExecution,
} from "@/portails/Sof/api/execution";
import {
  SofEtatTablePage,
  type ColonneEtat,
} from "@/portails/Sof/components/SofEtatTablePage";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import {
  SofPageSizeSelect,
  SofTablePager,
} from "@/portails/Sof/components/SofTablePager";
import { usePeriode } from "@/portails/Sof/hooks/PeriodeContext";
import { formatMontant } from "@/shared/lib/format";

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
  { key: "code", label: "Clé", mono: true, width: "90px" },
  { key: "libelle", label: "Libellé" },
  { key: "dotation", label: "Dotation", align: "r", montant: true },
  { key: "ordonne", label: "Ordonnancé", align: "r", montant: true },
  { key: "pct_ord", label: "% ord.", align: "r", mono: true, width: "70px" },
  { key: "regl_ex", label: "Réglé ex.", align: "r", montant: true },
  { key: "pct_regl_ex", label: "% régl.ex", align: "r", mono: true, width: "80px" },
  { key: "restes_ex", label: "Restes ex.", align: "r", montant: true },
  { key: "instances_ant", label: "Inst. ant.", align: "r", montant: true },
  { key: "regl_ant", label: "Réglé ant.", align: "r", montant: true },
  { key: "pct_regl_ant", label: "% régl.ant", align: "r", mono: true, width: "80px" },
  { key: "restes_ant", label: "Restes ant.", align: "r", montant: true },
  { key: "total_reglements", label: "Total régl.", align: "r", montant: true },
];

const COLS_HORS: ColonneEtat[] = [
  { key: "ordonnance", label: "Ordonnance", mono: true },
  { key: "date", label: "Date", mono: true, width: "100px" },
  { key: "beneficiaire", label: "Bénéficiaire" },
  { key: "titre", label: "Titre", mono: true, width: "60px" },
  { key: "montant", label: "Montant", align: "r", montant: true },
];

const COLS_CTRL: ColonneEtat[] = [
  { key: "code", label: "Code", mono: true, width: "110px" },
  { key: "niveau", label: "Niveau", mono: true, width: "120px" },
  { key: "message", label: "Message" },
];

function estOnglet(v: string | null): v is OngletId {
  return ONGLETS.some((o) => o.id === v);
}

function mapLignesExec(
  raw: Array<Record<string, string | number | null | boolean>>,
): Array<Record<string, string | number | null>> {
  return raw.map((l) => ({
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
    _fw: l._fw === 1 || l.bloc === "total" ? 1 : 0,
  }));
}

export default function Page() {
  const navigate = useNavigate();
  const [searchParams, setSearchParams] = useSearchParams();
  const { periodeSof } = usePeriode();

  const ongletParam = searchParams.get("onglet");
  const onglet: OngletId = estOnglet(ongletParam)
    ? ongletParam
    : "titres-natures";

  const [lignes, setLignes] = useState<
    Array<Record<string, string | number | null>>
  >([]);
  /** Liste complète (pagination locale) — onglet Contrôles. */
  const [lignesControles, setLignesControles] = useState<
    Array<Record<string, string | number | null>>
  >([]);
  const [sousTitre, setSousTitre] = useState<string>();
  const [manques, setManques] = useState<string[]>([]);
  /** Chaînes dépenses (avances, crédits délégués) non calculées pour un mois au moins. */
  const [chaines, setChaines] = useState<EtatChaineExecution[]>([]);
  const [bandeauSources, setBandeauSources] = useState<string>("");
  const [chargement, setChargement] = useState(true);
  const [rechargement, setRechargement] = useState(false);
  const [exportEnCours, setExportEnCours] = useState(false);
  const [page, setPage] = useState(1);
  const [pageSize, setPageSize] = useState(50);
  const [pages, setPages] = useState(0);
  const [kpisHors, setKpisHors] = useState<{
    nb: number;
    part: string;
    total: string;
  } | null>(null);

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

  const appliquerSources = useCallback(
    (
      sources?: Record<
        string,
        {
          nombre?: number;
          total?: string;
          extrait_le?: string | null;
        }
      >,
      manquesRep?: string[],
    ) => {
      setManques(manquesRep ?? []);
      const parts: string[] = [];
      for (const [k, s] of Object.entries(sources ?? {})) {
        if (s.nombre != null) {
          parts.push(
            `${k}: ${s.nombre.toLocaleString("fr-FR")} l.${s.total != null ? ` · ${formatMontant(Number(s.total) || 0)}` : ""}`,
          );
        }
      }
      setBandeauSources(parts.join(" · "));
    },
    [],
  );

  const charger = useCallback(
    async (force = false, pageCible = page, taille = pageSize) => {
      setChargement(true);
      const periodeId = periodeSof?.id ?? null;
      try {
        // Backend : XRGV ∥ XLOP (workers) + cache résultat 30 min. Timeout long côté client.
        if (onglet === "titres-natures") {
          const data = await obtenirExecutionTitresNatures(periodeId, force);
          appliquerSources(data.sources, data.manques);
          setChaines(data.chaines ?? []);
          setLignesControles([]);
          setLignes(mapLignesExec(data.lignes));
          setPages(0);
          setSousTitre(
            data.manques?.length
              ? data.manques.join(" · ")
              : `${data.lignes.length} lignes`,
          );
          setKpisHors(null);
        } else if (onglet === "titres") {
          const data = await obtenirExecutionTitres(periodeId, force);
          appliquerSources(data.sources, data.manques);
          setChaines(data.chaines ?? []);
          setLignesControles([]);
          setLignes(mapLignesExec(data.lignes));
          setPages(0);
          const neg = data.nb_restes_negatifs ?? 0;
          setSousTitre(
            [
              data.note,
              neg > 0 ? `${neg} reste(s) négatif(s) signalé(s)` : null,
            ]
              .filter(Boolean)
              .join(" · ") || `${data.lignes.length} lignes`,
          );
          setKpisHors(null);
        } else if (onglet === "missions") {
          const data = await obtenirExecutionMissions(periodeId, force);
          appliquerSources(data.sources, data.manques);
          setChaines(data.chaines ?? []);
          setLignesControles([]);
          setLignes(mapLignesExec(data.lignes));
          setPages(0);
          setSousTitre(
            data.hors_lf?.length
              ? `${data.hors_lf.length} couple(s) hors LF`
              : `${data.lignes.length} lignes`,
          );
          setKpisHors(null);
        } else if (onglet === "hors-ordonnances") {
          const data = await obtenirHorsOrdonnances(periodeId, {
            page: pageCible,
            pageSize: taille,
            force,
          });
          appliquerSources(data.sources, data.manques);
          setLignesControles([]);
          // SPEC §5.1 : sans sources (XRGV/XLOP/RAP), pas de KPI trompeur.
          if (!data.kpis) {
            setLignes([]);
            setPages(0);
            setKpisHors(null);
            setSousTitre(
              data.manques?.length
                ? `${data.manques.join(" · ")} — Imports / Paramétrage RAP`
                : "Sources manquantes",
            );
          } else {
            setLignes(
              data.lignes.map((l) => ({
                ordonnance: String(l.ordonnance ?? ""),
                date: String(l.date ?? "—"),
                beneficiaire: String(l.beneficiaire ?? "—"),
                titre: String(l.titre ?? "—"),
                montant: Number(l.montant) || 0,
              })),
            );
            setPages(data.pages);
            setKpisHors({
              nb: data.kpis.nb_lignes,
              part: String(data.kpis.part_pct),
              total: String(data.kpis.total_hors),
            });
            setSousTitre(
              `${data.kpis.nb_lignes.toLocaleString("fr-FR")} lignes · ${data.kpis.part_pct} % des règlements · ${formatMontant(Number(data.kpis.total_hors) || 0)}`,
            );
          }
        } else {
          const data = await obtenirExecutionControles(periodeId, force);
          appliquerSources(data.sources, data.manques);
          setChaines(data.chaines ?? []);
          const mapped = data.controles.map((c) => ({
            code: c.code,
            niveau: c.niveau,
            message: c.message,
          }));
          setLignesControles(mapped);
          setLignes([]);
          setPages(
            mapped.length === 0 ? 0 : Math.ceil(mapped.length / taille),
          );
          setSousTitre(
            data.manques?.length
              ? data.manques.join(" · ")
              : `${data.controles.length} contrôle(s)`,
          );
          setKpisHors(null);
        }
      } catch (e) {
        toast.error(e instanceof Error ? e.message : "Chargement impossible.");
        setLignes([]);
        setLignesControles([]);
        setPages(0);
        setSousTitre(undefined);
      } finally {
        setChargement(false);
        setRechargement(false);
      }
    },
    [appliquerSources, onglet, periodeSof?.id],
  );

  // Rechargement métier (onglet / période) — repart de la page 1.
  useEffect(() => {
    setLignes([]);
    setLignesControles([]);
    setPage(1);
    void charger(false, 1, pageSize);
    // pageSize hors deps : changement de taille géré via SofPageSizeSelect
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [charger]);

  // Contrôles : pagination locale — recalcul du nombre de pages.
  useEffect(() => {
    if (onglet !== "controles") return;
    const total =
      lignesControles.length === 0
        ? 0
        : Math.ceil(lignesControles.length / pageSize);
    setPages(total);
    if (total > 0 && page > total) {
      setPage(total);
    }
  }, [onglet, lignesControles.length, page, pageSize]);

  const allerPage = (p: number) => {
    setPage(p);
    if (onglet === "hors-ordonnances") {
      void charger(false, p, pageSize);
    }
  };

  const changerTaillePage = (n: number) => {
    setPageSize(n);
    setPage(1);
    if (onglet === "hors-ordonnances") {
      void charger(false, 1, n);
    }
  };

  const lignesAffichees = useMemo(() => {
    if (onglet !== "controles") return lignes;
    const debut = (page - 1) * pageSize;
    return lignesControles.slice(debut, debut + pageSize);
  }, [onglet, lignes, lignesControles, page, pageSize]);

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
        onRecharger={() => {
          setRechargement(true);
          void charger(true, page, pageSize);
        }}
        rechargementEnCours={rechargement || chargement}
        messageSync={bandeauSources || null}
        onImporter={() => navigate("/sof/imports/extractions")}
        importDisabled={chargement}
        actions={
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
        }
      />

      {manques.length > 0 ? (
        <div className="rounded-lg border border-[#f59e0b]/40 bg-[#fffbeb] px-3.5 py-2.5 text-[12.5px] text-[#92400e]">
          {manques.map((m) => (
            <div key={m}>{m}</div>
          ))}
        </div>
      ) : null}

      {chaines.filter((c) => !c.calcule).map((c) => (
        <div
          key={c.cle}
          role="status"
          data-testid={`chaine-${c.cle}`}
          className="flex flex-wrap items-center gap-x-2 rounded-lg border border-[#f59e0b]/40 bg-[#fffbeb] px-3.5 py-2.5 text-[12.5px] text-[#92400e]"
        >
          <span>{c.message ?? `${c.libelle} : chaîne non calculée pour ce mois.`}</span>
          <Link to={c.lien} className="font-semibold text-[#1e6650] underline">
            Traitement du mois
          </Link>
        </div>
      ))}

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

      {chargement ? (
        <div className="flex min-h-[200px] items-center justify-center gap-2 text-[13px] text-[#64748b]">
          <Loader2 size={16} className="animate-spin" /> Chargement…
        </div>
      ) : (
        <SofEtatTablePage
          config={{
            masquerEntete: true,
            titre: meta.label,
            titreCarte: meta.label,
            description: meta.description,
            colonnes,
            lignes: lignesAffichees,
            sousTitre,
            totalKeys: onglet === "hors-ordonnances" ? ["montant"] : undefined,
            headRight: paginationActive ? (
              <div className="flex flex-wrap items-center gap-2">
                <SofPageSizeSelect
                  value={pageSize}
                  onChange={changerTaillePage}
                  disabled={chargement}
                />
                <SofTablePager
                  page={page}
                  pages={pages}
                  onPage={allerPage}
                  disabled={chargement}
                />
              </div>
            ) : undefined,
            pied:
              paginationActive && pages > 1 ? (
                <SofTablePager
                  page={page}
                  pages={pages}
                  onPage={allerPage}
                  disabled={chargement}
                />
              ) : undefined,
          }}
        />
      )}
    </div>
  );
}
