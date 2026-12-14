import { useCallback, useState } from "react";
import { ChevronRight, Loader2, RefreshCw } from "lucide-react";
import { useNavigate } from "react-router-dom";
import { toast } from "sonner";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { SofOraclePageChrome } from "@/portails/Sof/components/SofOraclePageChrome";
import { SofSeg } from "@/portails/Sof/components/SofSeg";
import { SofUniteSeg } from "@/portails/Sof/components/SofUniteSeg";
import {
  CardShell,
  Kpi,
  MONO,
  SOF_VERT,
  SofBarreFiltres,
  SofPeriodeSelect,
  SofTag,
  btnPrimaire,
  dateFr,
  tdCls,
  tdMontant,
  thCls,
  usePeriodesSof,
} from "@/portails/Sof/components/SofCards";
import { OracleChargement } from "@/portails/Sof/components/OracleChargement";
import {
  SofTableZoneChargement,
  sofChargementPagination,
} from "@/portails/Sof/components/SofTableChargement";
import {
  obtenirRapprochementTva,
  recalculerRapprochementTva,
  type FiltreRapprochementTva,
  type RapprochementTvaPage,
} from "@/portails/Sof/api/recettes/recettes-tva";
import { sofPageEnChargement, useDonneesOracle } from "@/portails/Sof/hooks/useDonneesOracle";
import {
  formaterSelonUnite,
  libelleUniteCourt,
  UNITE_MONTANT_DEFAUT, type UniteMontant,
} from "@/portails/Sof/lib/unite-montant";
import { useAuth } from "@/shared/hooks/use-auth";
import { PAGINATION } from "@/shared/config/app";

type Afficher = Extract<FiltreRapprochementTva, "tous" | "non-trouves">;

const PRESETS_TVA = ["ig-tva", "dc-xrgm-tva"];
const PAGE_SIZE_DEFAUT = 50;

export default function TvaRapprochement() {
  const { hasAnyRole } = useAuth();
  const estChef = hasAnyRole(["CHEF_SOF"]);
  const navigate = useNavigate();
  const { periodes, periodeId } = usePeriodesSof();

  const [unite, setUnite] = useState<UniteMontant>(UNITE_MONTANT_DEFAUT);
  const [afficher, setAfficher] = useState<Afficher>("tous");
  const [page, setPage] = useState(1);
  const [pageSize, setPageSize] = useState(PAGE_SIZE_DEFAUT);
  const [data, setData] = useState<RapprochementTvaPage | null>(null);
  const [chargement, setChargement] = useState(false);
  const [calcul, setCalcul] = useState(false);

  const recharger = useCallback(
    async (filtre: Afficher = afficher, pageCible = page, taille = pageSize) => {
      if (periodeId === "") return;
      setChargement(true);
      try {
        const res = await obtenirRapprochementTva(periodeId, {
          page: pageCible,
          pageSize: taille,
          filtre,
        });
        setData(res);
        setPage(res.page);
      } catch (e) {
        toast.error(e instanceof Error ? e.message : "Chargement impossible.");
      } finally {
        setChargement(false);
      }
    },
    [periodeId, afficher, page, pageSize],
  );

  const oracle = useDonneesOracle(
    PRESETS_TVA,
    async (payload) => {
      if (payload === null) {
        setData(null);
        setChargement(false);
        return;
      }
      await recharger(afficher, 1, pageSize);
    },
    { pageCode: "recettes.tva.rapprochement" },
  );
  const enChargementPage = sofPageEnChargement(
    oracle.enChargement,
    chargement,
    data != null,
  );
  const chargementPagination = sofChargementPagination(
    chargement,
    data != null,
    oracle.enChargement,
  );

  async function recalculer() {
    if (!estChef || periodeId === "") return;
    setCalcul(true);
    try {
      await recalculerRapprochementTva(periodeId);
      toast.success("Rapprochement recalculé.");
      setPage(1);
      await recharger(afficher, 1, pageSize);
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Recalcul impossible.");
    } finally {
      setCalcul(false);
    }
  }

  function changerAfficher(cle: Afficher) {
    setAfficher(cle);
    setPage(1);
    void recharger(cle, 1, pageSize);
  }

  function changerTaille(valeur: string) {
    const n =
      valeur === "all"
        ? 200
        : Number(valeur) || PAGE_SIZE_DEFAUT;
    const taille = Math.min(200, Math.max(1, n));
    setPageSize(taille);
    setPage(1);
    void recharger(afficher, 1, taille);
  }

  async function allerPage(pageCible: number) {
    setPage(pageCible);
    await recharger(afficher, pageCible, pageSize);
  }

  const lignes = data?.lignes ?? [];
  const pages = data?.pages ?? 0;
  const nombreFiltre = data?.nombre_filtre ?? lignes.length;
  const nbNonTrouves = data?.nb_non_apparies ?? 0;
  const uL = libelleUniteCourt(unite);

  const pagination =
    pages > 1 ? (
      <div className="flex items-center gap-2.5 text-[13px] text-[#475569]">
        <button
          type="button"
          disabled={page <= 1 || chargement}
          onClick={() => void allerPage(page - 1)}
          className="grid size-8 place-items-center rounded-md border border-[#cbd5e1] bg-white disabled:opacity-40"
          aria-label="Page précédente"
        >
          <ChevronRight size={16} className="rotate-180" />
        </button>
        <span className="min-w-[110px] text-center">
          Page {page} / {pages}
        </span>
        <button
          type="button"
          disabled={page >= pages || chargement}
          onClick={() => void allerPage(page + 1)}
          className="grid size-8 place-items-center rounded-md border border-[#cbd5e1] bg-white disabled:opacity-40"
          aria-label="Page suivante"
        >
          <ChevronRight size={16} />
        </button>
      </div>
    ) : null;

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        onRecharger={() => oracle.recharger()}
        rechargementDisabled={Boolean(oracle.blocageComptes)}
        rechargementEnCours={oracle.enChargement}
        synchroEnCours={oracle.synchroEnCours}
        extraitLe={oracle.extraitLe}
        messageSync={oracle.message}
        title="Rapprochement DC ↔ IG"
        description="Mandats DC recherchés dans les règlements IG."
        remplace="Analyse TVA.xlsm"
        actions={
          estChef ? (
            <button
              type="button"
              disabled={calcul || periodeId === ""}
              onClick={() => void recalculer()}
              className={btnPrimaire}
              style={{ background: SOF_VERT, border: `1px solid ${SOF_VERT}` }}
            >
              {calcul ? (
                <Loader2 size={16} className="animate-spin" />
              ) : (
                <RefreshCw size={16} />
              )}
              Recalculer
            </button>
          ) : null
        }
        onImporter={() => navigate("/sof/imports/extractions")}
        importDisabled={oracle.enChargement}
      />

      <SofOraclePageChrome oracle={oracle}>
        <SofBarreFiltres>
          <SofPeriodeSelect periodes={periodes} value={periodeId} />
          <SofSeg
            label="Afficher"
            options={[
              { cle: "tous", libelle: "Tous" },
              { cle: "non-trouves", libelle: "Non trouvés" },
            ]}
            value={afficher}
            onChange={(c) => changerAfficher(c as Afficher)}
          />
          <label className="flex items-center gap-2 text-[12.5px] text-[#64748b]">
            Par page
            <select
              value={String(pageSize)}
              onChange={(e) => changerTaille(e.target.value)}
              className="h-[34px] rounded-md border border-[#cbd5e1] bg-white px-2 text-[13px] text-[#0f172a]"
            >
              {[...new Set([...PAGINATION.OPTIONS_TAILLE, 50, 100, 200])]
                .filter((n) => n <= 200)
                .sort((a, b) => a - b)
                .map((n) => (
                  <option key={n} value={String(n)}>
                    {n}
                  </option>
                ))}
            </select>
          </label>
          <span className="flex-1" />
          <SofUniteSeg value={unite} onChange={setUnite} />
        </SofBarreFiltres>

        <div
          className="grid gap-3"
          style={{
            gridTemplateColumns:
              "repeat(auto-fit, minmax(min(100%, 200px), 1fr))",
          }}
        >
          <Kpi
            label="Mandats DC"
            valeur={(data?.nombre ?? 0).toLocaleString("fr-FR")}
            sous={`${formaterSelonUnite(data?.total_dc ?? "0", unite)} ${uL}`}
          />
          <Kpi
            label="Non trouvés dans IG"
            valeur={nbNonTrouves.toLocaleString("fr-FR")}
            sous={`Écart ${formaterSelonUnite(data?.ecart ?? "0", unite)} ${uL}`}
            accent="#b45309"
            fg={nbNonTrouves > 0 ? "#b91c1c" : "#0f172a"}
          />
        </div>

        <CardShell
          title="Mandats DC"
          sub={
            data?.message ??
            (afficher === "non-trouves"
              ? `Mandats absents des règlements IG · ${nombreFiltre.toLocaleString("fr-FR")} ligne${nombreFiltre > 1 ? "s" : ""}${pages > 1 ? ` · page ${page}/${pages}` : ""}`
              : `Non trouvé surligné · ${nombreFiltre.toLocaleString("fr-FR")} ligne${nombreFiltre > 1 ? "s" : ""}${pages > 1 ? ` · page ${page}/${pages}` : ""}`)
          }
          headRight={pagination}
        >
          {enChargementPage ? (
            <OracleChargement progression={oracle.progression} />
          ) : (
            <SofTableZoneChargement chargement={chargementPagination}>
            <div className="overflow-x-auto">
              <table
                className="w-full border-collapse"
                style={{ minWidth: 760 }}
              >
              <thead>
                <tr className="border-b border-[#e2e8f0] bg-[#f8fafc]">
                  <th className={`${thCls} text-left`}>N° émission</th>
                  <th className={`${thCls} text-left`}>Date</th>
                  <th className={`${thCls} text-left`}>Société</th>
                  <th className={`${thCls} text-right`}>Montant</th>
                  <th className={`${thCls} text-left`}>Statut</th>
                </tr>
              </thead>
              <tbody>
                {lignes.length === 0 ? (
                  <tr>
                    <td
                      colSpan={5}
                      className="px-4 py-6 text-center text-[13.5px] text-[#64748b]"
                    >
                      {data?.message ?? "Aucun mandat."}
                    </td>
                  </tr>
                ) : (
                  lignes.map((l) => (
                    <tr
                      key={l.id}
                      className="border-b border-[#eef2f4]"
                      style={{ background: l.apparie ? undefined : "#fef3c7" }}
                    >
                      <td className={tdCls} style={{ fontFamily: MONO }}>
                        {l.dc.n_emis ?? "—"}
                      </td>
                      <td className={tdCls} style={{ fontFamily: MONO }}>
                        {dateFr(l.dc.d_emis)}
                      </td>
                      <td className={tdCls}>{l.dc.nom ?? "—"}</td>
                      <td className={tdCls} style={tdMontant}>
                        {formaterSelonUnite(l.dc.montant ?? "0", unite)}
                      </td>
                      <td className={tdCls}>
                        {l.apparie ? (
                          <SofTag ton="ok">Trouvé dans IG</SofTag>
                        ) : (
                          <SofTag ton="rose">Non trouvé</SofTag>
                        )}
                      </td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
            </div>
            </SofTableZoneChargement>
          )}
          {pagination && !enChargementPage && lignes.length > 0 ? (
            <div className="flex justify-end border-t border-[#e2e8f0] px-4 py-3">
              {pagination}
            </div>
          ) : null}
        </CardShell>
      </SofOraclePageChrome>
    </div>
  );
}
