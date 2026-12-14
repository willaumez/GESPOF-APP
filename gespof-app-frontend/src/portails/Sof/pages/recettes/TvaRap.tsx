import { useCallback, useEffect, useState } from "react";
import { Download, Search } from "lucide-react";
import { useNavigate } from "react-router-dom";
import { toast } from "sonner";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { SofOraclePageChrome } from "@/portails/Sof/components/SofOraclePageChrome";
import { OracleChargement } from "@/portails/Sof/components/OracleChargement";
import { sofPageEnChargement, useDonneesOracle } from "@/portails/Sof/hooks/useDonneesOracle";
import { SofUniteSeg } from "@/portails/Sof/components/SofUniteSeg";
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
  SofBarreFiltres,
  SofPeriodeSelect,
  SofTag,
  btnSecondaire,
  champCls,
  dateFr,
  tdCls,
  tdMontant,
  thCls,
  usePeriodesSof,
} from "@/portails/Sof/components/SofCards";
import {
  obtenirRapTva,
  type LigneRapTva,
  type RapTvaPage,
} from "@/portails/Sof/api/recettes/recettes-tva";
import {
  formaterSelonUnite,
  UNITE_MONTANT_DEFAUT, type UniteMontant,
} from "@/portails/Sof/lib/unite-montant";
import { cn } from "@/shared/lib/utils";

const PRESETS_TVA = ["dc-xrgm-tva", "dc-xram-tva"];
const PAGE_SIZE_DEFAUT = 50;

function exporterCsv(lignes: LigneRapTva[]) {
  const entete = [
    "Poste",
    "Mandat",
    "Émission",
    "Société",
    "Montant",
    "Périmètre",
    "Mois",
  ];
  const esc = (v: string | null | undefined) =>
    `"${String(v ?? "").replace(/"/g, '""')}"`;
  const corps = lignes.map((l) =>
    [
      l.pc,
      l.mandat,
      l.d_emis,
      l.nom,
      l.rap,
      l.petrole ? "Pétrole" : "Hors pétrole",
      l.mois_libelle,
    ]
      .map(esc)
      .join(";"),
  );
  const blob = new Blob(
    ["\uFEFF" + [entete.map(esc).join(";"), ...corps].join("\n")],
    { type: "text/csv;charset=utf-8" },
  );
  const url = URL.createObjectURL(blob);
  const a = document.createElement("a");
  a.href = url;
  a.download = "rap-tva.csv";
  a.click();
  URL.revokeObjectURL(url);
}

export default function TvaRap() {
  const navigate = useNavigate();
  const { periodes, periodeId } = usePeriodesSof();
  const [unite, setUnite] = useState<UniteMontant>(UNITE_MONTANT_DEFAUT);
  const [recherche, setRecherche] = useState("");
  const [rechercheAppliquee, setRechercheAppliquee] = useState("");
  const [page, setPage] = useState(1);
  const [pageSize, setPageSize] = useState(PAGE_SIZE_DEFAUT);
  const [data, setData] = useState<RapTvaPage | null>(null);
  const [chargement, setChargement] = useState(false);

  const recharger = useCallback(
    async (pageCible = page, taille = pageSize, q = rechercheAppliquee) => {
      if (periodeId === "") return;
      setChargement(true);
      try {
        const res = await obtenirRapTva(periodeId, {
          page: pageCible,
          pageSize: taille,
          q: q || undefined,
        });
        setData(res);
        setPage(res.page ?? pageCible);
      } catch (e) {
        toast.error(e instanceof Error ? e.message : "Chargement impossible.");
      } finally {
        setChargement(false);
      }
    },
    [periodeId, page, pageSize, rechercheAppliquee],
  );

  const oracle = useDonneesOracle(
    PRESETS_TVA,
    async (payload) => {
      if (payload === null) {
        setData(null);
        setChargement(false);
        return;
      }
      await recharger(1, pageSize, rechercheAppliquee);
    },
    { pageCode: "recettes.tva.rap" },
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
    void recharger(1, pageSize, rechercheAppliquee);
    // eslint-disable-next-line react-hooks/exhaustive-deps -- critères UI ; 1er load = onPret
  }, [pageSize, rechercheAppliquee]);

  useEffect(() => {
    const t = window.setTimeout(() => {
      setRechercheAppliquee(recherche.trim());
      setPage(1);
    }, 300);
    return () => window.clearTimeout(t);
  }, [recherche]);

  const lignes = data?.lignes ?? [];
  const pages = data?.pages ?? 0;
  const nombre = data?.nombre_filtre ?? data?.nombre ?? 0;
  const totalGlobal = Number(data?.total ?? 0);

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        onRecharger={() => oracle.recharger()}
        rechargementDisabled={Boolean(oracle.blocageComptes)}
        rechargementEnCours={oracle.enChargement}
        synchroEnCours={oracle.synchroEnCours}
        extraitLe={oracle.extraitLe}
        messageSync={oracle.message}
        title="RAP TVA"
        description="Mandats TVA en attente de paiement."
        remplace="Analyse TVA.xlsm"
        actions={
          <button
            type="button"
            disabled={lignes.length === 0}
            onClick={() => {
              exporterCsv(lignes);
              toast.success("Export CSV de la page courante.");
            }}
            className={btnSecondaire}
          >
            <Download size={16} />
            Exporter
          </button>
        }
        onImporter={() => navigate("/sof/imports/extractions")}
        importDisabled={oracle.enChargement}
      />

      <SofOraclePageChrome oracle={oracle}>
        <SofBarreFiltres>
          <SofPeriodeSelect periodes={periodes} value={periodeId} />
          <label className="flex flex-col gap-1 text-[11px] font-semibold tracking-[0.06em] text-[#64748b] uppercase">
            Recherche
            <span className="relative">
              <Search
                size={14}
                className="pointer-events-none absolute top-1/2 left-2.5 -translate-y-1/2 text-[#94a3b8]"
              />
              <input
                type="search"
                value={recherche}
                onChange={(e) => setRecherche(e.target.value)}
                placeholder="Mandat, société, poste…"
                className={cn(champCls, "w-[260px] pl-8 font-normal normal-case")}
              />
            </span>
          </label>
          <SofPageSizeSelect
            value={pageSize}
            onChange={(n) => {
              setPageSize(n);
              setPage(1);
            }}
          />
          <span className="flex-1" />
          <SofUniteSeg value={unite} onChange={setUnite} />
        </SofBarreFiltres>

        <CardShell
          title="RAP TVA"
          sub={
            data?.message ??
            `${nombre.toLocaleString("fr-FR")} mandat(s)${pages > 1 ? ` · page ${page}/${pages}` : ""}`
          }
          headRight={
            <SofTablePager
              page={page}
              pages={pages}
              disabled={chargement}
              onPage={(p) => {
                setPage(p);
                void recharger(p, pageSize, rechercheAppliquee);
              }}
            />
          }
        >
          {enChargementPage ? (
            <OracleChargement progression={oracle.progression} />
          ) : (
            <SofTableZoneChargement chargement={chargementPagination}>
            <div className="overflow-x-auto">
              <table className="w-full border-collapse" style={{ minWidth: 920 }}>
              <thead>
                <tr className="border-b border-[#e2e8f0] bg-[#f8fafc]">
                  <th className={`${thCls} text-left`} style={{ width: 70 }}>
                    Poste
                  </th>
                  <th className={`${thCls} text-left`} style={{ width: 130 }}>
                    Mandat
                  </th>
                  <th className={`${thCls} text-left`} style={{ width: 100 }}>
                    Émission
                  </th>
                  <th className={`${thCls} text-left`}>Société</th>
                  <th className={`${thCls} text-right`} style={{ width: 150 }}>
                    Montant
                  </th>
                  <th className={`${thCls} text-left`} style={{ width: 120 }}>
                    Périmètre
                  </th>
                  <th className={`${thCls} text-left`} style={{ width: 80 }}>
                    Mois
                  </th>
                </tr>
              </thead>
              <tbody>
                {lignes.length === 0 ? (
                  <tr>
                    <td
                      colSpan={7}
                      className="px-4 py-6 text-center text-[13.5px] text-[#64748b]"
                    >
                      {data?.message ?? "Aucun mandat."}
                    </td>
                  </tr>
                ) : (
                  lignes.map((l) => (
                    <tr
                      key={l.id}
                      className="border-b border-[#eef2f4] hover:bg-[#f8fafc]"
                    >
                      <td className={tdCls} style={{ fontFamily: MONO }}>
                        {l.pc ?? "—"}
                      </td>
                      <td className={tdCls} style={{ fontFamily: MONO }}>
                        {l.mandat ?? "—"}
                      </td>
                      <td className={tdCls} style={{ fontFamily: MONO }}>
                        {dateFr(l.d_emis)}
                      </td>
                      <td className={cn(tdCls, "font-medium")}>
                        {l.nom ?? "—"}
                      </td>
                      <td className={tdCls} style={tdMontant}>
                        {formaterSelonUnite(l.rap, unite)}
                      </td>
                      <td className={tdCls}>
                        {l.petrole ? (
                          <SofTag ton="ok">Pétrole</SofTag>
                        ) : (
                          <SofTag ton="neu">Hors pétrole</SofTag>
                        )}
                      </td>
                      <td className={tdCls}>
                        {l.mois_libelle
                          ? l.mois_libelle.charAt(0).toUpperCase() +
                            l.mois_libelle.slice(1, 3) +
                            "."
                          : "—"}
                      </td>
                    </tr>
                  ))
                )}
              </tbody>
              {nombre > 0 ? (
                <tfoot>
                  <tr
                    className="text-[13px] font-semibold"
                    style={{
                      background: "#e3f1ea",
                      borderTop: "1px solid #bfdccf",
                    }}
                  >
                    <td className={tdCls} colSpan={4}>
                      Total (filtre)
                    </td>
                    <td className={tdCls} style={tdMontant}>
                      {formaterSelonUnite(totalGlobal, unite)}
                    </td>
                    <td className={tdCls} colSpan={2} />
                  </tr>
                </tfoot>
              ) : null}
            </table>
            </div>
            </SofTableZoneChargement>
          )}
          {pages > 1 && !enChargementPage ? (
            <div className="flex justify-end border-t border-[#e2e8f0] px-4 py-3">
              <SofTablePager
                page={page}
                pages={pages}
                disabled={chargement}
                onPage={(p) => {
                  setPage(p);
                  void recharger(p, pageSize, rechercheAppliquee);
                }}
              />
            </div>
          ) : null}
        </CardShell>
      </SofOraclePageChrome>
    </div>
  );
}
