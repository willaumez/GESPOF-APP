import { Fragment, useCallback, useState } from "react";
import { useNavigate } from "react-router-dom";
import { ChevronRight, Download, Loader2, RefreshCw, X } from "lucide-react";
import { toast } from "sonner";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { SofOraclePageChrome } from "@/portails/Sof/components/SofOraclePageChrome";
import { SofSeg } from "@/portails/Sof/components/SofSeg";
import { SofUniteSeg } from "@/portails/Sof/components/SofUniteSeg";
import { OracleChargement } from "@/portails/Sof/components/OracleChargement";
import { SofChargement } from "@/portails/Sof/components/SofTableChargement";
import {
  COLS_VIDR,
  celluleVidr,
  type LigneIgOperationVidr,
} from "@/portails/Sof/components/imports/ig-vidr";
import {
  obtenirCompteDouane,
  type RapprochementCompteDetail,
} from "@/portails/Sof/api/imports/ig-operations-douanes";
import {
  obtenirVueAnnuelleDouane,
  recalculerVueAnnuelleDouane,
  type GroupeVueAnnuelleDouane,
  type LigneVueAnnuelleDouane,
  type VueAnnuelleDouanePage,
} from "@/portails/Sof/api/recettes/recettes-douanieres-pages";
import { sofPageEnChargement, useDonneesOracle } from "@/portails/Sof/hooks/useDonneesOracle";
import { usePeriode } from "@/portails/Sof/hooks/PeriodeContext";
import {
  formaterSelonUnite,
  libelleUniteCourt,
  UNITE_MONTANT_DEFAUT, type UniteMontant,
} from "@/portails/Sof/lib/unite-montant";
import { useAuth } from "@/shared/hooks/use-auth";
import { formatMontant } from "@/shared/lib/format";

const SOF_VERT = "#2a7f62";
const MONO = '"IBM Plex Mono", ui-monospace, monospace';

function pageDepuisPayload(
  payload: Record<string, unknown> | null | undefined,
): VueAnnuelleDouanePage | null {
  if (!payload || typeof payload !== "object") return null;
  const groupes = payload.groupes;
  if (!Array.isArray(groupes)) return null;
  return payload as unknown as VueAnnuelleDouanePage;
}

/** Largeurs des 3 colonnes figées (hors scroll horizontal). */
const W_TYPE = 54;
const W_COMPTE = 88;
const LEFT_COMPTE = W_TYPE;
const LEFT_LIBELLE = W_TYPE + W_COMPTE;

const stickyShadow =
  "inset -8px 0 8px -8px rgba(15, 23, 42, 0.12)";

function parseMontant(v: string): number {
  const n = Number(
    String(v)
      .replace(/[\s\u00A0\u202F']/g, "")
      .replace(",", "."),
  );
  return Number.isFinite(n) ? n : 0;
}

function sommeSerie(vals: string[]): string {
  return vals
    .reduce((s, x) => s + parseMontant(x), 0)
    .toFixed(2);
}

function cumulSerie(vals: string[]): string[] {
  let s = 0;
  return vals.map((x) => {
    s += parseMontant(x);
    return s.toFixed(2);
  });
}

function totalSelonMode(vals: string[], cumul: boolean): string {
  if (!cumul) return sommeSerie(vals);
  for (let i = vals.length - 1; i >= 0; i--) {
    const n = parseMontant(vals[i]);
    if (n !== 0) return vals[i];
  }
  return vals[vals.length - 1] ?? "0";
}

function sommeGroupeMois(
  g: GroupeVueAnnuelleDouane,
  moisIndex: number,
): number {
  return g.lignes.reduce(
    (s, l) => s + parseMontant(l.montants[moisIndex] ?? "0"),
    0,
  );
}

export default function VueAnnuelleDouanes() {
  const { hasAnyRole } = useAuth();
  const estChef = hasAnyRole(["CHEF_SOF"]);
  const navigate = useNavigate();
  const { periodeSof } = usePeriode();
  const periodeId = periodeSof?.id ?? null;

  const [unite, setUnite] = useState<UniteMontant>(UNITE_MONTANT_DEFAUT);
  const [affichage, setAffichage] = useState<"mois" | "cumul">("mois");
  const [data, setData] = useState<VueAnnuelleDouanePage | null>(null);
  const [chargement, setChargement] = useState(true);
  const [enCours, setEnCours] = useState(false);

  const [detailCompte, setDetailCompte] = useState<LigneVueAnnuelleDouane | null>(
    null,
  );
  const [detailMois, setDetailMois] = useState<number | null>(null);
  const [detailPeriodeId, setDetailPeriodeId] = useState<number | null>(null);
  const [opsDetail, setOpsDetail] = useState<LigneIgOperationVidr[]>([]);
  const [opsDetailPage, setOpsDetailPage] = useState(1);
  const [opsDetailPages, setOpsDetailPages] = useState(0);
  const [opsDetailNombre, setOpsDetailNombre] = useState(0);
  const [rapproDetail, setRapproDetail] =
    useState<RapprochementCompteDetail | null>(null);
  const [chargementDetail, setChargementDetail] = useState(false);

  const recharger = useCallback(async () => {
    if (periodeId == null) {
      setData(null);
      setChargement(false);
      return;
    }
    setChargement(true);
    try {
      setData(await obtenirVueAnnuelleDouane({ periodeId }));
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Chargement impossible.");
    } finally {
      setChargement(false);
    }
  }, [periodeId]);

  const oracle = useDonneesOracle(
    [],
    async (payload) => {
      if (payload === null) {
        setData(null);
        setChargement(false);
        return;
      }
      if (payload !== undefined) {
        const fromSnap = pageDepuisPayload(payload);
        if (fromSnap) {
          setData(fromSnap);
          setChargement(false);
          return;
        }
      }
      await recharger();
    },
    { pageCode: "recettes.douanes.annuelle" },
  );
  const enChargementPage = sofPageEnChargement(
    oracle.enChargement,
    chargement,
    data != null,
  );

  const moisLibelle = periodeSof?.mois_libelle
    ? periodeSof.mois_libelle.charAt(0).toUpperCase() +
      periodeSof.mois_libelle.slice(1)
    : "Mois";

  async function recalculer() {
    if (!estChef || periodeId == null) return;
    setEnCours(true);
    try {
      const res = await recalculerVueAnnuelleDouane(periodeId);
      setData(res);
      toast.success(
        "Vue annuelle recalculée (ligne_flechee · montant_mensuel).",
      );
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Recalcul impossible.");
    } finally {
      setEnCours(false);
    }
  }

  const moisEnregistres =
    data?.mois_enregistres && data.mois_enregistres.length > 0
      ? data.mois_enregistres
      : [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12];
  const moisLib =
    data?.mois_libelles &&
    data.mois_libelles.length === moisEnregistres.length
      ? data.mois_libelles
      : moisEnregistres.map(
          (m) =>
            (
              [
                "Janvier",
                "Février",
                "Mars",
                "Avril",
                "Mai",
                "Juin",
                "Juillet",
                "Août",
                "Septembre",
                "Octobre",
                "Novembre",
                "Décembre",
              ] as const
            )[m - 1] ?? `M${m}`,
        );
  const moisCourant = data?.mois_courant ?? 12;
  const cumul = affichage === "cumul";
  const uL = libelleUniteCourt(unite);
  const groupes = data?.groupes ?? [];

  function serieMoisEnregistres(montants: string[]): string[] {
    return moisEnregistres.map((m) => montants[m - 1] ?? "0");
  }

  function montantsAffiches(m: string[]): string[] {
    return cumul ? cumulSerie(m) : m;
  }

  async function chargerDetailCompte(
    ligne: LigneVueAnnuelleDouane,
    moisNum: number,
    periodeCible: number,
    pageCible = 1,
  ) {
    setChargementDetail(true);
    try {
      if (ligne.compte === "4663-218") {
        setOpsDetail([]);
        setOpsDetailPage(1);
        setOpsDetailPages(0);
        setOpsDetailNombre(0);
        setRapproDetail({
          cle: ligne.compte,
          libelle: ligne.libelle,
          montant_domf: ligne.montants[moisNum - 1] ?? "0",
          montant_externe: "0.00",
          ecart: ligne.montants[moisNum - 1] ?? "0",
          commentaire: null,
          valide: false,
        });
        return;
      }
      const res = await obtenirCompteDouane({
        compte: ligne.compte,
        periode_id: periodeCible,
        page: pageCible,
        page_size: 100,
      });
      setOpsDetail((res.lignes ?? []) as LigneIgOperationVidr[]);
      setOpsDetailPage(res.page || pageCible);
      setOpsDetailPages(res.pages ?? 0);
      setOpsDetailNombre(res.nombre ?? 0);
      setRapproDetail(
        res.rapprochement ?? {
          cle: ligne.compte,
          libelle: ligne.libelle,
          montant_domf: ligne.montants[moisNum - 1] ?? "0",
          montant_externe: "0.00",
          ecart: ligne.montants[moisNum - 1] ?? "0",
          commentaire: null,
          valide: false,
        },
      );
      if (res.message && (res.nombre ?? 0) === 0) {
        toast.message(res.message);
      }
    } catch (e) {
      toast.error(
        e instanceof Error
          ? e.message
          : "Impossible de charger le détail du compte.",
      );
    } finally {
      setChargementDetail(false);
    }
  }

  async function ouvrirDetailCellule(
    ligne: LigneVueAnnuelleDouane,
    moisNum: number,
  ) {
    const pid = data?.periodes_par_mois?.[String(moisNum)] ?? null;
    if (pid == null) {
      toast.error("Période introuvable pour ce mois.");
      return;
    }
    setDetailCompte(ligne);
    setDetailMois(moisNum);
    setDetailPeriodeId(pid);
    setOpsDetail([]);
    setOpsDetailPage(1);
    setOpsDetailPages(0);
    setOpsDetailNombre(0);
    setRapproDetail(null);
    await chargerDetailCompte(ligne, moisNum, pid, 1);
  }

  function fermerDetail() {
    setDetailCompte(null);
    setDetailMois(null);
    setDetailPeriodeId(null);
    setOpsDetail([]);
    setRapproDetail(null);
  }

  function CellMontant({
    valeur,
    moisIndex,
    gras,
    accent,
    onOpen,
  }: {
    valeur: string | null;
    moisIndex?: number;
    gras?: boolean;
    /** Ligne de total (groupe / général) — teinte SOF */
    accent?: "groupe" | "general";
    onOpen?: () => void;
  }) {
    const futur = moisIndex != null && moisIndex + 1 > moisCourant;
    const courant = moisIndex != null && moisIndex + 1 === moisCourant;
    const vide = valeur == null || parseMontant(valeur) === 0;
    const cliquable = Boolean(onOpen) && !futur && valeur != null;
    const couleur =
      accent === "general"
        ? futur
          ? "#64748b"
          : courant
            ? "#0f5132"
            : "#14533f"
        : accent === "groupe"
          ? futur
            ? "#64748b"
            : courant
              ? "#14533f"
              : "#1e6650"
          : futur
            ? "#64748b"
            : courant
              ? "#14533f"
              : vide
                ? "#94a3b8"
                : "#0f172a";
    const fond =
      courant
        ? accent === "general"
          ? "#b7dfcc"
          : accent === "groupe"
            ? "#c5e6d6"
            : "#dff5ea"
        : futur && !accent
          ? "#f4f6f7"
          : undefined;
    return (
      <td
        className={
          accent
            ? "px-2 py-2 text-right"
            : cliquable
              ? "cursor-pointer px-2 py-1.5 text-right hover:bg-[#ecfdf5]"
              : "px-2 py-1.5 text-right"
        }
        style={{
          fontFamily: MONO,
          fontVariantNumeric: "tabular-nums",
          fontWeight: gras || accent || courant ? 600 : 400,
          color: couleur,
          background: fond,
        }}
        onClick={cliquable ? onOpen : undefined}
        title={cliquable ? "Voir opérations et rapprochement" : undefined}
      >
        {valeur == null ? "—" : formaterSelonUnite(valeur, unite)}
      </td>
    );
  }

  const totauxSerie = data
    ? serieMoisEnregistres(data.totaux)
    : moisEnregistres.map(() => "0.00");
  const totauxAff = montantsAffiches(totauxSerie);
  const totalGeneral = data
    ? totalSelonMode(
        serieMoisEnregistres(data.totaux).map((v, i) =>
          moisEnregistres[i]! > moisCourant ? "0" : v,
        ),
        cumul,
      )
    : "0";

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        onRecharger={() => oracle.recharger()}
        rechargementDisabled={Boolean(oracle.blocageComptes)}
        rechargementEnCours={oracle.enChargement}
        synchroEnCours={oracle.synchroEnCours}
        extraitLe={oracle.extraitLe}
        messageSync={oracle.message}
        title="Vue annuelle"
        description="Mois enregistrés du rapprochement douanes, classés par compte."
        actions={
          <div className="flex flex-wrap gap-2">
            {estChef ? (
              <button
                type="button"
                disabled={enCours || periodeId == null}
                onClick={() => void recalculer()}
                className="inline-flex h-[38px] items-center gap-2 rounded-md px-3.5 text-[13.5px] font-semibold text-white disabled:opacity-50"
                style={{
                  background: SOF_VERT,
                  border: `1px solid ${SOF_VERT}`,
                }}
              >
                {enCours ? (
                  <Loader2 size={16} className="animate-spin" />
                ) : (
                  <RefreshCw size={16} />
                )}
                Recalculer
              </button>
            ) : null}
            <button
              type="button"
              onClick={() =>
                toast.info("Export Excel à brancher.", { duration: 3000 })
              }
              className="inline-flex h-[38px] items-center gap-2 rounded-md border border-[#cbd5e1] bg-white px-3.5 text-[13.5px] font-semibold text-[#0f172a]"
            >
              <Download size={16} />
              Exporter .xlsx
            </button>
          </div>
        }
        onImporter={() => navigate("/sof/imports/extractions")}
        importDisabled={oracle.enChargement}
      />

      <SofOraclePageChrome oracle={oracle}>
        <section className="min-w-0 overflow-hidden rounded-lg border border-[#e2e8f0] bg-white">
          <div
            className="flex flex-wrap items-end justify-between gap-x-4 gap-y-3 border-b border-[#e2e8f0]"
            style={{ padding: "12px 16px" }}
          >
            <div className="min-w-0">
              <span className="text-[15px] font-semibold text-[#0f172a]">
                Vue annuelle
              </span>
              <p className="text-[12.5px] text-[#64748b]">
                DOMF enregistré (rapprochement / lots) · montants en {uL}
                {cumul ? " · cumul" : ""}
                {data?.exercice_annee ? ` · exercice ${data.exercice_annee}` : ""}
                {moisEnregistres.length > 0
                  ? ` · ${moisEnregistres.length} mois enregistré${moisEnregistres.length > 1 ? "s" : ""}`
                  : ""}
                {moisLibelle !== "Mois" ? ` · situation ${moisLibelle}` : ""}
              </p>
            </div>
            <div className="ml-auto flex flex-wrap items-end gap-x-3.5 gap-y-2">
              <SofUniteSeg value={unite} onChange={setUnite} />
              <SofSeg
                label="Affichage"
                options={[
                  { cle: "mois", libelle: "Mois" },
                  { cle: "cumul", libelle: "Cumul" },
                ]}
                value={affichage}
                onChange={(v) => setAffichage(v as "mois" | "cumul")}
              />
            </div>
          </div>

          {enChargementPage ? (
            <OracleChargement progression={oracle.progression} />
          ) : (
            <div className="overflow-x-auto">
              <table
                className="w-full min-w-[1480px] border-separate text-[13px]"
                style={{ borderSpacing: 0 }}
              >
                <thead>
                  <tr className="bg-[#1e6650] text-[11px] font-semibold uppercase tracking-[0.04em] text-white">
                    <th
                      className="sticky z-30 border border-[#14533f] px-2 py-2 text-left"
                      style={{
                        left: 0,
                        width: W_TYPE,
                        minWidth: W_TYPE,
                        background: "#1e6650",
                      }}
                    >
                      Types
                    </th>
                    <th
                      className="sticky z-30 border border-[#14533f] px-2 py-2 text-left"
                      style={{
                        left: LEFT_COMPTE,
                        width: W_COMPTE,
                        minWidth: W_COMPTE,
                        background: "#1e6650",
                      }}
                    >
                      Comptes
                    </th>
                    <th
                      className="sticky z-30 whitespace-nowrap border border-[#14533f] px-2 py-2 text-left"
                      style={{
                        left: LEFT_LIBELLE,
                        width: "1%",
                        background: "#1e6650",
                        boxShadow: stickyShadow,
                      }}
                    >
                      Libellés comptes
                    </th>
                    {moisLib.map((m, i) => {
                      const moisNum = moisEnregistres[i] ?? i + 1;
                      const courant = moisNum === moisCourant;
                      const futur = moisNum > moisCourant;
                      return (
                        <th
                          key={`${moisNum}-${m}`}
                          className="border border-[#14533f] px-2 py-2 text-right whitespace-nowrap"
                          style={{
                            background: courant
                              ? "#0f5132"
                              : futur
                                ? "#1a5a46"
                                : "#2a7f62",
                            color: futur ? "#94a3b8" : "#ffffff",
                            boxShadow: courant
                              ? "inset 0 -3px 0 #fbbf24"
                              : undefined,
                          }}
                        >
                          {m}
                          {courant ? " ·" : ""}
                        </th>
                      );
                    })}
                    <th
                      className="border border-[#14533f] px-2 py-2 text-right"
                      style={{ background: "#2a7f62" }}
                    >
                      {cumul ? "Cumul" : "Total"}
                    </th>
                  </tr>
                </thead>
                <tbody>
                  {groupes.length === 0 ? (
                    <tr>
                      <td
                        colSpan={16}
                        className="px-4 py-10 text-center text-[#64748b]"
                      >
                        {data?.message ?? "Aucune donnée. Lancez un recalcul."}
                      </td>
                    </tr>
                  ) : (
                    groupes.map((g) => {
                      const type = g.type_libelle;
                      const montantsGroupe = serieMoisEnregistres(
                        Array.from({ length: 12 }, (_, i) =>
                          sommeGroupeMois(g, i).toFixed(2),
                        ),
                      );
                      const valsGroupe = montantsAffiches(montantsGroupe);
                      const totGroupe = totalSelonMode(
                        montantsGroupe.map((v, i) =>
                          moisEnregistres[i]! > moisCourant ? "0" : v,
                        ),
                        cumul,
                      );
                      return (
                        <Fragment key={g.type}>
                          {g.lignes.map((l, idx) => {
                            const serie = serieMoisEnregistres(l.montants);
                            const vals = montantsAffiches(serie);
                            const tot = totalSelonMode(
                              serie.map((v, i) =>
                                moisEnregistres[i]! > moisCourant ? "0" : v,
                              ),
                              cumul,
                            );
                            return (
                              <tr
                                key={l.compte}
                                className="group border-b border-dotted border-[#b7dccb] hover:bg-[#f0fdf4]"
                              >
                                {idx === 0 ? (
                                  <td
                                    rowSpan={g.lignes.length}
                                    className="sticky z-20 border-r border-[#cce3d8] bg-[#f4faf7] p-0"
                                    style={{
                                      left: 0,
                                      width: W_TYPE,
                                      minWidth: W_TYPE,
                                      verticalAlign: "middle",
                                    }}
                                  >
                                    {/*
                                      1 ligne : hauteur = contenu (texte vertical).
                                      Plusieurs lignes : remplissage du rowspan.
                                    */}
                                    <div
                                      className={
                                        g.lignes.length === 1
                                          ? "flex items-center justify-center px-0.5 py-2"
                                          : "pointer-events-none absolute inset-0 flex items-center justify-center overflow-hidden px-0.5"
                                      }
                                    >
                                      <span
                                        className="text-[11px] font-bold tracking-wide text-[#1e6650]"
                                        style={{
                                          writingMode: "vertical-rl",
                                          transform: "rotate(180deg)",
                                          whiteSpace:
                                            type === "DOUANE MANUELLE"
                                              ? "pre-line"
                                              : "nowrap",
                                          lineHeight:
                                            type === "DOUANE MANUELLE"
                                              ? 1.2
                                              : undefined,
                                          textAlign: "center",
                                        }}
                                      >
                                        {type === "DOUANE MANUELLE"
                                          ? "DOUANE\nMANUELLE"
                                          : type}
                                      </span>
                                    </div>
                                  </td>
                                ) : null}
                                <td
                                  className="sticky z-20 border-b border-dotted border-[#b7dccb] bg-white px-2 py-1.5 text-[#0f172a] group-hover:bg-[#f0fdf4]"
                                  style={{
                                    left: LEFT_COMPTE,
                                    width: W_COMPTE,
                                    minWidth: W_COMPTE,
                                    fontFamily: MONO,
                                  }}
                                >
                                  {l.compte}
                                </td>
                                <td
                                  className="sticky z-20 whitespace-nowrap border-b border-dotted border-[#b7dccb] bg-white px-2 py-1.5 font-medium text-[#0f172a] group-hover:bg-[#f0fdf4]"
                                  style={{
                                    left: LEFT_LIBELLE,
                                    width: "1%",
                                    boxShadow: stickyShadow,
                                  }}
                                >
                                  {l.libelle}
                                </td>
                                {vals.map((v, i) => {
                                  const moisNum = moisEnregistres[i] ?? i + 1;
                                  return (
                                    <CellMontant
                                      key={moisNum}
                                      valeur={moisNum > moisCourant ? null : v}
                                      moisIndex={moisNum - 1}
                                      onOpen={
                                        moisNum > moisCourant
                                          ? undefined
                                          : () =>
                                              void ouvrirDetailCellule(
                                                l,
                                                moisNum,
                                              )
                                      }
                                    />
                                  );
                                })}
                                <CellMontant valeur={tot} gras />
                              </tr>
                            );
                          })}
                          <tr className="border-y border-[#9ecfba] bg-[#e3f1ea] text-[13px] font-semibold text-[#1e6650]">
                            <td
                              className="sticky z-20 whitespace-nowrap px-2 py-2"
                              colSpan={3}
                              style={{
                                left: 0,
                                background: "#e3f1ea",
                                boxShadow: stickyShadow,
                              }}
                            >
                              {g.libelle_total}
                            </td>
                            {valsGroupe.map((v, i) => {
                              const moisNum = moisEnregistres[i] ?? i + 1;
                              return (
                                <CellMontant
                                  key={moisNum}
                                  valeur={moisNum > moisCourant ? null : v}
                                  moisIndex={moisNum - 1}
                                  accent="groupe"
                                />
                              );
                            })}
                            <CellMontant valeur={totGroupe} accent="groupe" />
                          </tr>
                        </Fragment>
                      );
                    })
                  )}
                </tbody>
                {groupes.length > 0 ? (
                  <tfoot>
                    <tr className="bg-[#d8eee4] text-[13px] font-bold text-[#14533f]">
                      <td
                        className="sticky z-20 whitespace-nowrap px-2 py-2.5"
                        colSpan={3}
                        style={{
                          left: 0,
                          background: "#d8eee4",
                          boxShadow: stickyShadow,
                        }}
                      >
                        Total général
                      </td>
                      {totauxAff.map((v, i) => {
                        const moisNum = moisEnregistres[i] ?? i + 1;
                        return (
                          <CellMontant
                            key={moisNum}
                            valeur={moisNum > moisCourant ? null : v}
                            moisIndex={moisNum - 1}
                            accent="general"
                          />
                        );
                      })}
                      <CellMontant valeur={totalGeneral} accent="general" />
                    </tr>
                  </tfoot>
                ) : null}
              </table>
            </div>
          )}
        </section>
      </SofOraclePageChrome>

      {detailCompte && detailMois != null ? (
        <div
          className="fixed inset-0 z-[60] flex items-center justify-center p-5"
          style={{ background: "rgba(15,23,42,.45)" }}
          role="dialog"
          aria-modal
          onClick={fermerDetail}
        >
          <div
            className="flex max-h-[min(90vh,820px)] w-full max-w-[1100px] flex-col overflow-hidden bg-white"
            style={{
              borderRadius: 10,
              boxShadow: "0 24px 48px -12px rgba(15,23,42,.35)",
            }}
            onClick={(e) => e.stopPropagation()}
          >
            <div className="border-b border-[#e2e8f0] px-5 py-4">
              <div className="flex items-start justify-between gap-3">
                <div className="min-w-0 shrink">
                  <h2
                    className="m-0 text-[18px] font-semibold text-[#0f172a]"
                    style={{ fontFamily: '"IBM Plex Serif", serif' }}
                  >
                    {detailCompte.compte} ·{" "}
                    {moisLib[moisEnregistres.indexOf(detailMois)] ??
                      `Mois ${detailMois}`}
                  </h2>
                  <p className="mt-1 text-[13px] text-[#64748b]">
                    {detailCompte.libelle}
                    {opsDetailNombre > 0
                      ? ` · ${opsDetailNombre.toLocaleString("fr-FR")} opérations`
                      : ""}
                    {opsDetailPages > 1
                      ? ` · page ${opsDetailPage}/${opsDetailPages}`
                      : ""}
                    {" · Postgres"}
                  </p>
                </div>

                {rapproDetail ? (
                  <div className="grid min-w-0 flex-1 grid-cols-3 gap-3 px-2 text-[12.5px]">
                    <div>
                      <div className="text-[10.5px] font-semibold uppercase tracking-[0.04em] text-[#1e6650]">
                        DOMF (1)
                      </div>
                      <div
                        className="mt-0.5 font-semibold text-[#0f172a]"
                        style={{ fontFamily: MONO }}
                      >
                        {formatMontant(rapproDetail.montant_domf)}
                      </div>
                    </div>
                    <div>
                      <div className="text-[10.5px] font-semibold uppercase tracking-[0.04em] text-[#a16207]">
                        DRPHP (2)
                      </div>
                      <div
                        className="mt-0.5 font-semibold text-[#0f172a]"
                        style={{ fontFamily: MONO }}
                      >
                        {formatMontant(rapproDetail.montant_externe)}
                      </div>
                    </div>
                    <div>
                      <div className="text-[10.5px] font-semibold uppercase tracking-[0.04em] text-[#1d4ed8]">
                        Écart (1-2)
                      </div>
                      <div
                        className="mt-0.5 font-semibold text-[#0f172a]"
                        style={{ fontFamily: MONO }}
                      >
                        {formatMontant(rapproDetail.ecart)}
                      </div>
                    </div>
                  </div>
                ) : null}

                <div className="flex shrink-0 items-center gap-2">
                  {opsDetailPages > 1 && detailPeriodeId != null ? (
                    <div className="flex items-center gap-2 text-[12.5px] text-[#475569]">
                      <button
                        type="button"
                        disabled={opsDetailPage <= 1 || chargementDetail}
                        onClick={() =>
                          void chargerDetailCompte(
                            detailCompte,
                            detailMois,
                            detailPeriodeId,
                            opsDetailPage - 1,
                          )
                        }
                        className="grid size-8 place-items-center rounded-md border border-[#cbd5e1] bg-white disabled:opacity-40"
                        aria-label="Page précédente"
                      >
                        <ChevronRight size={16} className="rotate-180" />
                      </button>
                      <span className="min-w-[90px] text-center">
                        {opsDetailPage} / {opsDetailPages}
                      </span>
                      <button
                        type="button"
                        disabled={
                          opsDetailPage >= opsDetailPages || chargementDetail
                        }
                        onClick={() =>
                          void chargerDetailCompte(
                            detailCompte,
                            detailMois,
                            detailPeriodeId,
                            opsDetailPage + 1,
                          )
                        }
                        className="grid size-8 place-items-center rounded-md border border-[#cbd5e1] bg-white disabled:opacity-40"
                        aria-label="Page suivante"
                      >
                        <ChevronRight size={16} />
                      </button>
                    </div>
                  ) : null}
                  <button
                    type="button"
                    onClick={fermerDetail}
                    className="inline-flex size-9 items-center justify-center rounded-md border border-[#e2e8f0] text-[#64748b]"
                    aria-label="Fermer"
                  >
                    <X size={16} />
                  </button>
                </div>
              </div>
            </div>

            <div className="min-h-0 flex-1 overflow-auto">
              {chargementDetail ? (
                <SofChargement minHeight={160} />
              ) : detailCompte.compte === "4663-218" ? (
                <div className="px-5 py-10 text-center text-[13.5px] text-[#64748b]">
                  RUSID : montant agrégé, pas de lignes VIDR détaillées.
                </div>
              ) : opsDetail.length === 0 ? (
                <div className="px-5 py-10 text-center text-[13.5px] text-[#64748b]">
                  Aucune opération en cache pour ce compte / mois. Lancez
                  Actualiser sur le rapprochement du mois.
                </div>
              ) : (
                <table className="w-max min-w-full border-collapse text-left text-[12.5px]">
                  <thead className="sticky top-0 z-[1] bg-[#e3f1ea] text-[#1e6650]">
                    <tr className="border-b border-[#9ecfba] text-[10.5px] font-semibold uppercase tracking-[0.03em]">
                      {COLS_VIDR.map((col) => (
                        <th
                          key={col}
                          className="whitespace-nowrap px-3 py-2"
                          style={{ fontFamily: MONO }}
                        >
                          {col}
                        </th>
                      ))}
                    </tr>
                  </thead>
                  <tbody>
                    {opsDetail.map((ligne) => (
                      <tr
                        key={String(ligne.id)}
                        className="border-b border-[#f1f5f9]"
                      >
                        {COLS_VIDR.map((col) => (
                          <td
                            key={col}
                            className="max-w-[200px] truncate whitespace-nowrap px-3 py-1.5 text-[#0f172a]"
                            style={{ fontFamily: MONO }}
                          >
                            {celluleVidr(col, ligne)}
                          </td>
                        ))}
                      </tr>
                    ))}
                  </tbody>
                </table>
              )}
            </div>
          </div>
        </div>
      ) : null}
    </div>
  );
}
