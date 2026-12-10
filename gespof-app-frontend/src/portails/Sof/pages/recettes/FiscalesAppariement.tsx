import { useCallback, useEffect, useState } from "react";
import { useNavigate } from "react-router-dom";
import { toast } from "sonner";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { SofOraclePageChrome } from "@/portails/Sof/components/SofOraclePageChrome";
import {
  SofPageSizeSelect,
  SofTablePager,
} from "@/portails/Sof/components/SofTablePager";
import {
  CardShell,
  MONO,
  SofBarreFiltres,
  SofPeriodeSelect,
  tdCls,
  thCls,
  usePeriodesSof,
} from "@/portails/Sof/components/SofCards";
import { OracleChargement } from "@/portails/Sof/components/OracleChargement";
import {
  SofTableZoneChargement,
  sofChargementPagination,
} from "@/portails/Sof/components/SofTableChargement";
import {
  obtenirFiscalesAppariement,
  type FiscalesAppariementPage,
  type LigneAppariementFiscal,
  type OngletAppariementFiscal,
} from "@/portails/Sof/api/recettes/recettes-fiscales";
import { sofPageEnChargement, useDonneesOracle } from "@/portails/Sof/hooks/useDonneesOracle";
import { formatMontant } from "@/shared/lib/format";

const PRESETS = ["ig-recettes-fiscales"];
const PAGE_SIZE_DEFAUT = 50;

function dateFr(iso: string | null | undefined): string {
  if (!iso) return "—";
  const [y, m, d] = iso.split("-");
  if (!y || !m || !d) return iso;
  return `${d}/${m}/${y}`;
}

/**
 * Transferts ↔ prises en charge — SPEC §5.3 (Methods.RecettesImpots).
 */
export default function FiscalesAppariement() {
  const navigate = useNavigate();
  const { periodes, periodeId } = usePeriodesSof();
  const [tab, setTab] = useState<OngletAppariementFiscal>("ok");
  const [page, setPage] = useState(1);
  const [pageSize, setPageSize] = useState(PAGE_SIZE_DEFAUT);
  const [data, setData] = useState<FiscalesAppariementPage | null>(null);
  const [chargement, setChargement] = useState(false);

  const recharger = useCallback(
    async (
      ongletCible: OngletAppariementFiscal = tab,
      pageCible = page,
      taille = pageSize,
    ) => {
      if (periodeId === "") return;
      setChargement(true);
      try {
        const res = await obtenirFiscalesAppariement(Number(periodeId), {
          page: pageCible,
          pageSize: taille,
          onglet: ongletCible,
        });
        setData(res);
        setPage(res.page ?? pageCible);
      } catch (e) {
        toast.error(e instanceof Error ? e.message : "Chargement impossible.");
      } finally {
        setChargement(false);
      }
    },
    [periodeId, tab, page, pageSize],
  );

  const oracle = useDonneesOracle(
    PRESETS,
    async (payload) => {
      if (payload === null) {
        setData(null);
        setChargement(false);
        return;
      }
      await recharger(tab, 1, pageSize);
    },
    { pageCode: "recettes.fiscales.appariement" },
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

  useEffect(() => {
    if (oracle.etat !== "pret" && oracle.etat !== "erreur") return;
    void recharger(tab, 1, pageSize);
    // eslint-disable-next-line react-hooks/exhaustive-deps -- onglet / taille ; 1er load = onPret
  }, [tab, pageSize]);

  const lignes: LigneAppariementFiscal[] =
    data?.lignes ??
    (tab === "ok"
      ? (data?.apparies ?? [])
      : tab === "amb"
        ? (data?.ambigus ?? [])
        : (data?.non_apparies ?? []));

  const stats = data?.stats;
  const pages = data?.pages ?? 0;
  const nombreFiltre = data?.nombre_filtre ?? lignes.length;

  const changerOnglet = (id: OngletAppariementFiscal) => {
    setTab(id);
    setPage(1);
  };

  return (
    <div className="flex flex-col gap-6">
      <SofPageHeader
        onRecharger={() => oracle.recharger()}
        rechargementDisabled={Boolean(oracle.blocageComptes)}
        rechargementEnCours={oracle.enChargement}
        synchroEnCours={oracle.synchroEnCours}
        extraitLe={oracle.extraitLe}
        messageSync={oracle.message}
        title="Transferts ↔ prises en charge"
        description="Appariement 1812 ↔ 4781/4783 sur matricule + montant (un à un). Cas ambigus à trancher par l'agent."
        remplace="Methods.RecettesImpots · SPEC §5.3"
        onImporter={() => navigate("/sof/imports/extractions")}
        importDisabled={oracle.enChargement}
      />

      <SofOraclePageChrome oracle={oracle}>
        <SofBarreFiltres>
          <SofPeriodeSelect periodes={periodes} value={periodeId} />
          <SofPageSizeSelect
            value={pageSize}
            onChange={(n) => {
              setPageSize(n);
              setPage(1);
            }}
          />
          <span className="flex-1" />
          <SofTablePager
            page={page}
            pages={pages}
            disabled={chargement}
            onPage={(p) => {
              setPage(p);
              void recharger(tab, p, pageSize);
            }}
          />
        </SofBarreFiltres>

        {data?.message ? (
          <p className="text-[13.5px] text-[#64748b]">{data.message}</p>
        ) : null}

        <div className="flex gap-1 border-b border-[#e2e8f0]">
          {(
            [
              ["ok", `Appariés · ${stats?.nb_apparies ?? 0}`],
              ["amb", `Ambigus · ${stats?.nb_ambigus ?? 0}`],
              ["non", `Non appariés · ${stats?.nb_non_apparies ?? 0}`],
            ] as const
          ).map(([id, label]) => (
            <button
              key={id}
              type="button"
              onClick={() => changerOnglet(id)}
              className="px-3.5 py-2 text-[13.5px] font-medium"
              style={{
                color: tab === id ? "#1e6650" : "#64748b",
                borderBottom:
                  tab === id ? "2px solid #2a7f62" : "2px solid transparent",
              }}
            >
              {label}
            </button>
          ))}
        </div>

        {enChargementPage ? (
          <OracleChargement progression={oracle.progression} />
        ) : (
          <SofTableZoneChargement chargement={chargementPagination}>
          <div className="grid gap-4 lg:grid-cols-2">
            <CardShell
              title="Transferts 1812"
              sub={`${nombreFiltre.toLocaleString("fr-FR")} ligne(s)${pages > 1 ? ` · page ${page}/${pages}` : ""}`}
            >
              <div className="overflow-x-auto">
              <table className="w-full border-collapse">
                <thead>
                  <tr className="border-b border-[#e2e8f0] bg-[#f8fafc]">
                    <th className={thCls} style={{ textAlign: "left" }}>
                      Date
                    </th>
                    <th className={thCls} style={{ textAlign: "left" }}>
                      Matricule
                    </th>
                    <th className={thCls} style={{ textAlign: "left" }}>
                      Société
                    </th>
                    <th className={thCls} style={{ textAlign: "right" }}>
                      Montant
                    </th>
                    <th className={thCls} style={{ textAlign: "left" }}>
                      RF
                    </th>
                  </tr>
                </thead>
                <tbody>
                  {lignes.length === 0 ? (
                    <tr>
                      <td
                        colSpan={5}
                        className={`${tdCls} text-center text-[#64748b]`}
                      >
                        Aucune ligne.
                      </td>
                    </tr>
                  ) : (
                    lignes.map((x) => (
                      <tr
                        key={`tr-${x.id ?? x.n_mattir}-${x.m_regl}`}
                        className="border-b border-[#f1f5f9]"
                      >
                        <td className={tdCls} style={{ fontFamily: MONO }}>
                          {dateFr(x.d_cpta)}
                        </td>
                        <td className={tdCls} style={{ fontFamily: MONO }}>
                          {x.n_mattir ?? "—"}
                        </td>
                        <td className={tdCls}>
                          {x.l_tiers ?? "—"}
                          {x.petrole ? (
                            <span className="ml-1 text-[11px] text-[#b45309]">
                              · pétrole
                            </span>
                          ) : null}
                        </td>
                        <td
                          className={tdCls}
                          style={{ textAlign: "right", fontFamily: MONO }}
                        >
                          {formatMontant(Number(x.m_regl ?? 0))}
                        </td>
                        <td className={tdCls} style={{ fontFamily: MONO }}>
                          {x.code_rf ?? "—"}
                        </td>
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>
          </CardShell>

          <CardShell
            title="Prises en charge 4781 / 4783"
            sub={`${nombreFiltre.toLocaleString("fr-FR")} ligne(s)${pages > 1 ? ` · page ${page}/${pages}` : ""}`}
          >
            <div className="overflow-x-auto">
              <table className="w-full border-collapse">
                <thead>
                  <tr className="border-b border-[#e2e8f0] bg-[#f8fafc]">
                    <th className={thCls} style={{ textAlign: "left" }}>
                      Compte
                    </th>
                    <th className={thCls} style={{ textAlign: "left" }}>
                      Nature
                    </th>
                    <th className={thCls} style={{ textAlign: "left" }}>
                      Matricule
                    </th>
                    <th className={thCls} style={{ textAlign: "right" }}>
                      Montant
                    </th>
                    <th className={thCls} style={{ textAlign: "left" }}>
                      {tab === "amb" ? "Candidats" : "Clé"}
                    </th>
                  </tr>
                </thead>
                <tbody>
                  {lignes.length === 0 ? (
                    <tr>
                      <td
                        colSpan={5}
                        className={`${tdCls} text-center text-[#64748b]`}
                      >
                        Aucune ligne.
                      </td>
                    </tr>
                  ) : (
                    lignes.map((x) => {
                      const pec = x.pec;
                      return (
                        <tr
                          key={`pec-${x.id ?? x.n_mattir}-${x.m_regl}`}
                          className="border-b border-[#f1f5f9]"
                        >
                          <td className={tdCls} style={{ fontFamily: MONO }}>
                            {pec?.c_it ??
                              (tab === "non" ? "—" : x.c_it ?? "—")}
                          </td>
                          <td className={tdCls} style={{ fontFamily: MONO }}>
                            {pec?.c_nat ?? "—"}
                          </td>
                          <td className={tdCls} style={{ fontFamily: MONO }}>
                            {tab === "non"
                              ? "—"
                              : (pec?.n_mattir ?? x.n_mattir ?? "—")}
                          </td>
                          <td
                            className={tdCls}
                            style={{ textAlign: "right", fontFamily: MONO }}
                          >
                            {tab === "non"
                              ? "—"
                              : formatMontant(
                                  Number(pec?.m_regl ?? x.m_regl ?? 0),
                                )}
                          </td>
                          <td
                            className={tdCls}
                            style={{ fontFamily: MONO, color: "#475569" }}
                          >
                            {tab === "non"
                              ? "Aucune PEC"
                              : tab === "amb"
                                ? `${x.candidats?.length ?? 0} candidats`
                                : `${x.n_mattir ?? ""} + ${formatMontant(Number(x.m_regl ?? 0))}`}
                          </td>
                        </tr>
                      );
                    })
                  )}
                </tbody>
              </table>
            </div>
            </CardShell>
          </div>
          </SofTableZoneChargement>
        )}

        {pages > 1 && !enChargementPage ? (
          <div className="flex justify-end">
            <SofTablePager
              page={page}
              pages={pages}
              disabled={chargement}
              onPage={(p) => {
                setPage(p);
                void recharger(tab, p, pageSize);
              }}
            />
          </div>
        ) : null}

        {stats ? (
          <p className="text-[12.5px] text-[#64748b]">
            Snapshot · {stats.nb_ops_lot} ops · {stats.nb_retenues} retenues ·{" "}
            {stats.nb_transferts} transferts · {stats.nb_pec} PEC
            {stats.nb_pec_orphelines
              ? ` · ${stats.nb_pec_orphelines} PEC non utilisées`
              : ""}
          </p>
        ) : null}
      </SofOraclePageChrome>
    </div>
  );
}
