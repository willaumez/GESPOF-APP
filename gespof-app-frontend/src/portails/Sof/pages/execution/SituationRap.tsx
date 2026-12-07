import { useCallback, useEffect, useMemo, useState } from "react";
import { Columns3, Download, RefreshCw } from "lucide-react";
import { Link } from "react-router-dom";
import { toast } from "sonner";
import { OracleChargement } from "@/portails/Sof/components/OracleChargement";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { SofOraclePageChrome } from "@/portails/Sof/components/SofOraclePageChrome";
import {
  SofPageSizeSelect,
  SofTablePager,
} from "@/portails/Sof/components/SofTablePager";
import {
  SofTableZoneChargement,
  sofChargementPagination,
} from "@/portails/Sof/components/SofTableChargement";
import {
  CardShell,
  MONO,
  btnSecondaire,
  tdCls,
  thCls,
} from "@/portails/Sof/components/SofCards";
import {
  obtenirApercuRapBop,
  obtenirApercuRapCdel,
  telechargerRapBopXlsx,
  telechargerRapCdelXlsx,
  type ApercuRapBop,
  type ApercuRapCdel,
} from "@/portails/Sof/api/execution/execution";
import {
  sofPageEnChargement,
  useDonneesOracle,
} from "@/portails/Sof/hooks/useDonneesOracle";
import { usePeriode } from "@/portails/Sof/hooks/PeriodeContext";
import { formatMontant } from "@/shared/lib/format";
import { formaterDateIsoFr } from "@/shared/lib/format-date-heure";
import { cn } from "@/shared/lib/utils";
import {
  Popover,
  PopoverContent,
  PopoverTrigger,
} from "@/shared/components/ui/popover";

const PRESETS_RAP = ["dc-xrav", "dc-cdel"];
const PAGE_SIZE_DEFAUT = 50;
const SOF_VERT = "#2a7f62";
const SOF_VERT_FONCE = "#1e6650";

const COLONNES_MONTANT = new Set([
  "M_BRUT",
  "RAP",
  "M_DEL",
  "M_REGL",
]);

/** Colonnes BOP affichées par défaut (libellés métier → clés API). */
const COLONNES_BOP_DEFAUT = [
  "ORDONNANCE",
  "D_EMIS",
  "MATRIC",
  "NOM",
  "MDR",
  "OBJET",
  "TIT",
  "PC",
  "C_CATEG",
  "M_BRUT",
  "RAP",
] as const;

/** CDEL : hors Exercice (AAGEST) et M_REGL par défaut. */
const COLONNES_CDEL_DEFAUT = [
  "C_PCB",
  "L_PCB",
  "N_AD",
  "C_MIN",
  "C_MIS",
  "L_MIS",
  "C_PROG",
  "C_ACT",
  "C_TITR",
  "C_BOP",
  "C_UO",
  "L_UO",
  "M_DEL",
  "RAP",
] as const;

const LIBELLES_COLONNES: Record<string, string> = {
  ECHÉANCE: "Échéance",
  TYPE: "Type",
  EX: "Ex",
  ORDONNANCE: "Ordonnance",
  N_LIG: "N° lig.",
  D_EMIS: "Date émission",
  MIN: "Min",
  "MINISTÈRE": "Ministère",
  MIS: "Mis",
  MISSION: "Mission",
  PROG: "Prog",
  PROGRAMME: "Programme",
  ACT: "Act",
  TIT: "Titr",
  TITRE: "Titre",
  BOP: "BOP",
  UO: "UO",
  LIB_UO: "Lib. UO",
  PC: "PC",
  LIB_PC: "Lib. PC",
  NAT: "Nat",
  NATURE: "Nature",
  MDR: "Mdr",
  MATRIC: "Matricule",
  NOM: "Nom",
  M_BRUT: "Montant brut",
  RAP: "Montant RAP",
  D_VISA: "Date visa",
  OBJET: "Objet de la dépense",
  C_BLOCAG: "C. blocage",
  L_BLOCAG: "Lib. blocage",
  C_CATEG: "Categ",
  ORIG: "Orig",
  AAGEST: "Exercice",
  C_PCB: "PC",
  L_PCB: "Libellé PC",
  N_AD: "N° AD",
  C_MIN: "Min.",
  C_MIS: "Mission",
  L_MIS: "Libellé mission",
  C_PROG: "Prog",
  C_ACT: "Action",
  C_TITR: "Titre",
  C_BOP: "BOP",
  C_UO: "UO",
  L_UO: "Libellé UO",
  M_DEL: "Montant",
  M_REGL: "Montant réglé",
};

const LIBELLES_COLONNES_CDEL: Record<string, string> = {
  RAP: "Reste à payer",
};

const STORAGE_BOP = "sof.situation-rap.colonnes.bop.v2";
const STORAGE_CDEL = "sof.situation-rap.colonnes.cdel.v3";

type Onglet = "bop" | "cdel";

function fmt(n: string | number | null | undefined): string {
  return Number(n ?? 0).toLocaleString("fr-FR");
}

function cellVal(col: string, v: string | null | undefined): string {
  if (v == null || v === "") return "—";
  if (COLONNES_MONTANT.has(col)) return formatMontant(Number(v) || 0);
  if (/^\d{4}-\d{2}-\d{2}/.test(v)) return formaterDateIsoFr(v);
  return v;
}

function libelleColonne(c: string, ongletActif: Onglet = "bop"): string {
  if (ongletActif === "cdel" && LIBELLES_COLONNES_CDEL[c]) {
    return LIBELLES_COLONNES_CDEL[c];
  }
  return LIBELLES_COLONNES[c] ?? c;
}

function ParamPuce({
  label,
  valeur,
  accent = false,
}: {
  label: string;
  valeur: string;
  accent?: boolean;
}) {
  return (
    <span
      className={cn(
        "inline-flex max-w-full items-baseline gap-1 rounded border px-1.5 py-px",
        accent
          ? "border-[#bfdccf] bg-[#f0f7f4]"
          : "border-[#e2e8f0] bg-[#f8fafc]",
      )}
    >
      <span className="text-[9px] font-medium uppercase tracking-[0.04em] text-[#94a3b8]">
        {label}
      </span>
      <span
        className="truncate text-[11px] font-semibold tabular-nums text-[#0f172a]"
        style={{ fontFamily: MONO }}
      >
        {valeur}
      </span>
    </span>
  );
}

function TotalPuce({
  label,
  valeur,
}: {
  label: string;
  valeur: string;
}) {
  return (
    <span className="inline-flex flex-col gap-0.5 rounded-md border border-[#bfdccf] bg-[#f0f7f4] px-2.5 py-1">
      <span className="text-[10px] font-medium uppercase tracking-[0.05em] text-[#64748b]">
        {label}
      </span>
      <span
        className="text-[12.5px] font-semibold tabular-nums"
        style={{ fontFamily: MONO, color: SOF_VERT_FONCE }}
      >
        {valeur}
      </span>
    </span>
  );
}

function lireColonnesStockees(
  cle: string,
  disponibles: string[],
  defaut: readonly string[],
): string[] {
  try {
    const brut = localStorage.getItem(cle);
    if (!brut) {
      return defaut.filter((c) => disponibles.includes(c));
    }
    const parses = JSON.parse(brut) as unknown;
    if (!Array.isArray(parses)) {
      return defaut.filter((c) => disponibles.includes(c));
    }
    const choisis = parses.filter(
      (c): c is string => typeof c === "string" && disponibles.includes(c),
    );
    return choisis.length > 0
      ? disponibles.filter((c) => choisis.includes(c))
      : defaut.filter((c) => disponibles.includes(c));
  } catch {
    return defaut.filter((c) => disponibles.includes(c));
  }
}

export default function Page() {
  const { periodeSof, dateDebutIso, dateFinIso } = usePeriode();
  const periodeId = periodeSof?.id ?? null;
  const [onglet, setOnglet] = useState<Onglet>("bop");
  const [page, setPage] = useState(1);
  const [pageSize, setPageSize] = useState(PAGE_SIZE_DEFAUT);
  const [bop, setBop] = useState<ApercuRapBop | null>(null);
  const [cdel, setCdel] = useState<ApercuRapCdel | null>(null);
  const [chargement, setChargement] = useState(true);
  const [exportEnCours, setExportEnCours] = useState(false);
  const [contenuPret, setContenuPret] = useState(false);
  const [colonnesBopVisibles, setColonnesBopVisibles] = useState<string[]>([
    ...COLONNES_BOP_DEFAUT,
  ]);
  const [colonnesCdelVisibles, setColonnesCdelVisibles] = useState<string[]>(
    [],
  );
  const [menuColonnesOuvert, setMenuColonnesOuvert] = useState(false);

  const recharger = useCallback(
    async (
      pageCible = page,
      taille = pageSize,
      ongletCible = onglet,
      opts?: { tous?: boolean },
    ) => {
      const tous = opts?.tous === true;
      setChargement(true);
      try {
        if (tous) {
          const [resBop, resCdel] = await Promise.all([
            obtenirApercuRapBop(periodeId, {
              page: ongletCible === "bop" ? pageCible : 1,
              pageSize: taille,
            }),
            obtenirApercuRapCdel(periodeId, {
              page: ongletCible === "cdel" ? pageCible : 1,
              pageSize: taille,
            }),
          ]);
          setBop(resBop);
          setCdel(resCdel);
          const actif = ongletCible === "bop" ? resBop : resCdel;
          setPage(actif.page ?? pageCible);
        } else if (ongletCible === "bop") {
          const resBop = await obtenirApercuRapBop(periodeId, {
            page: pageCible,
            pageSize: taille,
          });
          setBop(resBop);
          setPage(resBop.page ?? pageCible);
        } else {
          const resCdel = await obtenirApercuRapCdel(periodeId, {
            page: pageCible,
            pageSize: taille,
          });
          setCdel(resCdel);
          setPage(resCdel.page ?? pageCible);
        }
      } catch (e) {
        toast.error(e instanceof Error ? e.message : "Chargement impossible.");
        if (tous) {
          setBop(null);
          setCdel(null);
        } else if (ongletCible === "bop") {
          setBop(null);
        } else {
          setCdel(null);
        }
      } finally {
        setChargement(false);
        setContenuPret(true);
      }
    },
    [periodeId, page, pageSize, onglet],
  );

  const oracle = useDonneesOracle(
    PRESETS_RAP,
    async (payload) => {
      if (payload === null) {
        setBop(null);
        setCdel(null);
        setContenuPret(true);
        setChargement(false);
        return;
      }
      void recharger(1, pageSize, onglet, { tous: true });
    },
    { pageCode: "execution.rap" },
  );
  const enChargementPage = sofPageEnChargement(
    oracle.enChargement,
    chargement,
    contenuPret,
  );
  const chargementPagination = sofChargementPagination(
    chargement,
    contenuPret,
    oracle.enChargement,
  );

  const allerPage = (p: number) => {
    setPage(p);
    void recharger(p, pageSize, onglet);
  };

  const data = onglet === "bop" ? bop : cdel;
  const colonnesDispo = data?.colonnes ?? [];
  const lignes = data?.lignes ?? [];
  const pages = data?.pages ?? 0;
  const nombre = data?.nombre ?? 0;

  useEffect(() => {
    if (!bop?.colonnes?.length) return;
    setColonnesBopVisibles((prev) => {
      const fromStore = lireColonnesStockees(
        STORAGE_BOP,
        bop.colonnes,
        COLONNES_BOP_DEFAUT,
      );
      if (prev.length === 0) return fromStore;
      const filtered = prev.filter((c) => bop.colonnes.includes(c));
      return filtered.length > 0 ? filtered : fromStore;
    });
  }, [bop?.colonnes]);

  useEffect(() => {
    if (!cdel?.colonnes?.length) return;
    setColonnesCdelVisibles((prev) => {
      const fromStore = lireColonnesStockees(
        STORAGE_CDEL,
        cdel.colonnes,
        COLONNES_CDEL_DEFAUT,
      );
      if (prev.length === 0) return fromStore;
      const filtered = prev.filter((c) => cdel.colonnes.includes(c));
      return filtered.length > 0 ? filtered : fromStore;
    });
  }, [cdel?.colonnes]);

  const colonnesVisibles = useMemo(() => {
    const choisies =
      onglet === "bop" ? colonnesBopVisibles : colonnesCdelVisibles;
    const set = new Set(choisies);
    const filtre = colonnesDispo.filter((c) => set.has(c));
    return filtre.length > 0 ? filtre : colonnesDispo;
  }, [onglet, colonnesBopVisibles, colonnesCdelVisibles, colonnesDispo]);

  function basculerColonne(col: string) {
    if (onglet === "bop") {
      setColonnesBopVisibles((prev) => {
        const next = prev.includes(col)
          ? prev.filter((c) => c !== col)
          : [...prev, col];
        const ordered = colonnesDispo.filter((c) => next.includes(c));
        const final =
          ordered.length > 0
            ? ordered
            : COLONNES_BOP_DEFAUT.filter((c) => colonnesDispo.includes(c));
        localStorage.setItem(STORAGE_BOP, JSON.stringify(final));
        return final;
      });
      return;
    }
    setColonnesCdelVisibles((prev) => {
      const next = prev.includes(col)
        ? prev.filter((c) => c !== col)
        : [...prev, col];
      const ordered = colonnesDispo.filter((c) => next.includes(c));
      const final =
        ordered.length > 0
          ? ordered
          : COLONNES_CDEL_DEFAUT.filter((c) => colonnesDispo.includes(c));
      localStorage.setItem(STORAGE_CDEL, JSON.stringify(final));
      return final;
    });
  }

  function restaurerColonnesDefaut() {
    if (onglet === "bop") {
      const next = COLONNES_BOP_DEFAUT.filter((c) =>
        colonnesDispo.includes(c),
      );
      setColonnesBopVisibles(next);
      localStorage.setItem(STORAGE_BOP, JSON.stringify(next));
      return;
    }
    const next = COLONNES_CDEL_DEFAUT.filter((c) => colonnesDispo.includes(c));
    setColonnesCdelVisibles(next);
    localStorage.setItem(STORAGE_CDEL, JSON.stringify(next));
  }

  const debutFr = dateDebutIso ? formaterDateIsoFr(dateDebutIso) : "—";
  const finFr = dateFinIso ? formaterDateIsoFr(dateFinIso) : "—";
  const exerciceDepuisDebut = dateDebutIso?.slice(0, 4) ?? "—";

  const dDebut = debutFr;
  const dFin = finFr;
  const cTyp = bop?.parametres?.c_typ ?? "TOUT";
  const cNop = bop?.parametres?.c_nop ?? "X";
  const cCateg = bop?.parametres?.c_categ ?? "TOUT";
  const exerciceCdel = exerciceDepuisDebut;

  function sousTitreResume() {
    if (onglet === "bop") {
      if (!bop) return null;
      if (bop.message) return bop.message;
      return (
        <span>
          {fmt(bop.kpis.nb_lignes)} ligne
          {bop.kpis.nb_lignes > 1 ? "s" : ""}
        </span>
      );
    }
    if (!cdel) return null;
    if (cdel.message) return cdel.message;
    return (
      <span>
        {fmt(cdel.kpis.nb_lignes)} ligne
        {cdel.kpis.nb_lignes > 1 ? "s" : ""}
      </span>
    );
  }

  const extraitBop = bop?.lot?.importe_le
    ? formaterDateIsoFr(bop.lot.importe_le.slice(0, 10))
    : null;
  const extraitCdel = cdel?.lot?.importe_le
    ? formaterDateIsoFr(cdel.lot.importe_le.slice(0, 10))
    : null;

  async function onExporter() {
    setExportEnCours(true);
    try {
      if (onglet === "bop") {
        await telechargerRapBopXlsx(periodeId);
        toast.success("Procédure exécutée avec succès.");
      } else {
        await telechargerRapCdelXlsx(periodeId);
        toast.success("Procédure exécutée avec succès.");
      }
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Export impossible.");
    } finally {
      setExportEnCours(false);
    }
  }

  const onglets = [
    {
      id: "bop" as const,
      titre: "RAP mode BOP",
      detail: (
        <span className="mt-1 flex flex-wrap items-center gap-1">
          <ParamPuce label="Début" valeur={dDebut} accent />
          <span className="text-[10px] text-[#cbd5e1]">→</span>
          <ParamPuce label="Fin" valeur={dFin} accent />
          <ParamPuce label="Type" valeur={cTyp} />
          <ParamPuce label="NOP" valeur={cNop} />
          <ParamPuce label="Catég." valeur={cCateg} />
        </span>
      ),
      basDroite: extraitBop ? `extrait le ${extraitBop}` : null,
      nombre: bop?.nombre ?? null,
    },
    {
      id: "cdel" as const,
      titre: "Crédits délégués",
      detail: (
        <span className="mt-1 flex flex-wrap items-center gap-1">
          <ParamPuce label="Exercice" valeur={String(exerciceCdel)} accent />
          <ParamPuce label="Postes" valeur="Tous" />
        </span>
      ),
      basDroite: extraitCdel ? `extrait le ${extraitCdel}` : null,
      nombre: cdel?.nombre ?? null,
    },
  ];

  const setVisiblesActuel =
    onglet === "bop" ? colonnesBopVisibles : colonnesCdelVisibles;

  return (
    <div className="flex flex-col gap-[18px]">
      <div className="rounded-lg border border-[#fde68a] bg-[#fffbeb] px-4 py-3 text-sm text-[#92400e]">
        Début d&apos;émission = début de la plage de la topbar (P1). La synthèse
        métier et la SROT utilisent la dernière production d&apos;état brut.
      </div>

      <SofPageHeader
        title="Situation des RAP"
        description="Lecture Oracle directe (XRAV / CDEL) selon la plage topbar, puis export Excel."
        onRecharger={() => oracle.recharger()}
        rechargementEnCours={oracle.enChargement || chargement}
        synchroEnCours={oracle.synchroEnCours}
        extraitLe={
          oracle.extraitLe ??
          (onglet === "bop" ? bop?.lot?.importe_le : cdel?.lot?.importe_le) ??
          null
        }
        messageSync={oracle.message}
        actions={
          <div className="flex flex-wrap items-center gap-2">
            <button
              type="button"
              disabled={exportEnCours || nombre === 0}
              onClick={() => void onExporter()}
              className={btnSecondaire}
            >
              {exportEnCours ? (
                <RefreshCw size={16} className="animate-spin" />
              ) : (
                <Download size={16} />
              )}
              Exporter
            </button>
            <Link
              to="/sof/execution/rap/production"
              className="inline-flex h-10 items-center rounded-[10px] px-4 text-sm font-medium text-white"
              style={{ background: SOF_VERT }}
            >
              Produire la situation des RAP
            </Link>
          </div>
        }
      />

      <SofOraclePageChrome oracle={oracle}>
        <div
          className="flex gap-1 rounded-lg border border-[#e2e8f0] bg-white p-1"
          role="tablist"
          aria-label="Blocs Situation des RAP"
        >
          {onglets.map((t) => {
            const actif = onglet === t.id;
            return (
              <button
                key={t.id}
                type="button"
                role="tab"
                aria-selected={actif}
                onClick={() => {
                  setOnglet(t.id);
                  setPage(1);
                  void recharger(1, pageSize, t.id);
                }}
                className={cn(
                  "flex min-w-0 flex-1 items-center justify-between gap-3 rounded-md px-3 py-2 text-left transition-colors",
                  actif
                    ? "bg-[#edf7f2] text-[#0f172a] shadow-sm"
                    : "text-[#64748b] hover:bg-[#f8fafc] hover:text-[#334155]",
                )}
                style={
                  actif
                    ? { boxShadow: `inset 0 -2px 0 ${SOF_VERT}` }
                    : undefined
                }
              >
                <span className="min-w-0 flex-1">
                  <span
                    className="block text-[13px] font-semibold leading-tight"
                    style={{ color: actif ? SOF_VERT_FONCE : undefined }}
                  >
                    {t.id === "bop" ? "i. " : "ii. "}
                    {t.titre}
                  </span>
                  <span className="block min-w-0">{t.detail}</span>
                </span>
                <span className="flex shrink-0 flex-col items-end justify-center gap-1 self-stretch">
                  {t.nombre != null ? (
                    <span
                      className="rounded-md px-2 py-0.5 text-[11.5px] font-semibold tabular-nums"
                      style={{
                        fontFamily: MONO,
                        background: actif ? "#d8efe6" : "#f1f5f9",
                        color: actif ? SOF_VERT_FONCE : "#64748b",
                      }}
                    >
                      {fmt(t.nombre)}
                    </span>
                  ) : null}
                  {t.basDroite ? (
                    <span
                      className="text-right text-[10.5px] font-normal leading-tight text-[#64748b]"
                      style={{ fontFamily: MONO }}
                    >
                      {t.basDroite}
                    </span>
                  ) : null}
                </span>
              </button>
            );
          })}
        </div>

        {enChargementPage ? (
          <OracleChargement progression={oracle.progression} />
        ) : (
          <CardShell
            title={
              onglet === "bop"
                ? "RAP sur ordonnances en mode BOP"
                : "Situation des crédits délégués"
            }
            sub={sousTitreResume()}
            headRight={
              <>
                <SofPageSizeSelect
                  value={pageSize}
                  disabled={chargement}
                  onChange={(n) => {
                    setPageSize(n);
                    setPage(1);
                    void recharger(1, n, onglet);
                  }}
                />
                <Popover
                  open={menuColonnesOuvert}
                  onOpenChange={setMenuColonnesOuvert}
                >
                  <PopoverTrigger asChild>
                    <button
                      type="button"
                      title="Colonnes affichées"
                      aria-label="Sélectionner les colonnes"
                      className="inline-flex h-[34px] w-[34px] items-center justify-center rounded-md border border-[#cbd5e1] bg-white text-[#475569] hover:bg-[#f8fafc] hover:text-[#0f172a]"
                    >
                      <Columns3 size={16} strokeWidth={1.75} />
                    </button>
                  </PopoverTrigger>
                  <PopoverContent
                    align="end"
                    className="w-[280px] p-0"
                    style={{ fontFamily: "IBM Plex Sans, ui-sans-serif" }}
                  >
                    <div className="flex items-center justify-between border-b border-[#e2e8f0] px-3 py-2">
                      <span className="text-[13px] font-semibold text-[#0f172a]">
                        Colonnes
                      </span>
                      <button
                        type="button"
                        onClick={restaurerColonnesDefaut}
                        className="text-[12px] font-medium text-[#1e6650] hover:underline"
                      >
                        Par défaut
                      </button>
                    </div>
                    <div className="max-h-[320px] overflow-y-auto p-2">
                      {colonnesDispo.map((c) => {
                        const coche = setVisiblesActuel.includes(c);
                        return (
                          <label
                            key={c}
                            className="flex cursor-pointer items-center gap-2 rounded-md px-2 py-1.5 text-[13px] text-[#0f172a] hover:bg-[#f8fafc]"
                          >
                            <input
                              type="checkbox"
                              checked={coche}
                              onChange={() => basculerColonne(c)}
                              className="h-3.5 w-3.5 accent-[#2a7f62]"
                            />
                            <span className="min-w-0 flex-1 truncate">
                              {libelleColonne(c, onglet)}
                            </span>
                            <span
                              className="shrink-0 text-[10px] text-[#94a3b8]"
                              style={{ fontFamily: MONO }}
                            >
                              {c}
                            </span>
                          </label>
                        );
                      })}
                    </div>
                  </PopoverContent>
                </Popover>
                <SofTablePager
                  page={page}
                  pages={pages}
                  disabled={chargement}
                  onPage={allerPage}
                />
              </>
            }
          >
            <SofTableZoneChargement
              chargement={chargementPagination}
              message="Chargement des données…"
            >
              <div className="overflow-x-auto">
                <table
                  className="w-full border-collapse"
                  style={{
                    minWidth: Math.max(720, colonnesVisibles.length * 110),
                  }}
                >
                  <thead>
                    <tr className="border-b border-[#e2e8f0] bg-[#f8fafc]">
                      {colonnesVisibles.map((c) => (
                        <th
                          key={c}
                          className={cn(
                            thCls,
                            COLONNES_MONTANT.has(c) ? "text-right" : "text-left",
                          )}
                        >
                          {libelleColonne(c, onglet)}
                        </th>
                      ))}
                    </tr>
                  </thead>
                  <tbody>
                    {lignes.length === 0 ? (
                      <tr>
                        <td
                          colSpan={Math.max(colonnesVisibles.length, 1)}
                          className="px-4 py-10 text-center text-sm text-[#64748b]"
                        >
                          {data?.message ??
                            "Aucune extraction pour cette période — utilisez « Recharger les données »."}
                        </td>
                      </tr>
                    ) : (
                      lignes.map((l, i) => (
                        <tr key={i} className="border-b border-[#f1f5f9]">
                          {colonnesVisibles.map((c) => (
                            <td
                              key={c}
                              className={tdCls}
                              style={{
                                textAlign: COLONNES_MONTANT.has(c)
                                  ? "right"
                                  : "left",
                                fontFamily:
                                  COLONNES_MONTANT.has(c) ||
                                  [
                                    "EX",
                                    "ORDONNANCE",
                                    "N_AD",
                                    "PC",
                                    "NAT",
                                    "MDR",
                                    "MATRIC",
                                    "C_CATEG",
                                  ].includes(c)
                                    ? MONO
                                    : undefined,
                                whiteSpace: "nowrap",
                                maxWidth: c === "OBJET" ? 280 : undefined,
                                overflow: c === "OBJET" ? "hidden" : undefined,
                                textOverflow:
                                  c === "OBJET" ? "ellipsis" : undefined,
                              }}
                            >
                              {cellVal(c, l[c])}
                            </td>
                          ))}
                        </tr>
                      ))
                    )}
                  </tbody>
                </table>
              </div>
            </SofTableZoneChargement>
            {lignes.length > 0 || pages > 1 ? (
              <div className="flex flex-wrap items-center justify-between gap-3 border-t border-[#e2e8f0] px-4 py-3">
                <div className="flex min-w-0 flex-wrap items-center gap-3">
                  <span className="inline-flex flex-col gap-0.5 rounded-md border border-[#e2e8f0] bg-[#f8fafc] px-2.5 py-1">
                    <span className="text-[10px] font-medium uppercase tracking-[0.05em] text-[#94a3b8]">
                      Lignes
                    </span>
                    <span
                      className="text-[12.5px] font-semibold tabular-nums text-[#0f172a]"
                      style={{ fontFamily: MONO }}
                    >
                      {nombre.toLocaleString("fr-FR")}
                    </span>
                  </span>
                  <span
                    className="hidden h-8 w-px bg-[#e2e8f0] sm:block"
                    aria-hidden
                  />
                  {onglet === "bop" && bop && !bop.message ? (
                    <div className="flex flex-wrap items-center gap-2">
                      <TotalPuce
                        label="Σ Montant brut"
                        valeur={formatMontant(Number(bop.kpis.total_m_brut) || 0)}
                      />
                      <TotalPuce
                        label="Σ Montant RAP"
                        valeur={formatMontant(Number(bop.kpis.total_rap) || 0)}
                      />
                    </div>
                  ) : null}
                  {onglet === "cdel" && cdel && !cdel.message ? (
                    <div className="flex flex-wrap items-center gap-2">
                      <TotalPuce
                        label="Σ Montant"
                        valeur={formatMontant(Number(cdel.kpis.total_m_del) || 0)}
                      />
                      <TotalPuce
                        label="Σ Montant réglé"
                        valeur={formatMontant(
                          Number(cdel.kpis.total_m_regl) || 0,
                        )}
                      />
                      <TotalPuce
                        label="Σ Reste à payer"
                        valeur={formatMontant(Number(cdel.kpis.total_rap) || 0)}
                      />
                    </div>
                  ) : null}
                </div>
                {pages > 1 ? (
                  <SofTablePager
                    page={page}
                    pages={pages}
                    disabled={chargement}
                    onPage={allerPage}
                  />
                ) : null}
              </div>
            ) : null}
          </CardShell>
        )}
      </SofOraclePageChrome>
    </div>
  );
}
