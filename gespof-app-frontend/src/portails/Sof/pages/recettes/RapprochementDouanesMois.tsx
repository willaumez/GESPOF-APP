import {
  Fragment,
  useCallback,
  useMemo,
  useState,
  type CSSProperties,
} from "react";
import { Check, ChevronRight, Loader2, MessageSquare, X } from "lucide-react";
import { useNavigate } from "react-router-dom";
import { toast } from "sonner";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { SofOraclePageChrome } from "@/portails/Sof/components/SofOraclePageChrome";
import { SofUniteSeg } from "@/portails/Sof/components/SofUniteSeg";
import { OracleChargement } from "@/portails/Sof/components/OracleChargement";
import { SofChargement } from "@/portails/Sof/components/SofTableChargement";
import {
  enregistrerLigneRapprochementDouane,
  obtenirRapprochementDouane,
  validerRapprochementDouane,
  type LigneRapprochement,
  type RapprochementDouanePage,
} from "@/portails/Sof/api/recettes/recettes-douanieres-pages";
import {
  obtenirCompteDouane,
  type RapprochementCompteDetail,
} from "@/portails/Sof/api/imports/ig-operations-douanes";
import {
  COLS_VIDR,
  celluleVidr,
  type LigneIgOperationVidr,
} from "@/portails/Sof/components/imports/ig-vidr";
import { sofPageEnChargement, useDonneesOracle } from "@/portails/Sof/hooks/useDonneesOracle";
import { usePeriode } from "@/portails/Sof/hooks/PeriodeContext";
import {
  formaterSelonUnite,
  UNITE_MONTANT_DEFAUT, type UniteMontant,
} from "@/portails/Sof/lib/unite-montant";
import { useAuth } from "@/shared/hooks/use-auth";
import { formatMontant } from "@/shared/lib/format";

const SOF_VERT = "#2a7f62";
const MONO = '"IBM Plex Mono", ui-monospace, monospace';

function parseMontant(v: string): number {
  const n = Number(
    String(v)
      .replace(/[\s\u00A0\u202F']/g, "")
      .replace(",", "."),
  );
  return Number.isFinite(n) ? n : 0;
}

function versFcfa(affiche: string, unite: UniteMontant): string {
  const n = parseMontant(affiche);
  if (unite === "M") return (n * 1e6).toFixed(2);
  if (unite === "Md") return (n * 1e9).toFixed(2);
  return n.toFixed(2);
}

function typeDepuisCompte(compte: string, groupeLibelle: string): string {
  if (compte.startsWith("4784-1")) return "DOUANE A CRÉDIT";
  if (compte.startsWith("4784-2")) return "DOUANE AU COMPTANT";
  if (compte.startsWith("4784-3")) return "DOUANE MANUELLE";
  if (compte === "4663-218") return "RUSID";
  if (compte.startsWith("1812")) return "COMPTE DE TRANSFERT";
  return groupeLibelle.toUpperCase();
}

function libelleTotalGroupe(groupeLibelle: string, type: string): string {
  switch (type) {
    case "DOUANE A CRÉDIT":
      return "Total Douane à Crédit";
    case "DOUANE AU COMPTANT":
      return "Total Douane au Comptant";
    case "DOUANE MANUELLE":
      return "Total Douane Manuelle";
    case "RUSID":
      return "Total RUSID";
    case "COMPTE DE TRANSFERT":
      return "Total Compte de Transfert";
    default:
      return groupeLibelle.startsWith("Total")
        ? groupeLibelle
        : `Total ${groupeLibelle}`;
  }
}

const PRESETS_DOUANES = ["ig-douanes", "ig-rusid"];

export default function RapprochementDouanesMois() {
  const { hasAnyRole } = useAuth();
  const estChef = hasAnyRole(["CHEF_SOF"]);
  const navigate = useNavigate();
  const { periodeSof } = usePeriode();
  const periodeId = periodeSof?.id ?? null;

  const [unite, setUnite] = useState<UniteMontant>(UNITE_MONTANT_DEFAUT);
  const [data, setData] = useState<RapprochementDouanePage | null>(null);
  const [chargement, setChargement] = useState(true);
  const [enCours, setEnCours] = useState(false);
  const [brouillonsExt, setBrouillonsExt] = useState<Record<string, string>>(
    {},
  );
  const [commentaireCle, setCommentaireCle] = useState<string | null>(null);
  const [commentaireTexte, setCommentaireTexte] = useState("");

  const [detailLigne, setDetailLigne] = useState<LigneRapprochement | null>(
    null,
  );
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
      setBrouillonsExt({});
      setChargement(false);
      return;
    }
    setChargement(true);
    try {
      const res = await obtenirRapprochementDouane(periodeId);
      setData(res);
      setBrouillonsExt({});
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Chargement impossible.");
    } finally {
      setChargement(false);
    }
  }, [periodeId]);

  const oracle = useDonneesOracle(
    PRESETS_DOUANES,
    async (payload) => {
      if (payload === null) {
        setData(null);
        setBrouillonsExt({});
        setChargement(false);
        return;
      }
      if (payload !== undefined && Array.isArray(payload.groupes)) {
        setData(payload as unknown as RapprochementDouanePage);
        setBrouillonsExt({});
        setChargement(false);
        return;
      }
      await recharger();
    },
    { pageCode: "recettes.douanes.rapprochement" },
  );
  const modeApercu = oracle.mode === "apercu" || data?.mode === "apercu";
  const enChargementPage = sofPageEnChargement(
    oracle.enChargement,
    chargement,
    data != null,
  );

  const groupes = data?.groupes ?? [];
  const lignes = useMemo(
    () => groupes.flatMap((g) => g.lignes),
    [groupes],
  );
  const ecartsCommentes = data?.ecarts_commentes ?? false;
  const moisLibelle = data?.periode?.mois_libelle
    ? data.periode.mois_libelle.charAt(0).toUpperCase() +
      data.periode.mois_libelle.slice(1)
    : "Mois";

  function externeFcfa(l: LigneRapprochement): string {
    if (brouillonsExt[l.cle] !== undefined) {
      return versFcfa(brouillonsExt[l.cle], unite);
    }
    return l.montant_externe;
  }

  function ecartAffiche(l: LigneRapprochement): number {
    return parseMontant(l.montant_domf) - parseMontant(externeFcfa(l));
  }

  /** Valeur d'écart après le même arrondi que l'affichage (évite le jaune sur « 0 »). */
  function ecartArrondiAffiche(montantFcfa: number): number {
    if (unite === "M") return Number((montantFcfa / 1e6).toFixed(2));
    if (unite === "Md") return Number((montantFcfa / 1e9).toFixed(2));
    return Number(montantFcfa.toFixed(0));
  }

  /** Jaune si écart affiché > 0 ; rouge si < 0 (DRPHP > DOMF) ; neutre si 0. */
  function styleEcart(montantFcfa: number, neutre: string): CSSProperties {
    const affiche = ecartArrondiAffiche(montantFcfa);
    if (affiche === 0) {
      return { fontFamily: MONO, color: neutre };
    }
    if (affiche < 0) {
      return {
        fontFamily: MONO,
        fontWeight: 600,
        color: "#b91c1c",
        background: "#fee2e2",
      };
    }
    return {
      fontFamily: MONO,
      fontWeight: 600,
      color: "#92400e",
      background: "#fef3c7",
    };
  }

  async function sauverExterne(l: LigneRapprochement) {
    if (!estChef || periodeId == null) return;
    const brut = brouillonsExt[l.cle];
    if (brut === undefined) return;
    try {
      await enregistrerLigneRapprochementDouane({
        periode_id: periodeId,
        cle: l.cle,
        montant_externe: versFcfa(brut, unite),
      });
      setBrouillonsExt((b) => {
        const n = { ...b };
        delete n[l.cle];
        return n;
      });
      await recharger();
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Enregistrement impossible.");
    }
  }

  function ouvrirCommentaire(l: LigneRapprochement) {
    setCommentaireCle(l.cle);
    setCommentaireTexte(l.commentaire ?? "");
  }

  async function enregistrerCommentaire() {
    if (!estChef || periodeId == null || !commentaireCle) return;
    setEnCours(true);
    try {
      await enregistrerLigneRapprochementDouane({
        periode_id: periodeId,
        cle: commentaireCle,
        commentaire: commentaireTexte,
      });
      setCommentaireCle(null);
      toast.success("Commentaire enregistré.");
      await recharger();
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Enregistrement impossible.");
    } finally {
      setEnCours(false);
    }
  }

  async function valider() {
    if (!estChef || periodeId == null) return;
    if (modeApercu) {
      toast.error(
        "Validation refusée : aperçu (plage partielle). Placez le début au 1er du mois.",
      );
      return;
    }
    if (!ecartsCommentes) {
      toast.error("Commentez d'abord les écarts.");
      return;
    }
    setEnCours(true);
    try {
      const res = await validerRapprochementDouane(periodeId);
      setData(res);
      toast.success("Rapprochement validé.");
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Validation impossible.");
    } finally {
      setEnCours(false);
    }
  }

  async function chargerOpsDetail(
    l: LigneRapprochement,
    pageCible = 1,
    force = false,
  ) {
    if (periodeId == null) return;
    setChargementDetail(true);
    try {
      if (l.cle === "4663-218") {
        setOpsDetail([]);
        setOpsDetailPage(1);
        setOpsDetailPages(0);
        setOpsDetailNombre(0);
        setRapproDetail({
          cle: l.cle,
          libelle: l.libelle,
          montant_domf: l.montant_domf,
          montant_externe: externeFcfa(l),
          ecart: String(ecartAffiche(l)),
          commentaire: l.commentaire,
          valide: l.valide ?? false,
        });
        return;
      }
      const res = await obtenirCompteDouane({
        compte: l.cle,
        periode_id: periodeId,
        page: pageCible,
        page_size: 100,
        force,
      });
      setOpsDetail((res.lignes ?? []) as LigneIgOperationVidr[]);
      setOpsDetailPage(res.page || pageCible);
      setOpsDetailPages(res.pages ?? 0);
      setOpsDetailNombre(res.nombre ?? 0);
      setRapproDetail(
        res.rapprochement ?? {
          cle: l.cle,
          libelle: l.libelle,
          montant_domf: l.montant_domf,
          montant_externe: externeFcfa(l),
          ecart: String(ecartAffiche(l)),
          commentaire: l.commentaire,
          valide: l.valide ?? false,
        },
      );
      if (res.message && (res.nombre ?? 0) === 0) {
        toast.message(res.message);
      }
    } catch (e) {
      toast.error(
        e instanceof Error
          ? e.message
          : "Impossible de charger les opérations du compte.",
      );
    } finally {
      setChargementDetail(false);
    }
  }

  async function ouvrirDetail(l: LigneRapprochement) {
    if (periodeId == null) return;
    setDetailLigne(l);
    setOpsDetail([]);
    setOpsDetailPage(1);
    setOpsDetailPages(0);
    setOpsDetailNombre(0);
    setRapproDetail(null);
    await chargerOpsDetail(l, 1);
  }

  const totalDomf = lignes.reduce((s, l) => s + parseMontant(l.montant_domf), 0);
  const totalDrphp = lignes.reduce((s, l) => s + parseMontant(externeFcfa(l)), 0);
  const ecartTotal = totalDomf - totalDrphp;

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        onRecharger={() => oracle.recharger()}
        rechargementDisabled={Boolean(oracle.blocageComptes)}
        rechargementEnCours={oracle.enChargement}
        synchroEnCours={oracle.synchroEnCours}
        extraitLe={oracle.extraitLe}
        messageSync={oracle.message}
        title="Rapprochement du mois"
        description="Montants DOMF et DRPHP par compte. Tout écart non nul doit être commenté avant validation."
        actions={
          estChef ? (
            <div className="flex flex-wrap gap-2">
              <button
                type="button"
                onClick={() => {
                  const avecEcart = lignes.find(
                    (l) => Math.abs(ecartAffiche(l)) > 0.005 && !l.commentaire,
                  );
                  if (avecEcart) ouvrirCommentaire(avecEcart);
                  else if (lignes[0]) ouvrirCommentaire(lignes[0]);
                }}
                className="inline-flex h-[38px] items-center gap-2 rounded-md border border-[#cbd5e1] bg-white px-3.5 text-[13.5px] font-semibold text-[#0f172a] hover:brightness-95"
              >
                <MessageSquare size={16} />
                {ecartsCommentes ? "Écart commenté" : "Commenter un écart"}
              </button>
              <button
                type="button"
                onClick={() => void valider()}
                disabled={enCours || !ecartsCommentes || modeApercu}
                title={
                  modeApercu
                    ? "Validation refusée en mode aperçu"
                    : ecartsCommentes
                      ? undefined
                      : "Commentez d'abord les écarts"
                }
                className="inline-flex h-[38px] items-center gap-2 rounded-md px-3.5 text-[13.5px] font-semibold text-white hover:brightness-95 disabled:cursor-not-allowed disabled:opacity-50"
                style={{
                  background: SOF_VERT,
                  border: `1px solid ${SOF_VERT}`,
                }}
              >
                {enCours ? (
                  <Loader2 size={16} className="animate-spin" />
                ) : (
                  <Check size={16} strokeWidth={2.4} />
                )}
                Valider
              </button>
            </div>
          ) : null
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
                Rapprochement du mois
              </span>
              <p className="text-[12.5px] text-[#64748b]">
                Cliquez une ligne pour voir le détail des opérations · DOMF =
                somme M_REGL du compte
                {moisLibelle !== "Mois" ? ` · ${moisLibelle}` : ""}
                {data?.periode?.exercice_annee
                  ? ` ${data.periode.exercice_annee}`
                  : ""}
                {data?.valide ? " · Validé" : ""}
              </p>
            </div>
            <div className="ml-auto flex flex-wrap items-end gap-x-3.5 gap-y-2">
              <SofUniteSeg value={unite} onChange={setUnite} />
            </div>
          </div>

          {enChargementPage ? (
            <OracleChargement progression={oracle.progression} />
          ) : (
            <div className="overflow-x-auto">
              <table className="w-full min-w-[860px] border-collapse text-[13px]">
                <thead>
                  <tr className="bg-[#1e6650] text-[11px] font-semibold uppercase tracking-[0.04em] text-white">
                    <th rowSpan={2} className="border border-[#14533f] px-2 py-2 text-left">
                      Types
                    </th>
                    <th rowSpan={2} className="border border-[#14533f] px-2 py-2 text-left">
                      Comptes
                    </th>
                    <th rowSpan={2} className="border border-[#14533f] px-2 py-2 text-left">
                      Libellés comptes
                    </th>
                    <th
                      colSpan={3}
                      className="border border-[#14533f] px-2 py-2 text-center"
                    >
                      {moisLibelle}
                    </th>
                  </tr>
                  <tr className="text-[11px] font-semibold uppercase tracking-[0.03em] text-white">
                    <th
                      className="border border-[#14533f] px-2 py-2 text-right"
                      style={{ background: "#2a7f62" }}
                    >
                      DOMF (1)
                    </th>
                    <th
                      className="border border-[#a16207] px-2 py-2 text-right"
                      style={{ background: "#eab308", color: "#0f172a" }}
                    >
                      DRPHP (2)
                    </th>
                    <th
                      className="border border-[#1d4ed8] px-2 py-2 text-right"
                      style={{ background: "#3b82f6" }}
                    >
                      ÉCART (1-2)
                    </th>
                  </tr>
                </thead>
                <tbody>
                  {groupes.length === 0 ? (
                    <tr>
                      <td
                        colSpan={6}
                        className="px-4 py-10 text-center text-[#64748b]"
                      >
                        {data?.message ?? "Aucune ligne."}
                      </td>
                    </tr>
                  ) : (
                    groupes.map((g) => {
                      const type =
                        g.lignes[0] != null
                          ? typeDepuisCompte(g.lignes[0].cle, g.libelle)
                          : g.libelle.toUpperCase();
                      const sumDomf = g.lignes.reduce(
                        (s, l) => s + parseMontant(l.montant_domf),
                        0,
                      );
                      const sumExt = g.lignes.reduce(
                        (s, l) => s + parseMontant(externeFcfa(l)),
                        0,
                      );
                      const sumEcart = sumDomf - sumExt;
                      return (
                        <Fragment key={g.libelle}>
                          {g.lignes.map((l, idx) => {
                            const ecart = ecartAffiche(l);
                            return (
                              <tr
                                key={l.cle}
                                className="cursor-pointer border-b border-dotted border-[#b7dccb] hover:bg-[#f0fdf4]"
                                onClick={() => void ouvrirDetail(l)}
                              >
                                {idx === 0 ? (
                                  <td
                                    rowSpan={g.lignes.length}
                                    className={
                                      type === "DOUANE MANUELLE"
                                        ? "relative w-[52px] border-r border-[#cce3d8] bg-[#f4faf7] p-0"
                                        : "relative w-[44px] border-r border-[#cce3d8] bg-[#f4faf7] p-0"
                                    }
                                    style={{ verticalAlign: "middle" }}
                                  >
                                    <div
                                      className={
                                        g.lignes.length === 1
                                          ? "flex items-center justify-center px-0.5 py-2"
                                          : "absolute inset-0 flex items-center justify-center overflow-hidden px-0.5"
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
                                  className="px-2 py-1.5 text-[#0f172a]"
                                  style={{ fontFamily: MONO }}
                                >
                                  {l.cle}
                                </td>
                                <td className="px-2 py-1.5 font-medium text-[#0f172a]">
                                  {l.libelle}
                                </td>
                                <td
                                  className="px-2 py-1.5 text-right text-[#0f172a]"
                                  style={{ fontFamily: MONO }}
                                >
                                  {formaterSelonUnite(l.montant_domf, unite)}
                                </td>
                                <td
                                  className="px-2 py-1.5"
                                  onClick={(e) => e.stopPropagation()}
                                >
                                  {estChef ? (
                                    <input
                                      type="text"
                                      inputMode="decimal"
                                      disabled={enCours}
                                      value={
                                        brouillonsExt[l.cle] !== undefined
                                          ? brouillonsExt[l.cle]
                                          : formaterSelonUnite(
                                              l.montant_externe,
                                              unite,
                                            )
                                      }
                                      onChange={(e) =>
                                        setBrouillonsExt((b) => ({
                                          ...b,
                                          [l.cle]: e.target.value,
                                        }))
                                      }
                                      onBlur={() => void sauverExterne(l)}
                                      className="h-[28px] w-full rounded border border-[#cbd5e1] bg-white px-1.5 text-right text-[12.5px] outline-none"
                                      style={{
                                        fontFamily: MONO,
                                        fontVariantNumeric: "tabular-nums",
                                      }}
                                    />
                                  ) : (
                                    <span
                                      className="block w-full text-right"
                                      style={{ fontFamily: MONO }}
                                    >
                                      {formaterSelonUnite(
                                        l.montant_externe,
                                        unite,
                                      )}
                                    </span>
                                  )}
                                </td>
                                <td
                                  className="px-2 py-1.5 text-right"
                                  style={styleEcart(ecart, "#0f172a")}
                                >
                                  {formaterSelonUnite(ecart.toFixed(2), unite)}
                                </td>
                              </tr>
                            );
                          })}
                          <tr className="border-y border-[#9ecfba] bg-[#e3f1ea] text-[13px] font-semibold text-[#1e6650]">
                            <td className="px-2 py-2" colSpan={3}>
                              {libelleTotalGroupe(g.libelle, type)}
                            </td>
                            <td
                              className="px-2 py-2 text-right"
                              style={{ fontFamily: MONO }}
                            >
                              {formaterSelonUnite(sumDomf.toFixed(2), unite)}
                            </td>
                            <td
                              className="px-2 py-2 text-right"
                              style={{ fontFamily: MONO }}
                            >
                              {formaterSelonUnite(sumExt.toFixed(2), unite)}
                            </td>
                            <td
                              className="px-2 py-2 text-right"
                              style={styleEcart(sumEcart, "#1e6650")}
                            >
                              {formaterSelonUnite(sumEcart.toFixed(2), unite)}
                            </td>
                          </tr>
                        </Fragment>
                      );
                    })
                  )}
                </tbody>
                {lignes.length > 0 ? (
                  <tfoot>
                    <tr className="bg-[#d8eee4] text-[13px] font-bold text-[#14533f]">
                      <td className="px-2 py-2.5" colSpan={3}>
                        Total général
                      </td>
                      <td
                        className="px-2 py-2.5 text-right"
                        style={{ fontFamily: MONO }}
                      >
                        {formaterSelonUnite(totalDomf.toFixed(2), unite)}
                      </td>
                      <td
                        className="px-2 py-2.5 text-right"
                        style={{ fontFamily: MONO }}
                      >
                        {formaterSelonUnite(totalDrphp.toFixed(2), unite)}
                      </td>
                      <td
                        className="px-2 py-2.5 text-right"
                        style={styleEcart(ecartTotal, "#14533f")}
                      >
                        {formaterSelonUnite(ecartTotal.toFixed(2), unite)}
                      </td>
                    </tr>
                  </tfoot>
                ) : null}
              </table>
            </div>
          )}
        </section>
      </SofOraclePageChrome>

      {/* Modal détail opérations du compte */}
      {detailLigne ? (
        <div
          className="fixed inset-0 z-[60] flex items-center justify-center p-5"
          style={{ background: "rgba(15,23,42,.45)" }}
          role="dialog"
          aria-modal
          onClick={() => setDetailLigne(null)}
        >
          <div
            className="flex max-h-[calc(100vh-2.5rem)] w-max min-w-[min(720px,calc(100vw-2.5rem))] max-w-[calc(100vw-2.5rem)] flex-col overflow-hidden bg-white"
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
                    Détail des opérations · {detailLigne.cle}
                  </h2>
                  <p className="mt-1 text-[13px] text-[#64748b]">
                    {detailLigne.libelle}
                    {opsDetailNombre > 0
                      ? ` · ${opsDetailNombre.toLocaleString("fr-FR")} opérations`
                      : ""}
                    {opsDetailPages > 1
                      ? ` · page ${opsDetailPage}/${opsDetailPages}`
                      : ""}
                    {" · Postgres"}
                  </p>
                </div>

                {(rapproDetail ?? detailLigne) ? (
                  <div className="grid min-w-0 flex-1 grid-cols-3 gap-3 px-2 text-[12.5px]">
                    <div>
                      <div className="text-[10.5px] font-semibold uppercase tracking-[0.04em] text-[#1e6650]">
                        DOMF (1)
                      </div>
                      <div
                        className="mt-0.5 font-semibold text-[#0f172a]"
                        style={{ fontFamily: MONO }}
                      >
                        {formatMontant(
                          (rapproDetail ?? detailLigne).montant_domf,
                        )}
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
                        {formatMontant(
                          rapproDetail?.montant_externe ??
                            externeFcfa(detailLigne),
                        )}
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
                        {formatMontant(
                          rapproDetail?.ecart ??
                            String(ecartAffiche(detailLigne)),
                        )}
                      </div>
                    </div>
                  </div>
                ) : null}

                <div className="flex shrink-0 items-center gap-2">
                  {opsDetailPages > 1 ? (
                    <div className="flex items-center gap-2 text-[12.5px] text-[#475569]">
                      <button
                        type="button"
                        disabled={opsDetailPage <= 1 || chargementDetail}
                        onClick={() =>
                          void chargerOpsDetail(detailLigne, opsDetailPage - 1)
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
                          void chargerOpsDetail(detailLigne, opsDetailPage + 1)
                        }
                        className="grid size-8 place-items-center rounded-md border border-[#cbd5e1] bg-white disabled:opacity-40"
                        aria-label="Page suivante"
                      >
                        <ChevronRight size={16} />
                      </button>
                    </div>
                  ) : null}
                  {estChef ? (
                    <button
                      type="button"
                      onClick={() => {
                        ouvrirCommentaire(detailLigne);
                      }}
                      className="inline-flex h-9 items-center gap-1.5 rounded-md border border-[#cbd5e1] bg-white px-3 text-[12.5px] font-semibold text-[#0f172a]"
                    >
                      <MessageSquare size={14} />
                      Commenter
                    </button>
                  ) : null}
                  <button
                    type="button"
                    onClick={() => setDetailLigne(null)}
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
              ) : detailLigne.cle === "4663-218" ? (
                <div className="px-5 py-10 text-center text-[13.5px] text-[#64748b]">
                  RUSID : montant agrégé (F8 / MCPT), pas de lignes VIDR
                  détaillées.
                  <div
                    className="mt-3 text-[20px] font-semibold text-[#0f172a]"
                    style={{ fontFamily: MONO }}
                  >
                    {formatMontant(detailLigne.montant_domf)}
                  </div>
                </div>
              ) : opsDetail.length === 0 ? (
                <div className="px-5 py-10 text-center text-[13.5px] text-[#64748b]">
                  Aucune opération pour ce compte sur la période. Lancez
                  l&apos;extraction Douanes.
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
                        key={ligne.id}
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

      {commentaireCle ? (
        <div
          className="fixed inset-0 z-[70] flex items-center justify-center p-5"
          style={{ background: "rgba(15,23,42,.45)" }}
          role="dialog"
          aria-modal
          onClick={() => setCommentaireCle(null)}
        >
          <div
            className="flex w-full max-w-[520px] flex-col bg-white"
            style={{
              borderRadius: 10,
              boxShadow: "0 24px 48px -12px rgba(15,23,42,.35)",
            }}
            onClick={(e) => e.stopPropagation()}
          >
            <div
              className="border-b border-[#e2e8f0]"
              style={{ padding: "20px 24px" }}
            >
              <h2
                className="m-0 text-[19px] font-semibold"
                style={{ fontFamily: '"IBM Plex Serif", serif' }}
              >
                Commenter l&apos;écart DOMF / DRPHP
              </h2>
              <p className="mt-1 text-[13.5px] text-[#64748b]">
                {lignes.find((x) => x.cle === commentaireCle)?.libelle}
              </p>
            </div>
            <div style={{ padding: "18px 24px" }}>
              <label className="flex flex-col gap-1.5">
                <span className="text-[12.5px] font-semibold text-[#334155]">
                  Commentaire
                </span>
                <textarea
                  value={commentaireTexte}
                  onChange={(e) => setCommentaireTexte(e.target.value)}
                  rows={3}
                  className="rounded-md border border-[#cbd5e1] px-2.5 py-2 text-[13.5px] leading-normal outline-none"
                />
              </label>
            </div>
            <div
              className="flex justify-end gap-2 border-t border-[#e2e8f0] bg-[#f8fafc]"
              style={{ padding: "14px 24px" }}
            >
              <button
                type="button"
                onClick={() => setCommentaireCle(null)}
                className="h-[38px] rounded-md border border-[#cbd5e1] bg-white px-4 text-[13.5px] font-semibold text-[#334155]"
              >
                Annuler
              </button>
              <button
                type="button"
                disabled={enCours}
                onClick={() => void enregistrerCommentaire()}
                className="h-[38px] rounded-md px-4 text-[13.5px] font-semibold text-white disabled:opacity-50"
                style={{ background: SOF_VERT }}
              >
                Enregistrer
              </button>
            </div>
          </div>
        </div>
      ) : null}
    </div>
  );
}
