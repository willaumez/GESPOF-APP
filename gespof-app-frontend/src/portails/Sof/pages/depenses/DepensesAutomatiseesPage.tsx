import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { Download } from "lucide-react";
import { useNavigate, useSearchParams } from "react-router-dom";
import { toast } from "sonner";
import { OracleChargement } from "@/portails/Sof/components/OracleChargement";
import {
  SofTableZoneChargement,
  sofChargementPagination,
} from "@/portails/Sof/components/SofTableChargement";
import {
  sofPageEnChargement,
  useDonneesOracle,
} from "@/portails/Sof/hooks/useDonneesOracle";
import { SofOraclePageChrome } from "@/portails/Sof/components/SofOraclePageChrome";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { SofSeg } from "@/portails/Sof/components/SofSeg";
import { SofUniteSeg } from "@/portails/Sof/components/SofUniteSeg";
import {
  SofPageSizeSelect,
  SofTablePager,
} from "@/portails/Sof/components/SofTablePager";
import { ImportSource } from "@/portails/Sof/components/imports/ImportSource";
import {
  obtenirDepensesAutomatisees,
  type AffichageDepensesAutomatisees,
  type DepensesAutomatiseesAgregeesPage,
  type DepensesAutomatiseesDetailPage,
  type FiltreLignesDepenses,
  type LigneDetailDepenseAutomatisee,
} from "@/portails/Sof/api/depenses/depenses-automatisees";
import {
  CardShell,
  MONO,
  SofBarreFiltres,
  SofPeriodeSelect,
  SofTag,
  btnSecondaire,
  champCls,
  thCls,
  usePeriodesSof,
} from "@/portails/Sof/components/SofCards";
import {
  formaterSelonUnite,
  UNITE_MONTANT_DEFAUT, type UniteMontant,
} from "@/portails/Sof/lib/unite-montant";
import { cn } from "@/shared/lib/utils";
import type { DepensesAutomatiseesPageConfig } from "./depensesAutomatiseesConfig";

const PAGE_SIZE_DEFAUT = 50;

const MOIS_ABR = [
  "Janv.",
  "Févr.",
  "Mars",
  "Avr.",
  "Mai",
  "Juin",
  "Juil.",
  "Août",
  "Sept.",
  "Oct.",
  "Nov.",
  "Déc.",
] as const;

const AGGREGATE_GRID =
  "110px minmax(260px, 1.7fr) repeat(12, minmax(92px, 1fr)) 130px";

function cumulSerie(vals: number[]): number[] {
  let somme = 0;
  return vals.map((v) => {
    somme += v;
    return somme;
  });
}

function totalSelonMode(
  vals: number[],
  cumul: boolean,
  moisCourant: number,
): number {
  const borne = vals.slice(0, Math.max(0, Math.min(12, moisCourant)));
  if (!cumul) return borne.reduce((a, b) => a + b, 0);
  return borne[borne.length - 1] ?? 0;
}

function estNone(code: string | null | undefined) {
  return !code || code === "NONE";
}

function valeurColonne(
  ligne: LigneDetailDepenseAutomatisee,
  cle: string,
): string | null | undefined {
  const valeur = (ligne as unknown as Record<string, unknown>)[cle];
  return valeur == null ? null : String(valeur);
}

export function DepensesAutomatiseesPage({
  config,
}: {
  config: DepensesAutomatiseesPageConfig;
}) {
  const navigate = useNavigate();
  const [searchParams] = useSearchParams();
  // Lien « Voir les lignes non fléchées » (Règles de fléchage › Couverture) : ?lignes=non-flechees.
  const lignesDemandees = searchParams.get("lignes");
  const filtreInitial: FiltreLignesDepenses =
    lignesDemandees === "non-flechees" || lignesDemandees === "doublons" ? lignesDemandees : "toutes";
  const { periodes, periodeId, periode } = usePeriodesSof();
  const [vue, setVue] = useState<"agregee" | "detail">(
    filtreInitial === "toutes" ? "agregee" : "detail",
  );
  const [affichage, setAffichage] =
    useState<AffichageDepensesAutomatisees>("mois");
  const [unite, setUnite] = useState<UniteMontant>(UNITE_MONTANT_DEFAUT);
  const [lignesFilter, setLignesFilter] =
    useState<FiltreLignesDepenses>(filtreInitial);
  const [search, setSearch] = useState("");
  const [searchAppliquee, setSearchAppliquee] = useState("");
  const [code, setCode] = useState("");
  const [titre, setTitre] = useState("");
  const [pageNum, setPageNum] = useState(1);
  const [pageSize, setPageSize] = useState(PAGE_SIZE_DEFAUT);
  const [data, setData] = useState<
    DepensesAutomatiseesAgregeesPage | DepensesAutomatiseesDetailPage | null
  >(null);
  const [chargement, setChargement] = useState(false);
  const [reloadTick, setReloadTick] = useState(0);
  const cumul = affichage === "cumul";
  const detailData = vue === "detail" ? (data as DepensesAutomatiseesDetailPage | null) : null;
  const aggregateData =
    vue === "agregee" ? (data as DepensesAutomatiseesAgregeesPage | null) : null;

  const codeOptions = useMemo(() => {
    const set = new Set<string>();
    if (code) set.add(code);
    for (const ligne of detailData?.lignes ?? []) {
      if (ligne.code) set.add(ligne.code);
    }
    return ["", ...Array.from(set).sort((a, b) => a.localeCompare(b))];
  }, [detailData, code]);

  const titreOptions = useMemo(() => {
    const set = new Set<string>();
    if (titre) set.add(titre);
    for (const ligne of detailData?.lignes ?? []) {
      if (ligne.titre) set.add(ligne.titre);
    }
    return ["", ...Array.from(set).sort((a, b) => a.localeCompare(b))];
  }, [detailData, titre]);

  const selectedCode = code;
  const selectedTitre = titre;

  useEffect(() => {
    const t = window.setTimeout(() => {
      setSearchAppliquee(search.trim());
      setPageNum(1);
    }, 300);
    return () => window.clearTimeout(t);
  }, [search]);

  const forceOracleRef = useRef(false);

  const recharger = useCallback(
    async (pageCible: number) => {
      if (periodeId === "") return;
      const force = forceOracleRef.current;
      forceOracleRef.current = false;
      setChargement(true);
      try {
        const res = await obtenirDepensesAutomatisees({
          page: config.slug,
          periode_id: periodeId,
          vue,
          affichage,
          lignes: lignesFilter,
          search: searchAppliquee || undefined,
          code: selectedCode || undefined,
          titre: config.showTitreFilter ? selectedTitre || undefined : undefined,
          page_num: vue === "detail" ? pageCible : undefined,
          page_size: vue === "detail" ? pageSize : undefined,
          force,
        });
        setData(res);
        if (vue === "detail" && "page_courante" in res) {
          setPageNum(res.page_courante ?? pageCible);
        }
      } catch (e) {
        toast.error(e instanceof Error ? e.message : "Chargement impossible.");
      } finally {
        setChargement(false);
      }
    },
    [
      affichage,
      config.showTitreFilter,
      config.slug,
      lignesFilter,
      pageSize,
      periodeId,
      searchAppliquee,
      selectedCode,
      selectedTitre,
      vue,
    ],
  );

  const oraclePresets = config.oraclePresets ?? [];
  const oracle = useDonneesOracle(
    oraclePresets,
    async (payload) => {
      if (payload === null) {
        setData(null);
        return;
      }
      if (payload) {
        setData(
          payload as unknown as
            | DepensesAutomatiseesAgregeesPage
            | DepensesAutomatiseesDetailPage,
        );
        return;
      }
      await recharger(1);
    },
    { pageCode: config.pageCode },
  );
  const enChargementPage = sofPageEnChargement(
    Boolean(config.pageCode) && oracle.enChargement,
    chargement,
    data != null,
  );
  const chargementPagination = sofChargementPagination(
    chargement,
    data != null,
    Boolean(config.pageCode) && oracle.enChargement,
  );

  useEffect(() => {
    setPageNum(1);
    if (config.pageCode) {
      if (oracle.etat !== "pret" && oracle.etat !== "vide" && oracle.etat !== "erreur") {
        return;
      }
      if (oracle.etat === "vide") return;
      if (oracle.payload) return;
    }
    if (oraclePresets.length > 0 && oracle.etat !== "pret" && oracle.etat !== "erreur") {
      return;
    }
    void recharger(1);
    // eslint-disable-next-line react-hooks/exhaustive-deps -- critères métier ; 1er load = onPret / PG
  }, [reloadTick, recharger, oracle.etat, oracle.payload, config.pageCode]);

  useEffect(() => {
    if (pageNum === 1) return;
    if (config.pageCode && oracle.etat === "vide") return;
    if (oraclePresets.length > 0 && oracle.etat !== "pret" && oracle.etat !== "erreur") {
      return;
    }
    void recharger(pageNum);
    // eslint-disable-next-line react-hooks/exhaustive-deps -- navigation pager
  }, [pageNum]);

  const moisCourant = periode?.mois ?? 12;
  const lignesAgregees = aggregateData?.codes ?? [];
  const totauxAgreges = aggregateData?.totaux?.mois?.map(Number) ?? [];
  const totauxAffiches = cumul ? cumulSerie(totauxAgreges) : totauxAgreges;
  const detailPages = detailData?.pages ?? 0;
  const detailPageCourante = detailData?.page_courante ?? pageNum;
  const detailNombre =
    detailData?.nombre_filtre ?? detailData?.nombre ?? detailData?.lignes.length ?? 0;

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        onRecharger={() => {
          forceOracleRef.current = true;
          oracle.recharger();
        }}
        rechargementDisabled={Boolean(oracle.blocageComptes)}
        rechargementEnCours={oracle.enChargement}
        synchroEnCours={oracle.synchroEnCours}
        extraitLe={oracle.extraitLe}
        messageSync={oracle.blocageComptes ?? oracle.message}
        title={config.title}
        description={config.description}
        onImporter={() => navigate("/sof/imports/extractions")}
        importDisabled={oracle.enChargement}
      />

      <SofOraclePageChrome oracle={oracle}>
      <SofBarreFiltres>
        <SofPeriodeSelect label="Mois" periodes={periodes} value={periodeId} />
        <SofSeg
          label="Vue"
          options={[
            { cle: "agregee", libelle: "Vue agrégée" },
            { cle: "detail", libelle: "Vue détail" },
          ]}
          value={vue}
          onChange={(v) => setVue(v as "agregee" | "detail")}
        />
        <SofSeg
          label="Affichage"
          options={[
            { cle: "mois", libelle: "Mois" },
            { cle: "cumul", libelle: "Cumul" },
          ]}
          value={affichage}
          onChange={(v) => setAffichage(v as AffichageDepensesAutomatisees)}
        />
        {vue === "detail" ? (
          <>
            <SofSeg
              label="Lignes"
              options={[
                { cle: "toutes", libelle: "Toutes" },
                { cle: "non-flechees", libelle: "Non fléchées" },
                ...(config.showDoublonsFilter
                  ? [{ cle: "doublons", libelle: "Doublons écartés" }]
                  : []),
              ]}
              value={lignesFilter}
              onChange={(v) => setLignesFilter(v as FiltreLignesDepenses)}
            />
            <label className="flex flex-col gap-1 text-[11px] font-semibold tracking-[0.06em] text-[#64748b] uppercase">
              Recherche
              <input
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                className={cn(champCls, "min-w-[220px]")}
                placeholder="Titre, nature, libellé…"
              />
            </label>
            <label className="flex flex-col gap-1 text-[11px] font-semibold tracking-[0.06em] text-[#64748b] uppercase">
              Code
              <select
                value={selectedCode}
                onChange={(e) => setCode(e.target.value)}
                className={cn(champCls, "min-w-[150px]")}
              >
                {codeOptions.map((option) => (
                  <option key={option || "all"} value={option}>
                    {option || "Tous"}
                  </option>
                ))}
              </select>
            </label>
            {config.showTitreFilter ? (
              <label className="flex flex-col gap-1 text-[11px] font-semibold tracking-[0.06em] text-[#64748b] uppercase">
                Titre
                <select
                  value={selectedTitre}
                  onChange={(e) => setTitre(e.target.value)}
                  className={cn(champCls, "min-w-[160px]")}
                >
                  {titreOptions.map((option) => (
                    <option key={option || "all"} value={option}>
                      {option || "Tous"}
                    </option>
                  ))}
                </select>
              </label>
            ) : null}
            <SofPageSizeSelect
              value={pageSize}
              onChange={(n) => {
                setPageSize(n);
                setPageNum(1);
              }}
            />
          </>
        ) : null}
        <span className="flex-1" />
        {vue === "detail" ? (
          <SofTablePager
            page={detailPageCourante}
            pages={detailPages}
            disabled={chargement}
            onPage={(p) => setPageNum(p)}
          />
        ) : null}
        <SofUniteSeg value={unite} onChange={setUnite} />
      </SofBarreFiltres>

      {config.importSourceCode ? (
        <ImportSource
          sourceCode={config.importSourceCode}
          periodeId={typeof periodeId === "number" ? periodeId : null}
          label="Importer la source du mois"
          onValide={() => setReloadTick((n) => n + 1)}
        />
      ) : null}

      <CardShell
        title={
          vue === "agregee"
            ? "Vue agrégée"
            : lignesFilter === "doublons"
              ? "Doublons écartés"
              : "Vue détail"
        }
        sub={
          data?.message ??
          (vue === "agregee"
            ? `Codes de fléchage par mois${cumul ? " · cumul" : ""}`
            : lignesFilter === "doublons"
              ? "Lignes en double (clé 20 colonnes XRGV) — exclues du calcul"
              : `${detailNombre.toLocaleString("fr-FR")} ligne(s)${
                  detailPages > 1
                    ? ` · page ${detailPageCourante}/${detailPages}`
                    : ""
                } · ${detailData?.nombre_none ?? 0} NONE`)
        }
        headRight={
          <div className="flex items-center gap-2">
            {vue === "detail" ? (
              <SofTablePager
                page={detailPageCourante}
                pages={detailPages}
                disabled={chargement}
                onPage={(p) => setPageNum(p)}
              />
            ) : null}
            <button
              type="button"
              className={btnSecondaire}
              onClick={() => toast("Export bientôt disponible.")}
            >
              <Download size={14} />
              Exporter
            </button>
          </div>
        }
      >
        {enChargementPage ? (
          <OracleChargement progression={oracle.progression} />
        ) : (
          <SofTableZoneChargement chargement={chargementPagination}>
        {vue === "agregee" ? (
          lignesAgregees.length === 0 ? (
            <div className="px-4 py-6 text-center text-[13.5px] text-[#64748b]">
              {aggregateData?.message ?? "Aucune donnée."}
            </div>
          ) : (
            <div className="overflow-x-auto">
              <div style={{ minWidth: 1880 }}>
                <div
                  className="grid border-b border-[#e2e8f0] bg-[#f8fafc]"
                  style={{ gridTemplateColumns: AGGREGATE_GRID }}
                >
                  <div className={`${thCls} text-left`}>Code</div>
                  <div className={`${thCls} text-left`}>Libellé</div>
                  {MOIS_ABR.map((m, i) => (
                    <div
                      key={m}
                      className={`${thCls} text-right`}
                      style={{ opacity: i + 1 > moisCourant ? 0.45 : 1 }}
                    >
                      {m}
                    </div>
                  ))}
                  <div className={`${thCls} text-right`}>
                    {cumul ? "Cumul" : "Total"}
                  </div>
                </div>

                {lignesAgregees.map((ligne) => {
                  const none = estNone(ligne.code);
                  const moisBruts = ligne.mois.map(Number);
                  const moisAff = cumul ? cumulSerie(moisBruts) : moisBruts;
                  return (
                    <div
                      key={ligne.code}
                      className="grid min-h-[42px] border-b border-[#eef2f4] text-[13px]"
                      style={{
                        gridTemplateColumns: AGGREGATE_GRID,
                        background: none ? "#fef3c7" : undefined,
                      }}
                    >
                      <div className="flex items-center px-2.5 py-2">
                        {none ? (
                          <SofTag ton="ambre">NONE</SofTag>
                        ) : (
                          <span
                            className="font-semibold"
                            style={{ fontFamily: MONO }}
                          >
                            {ligne.code}
                          </span>
                        )}
                      </div>
                      <div className="flex items-center px-2.5 py-2 font-medium text-[#334155]">
                        {ligne.libelle}
                      </div>
                      {moisAff.map((v, i) => (
                        <div
                          key={i}
                          className="flex items-center justify-end px-2.5 py-2"
                          style={{
                            fontFamily: MONO,
                            fontVariantNumeric: "tabular-nums",
                            color: i + 1 > moisCourant ? "#94a3b8" : "#0f172a",
                          }}
                        >
                          {formaterSelonUnite(v, unite)}
                        </div>
                      ))}
                      <div
                        className="flex items-center justify-end px-2.5 py-2 font-semibold"
                        style={{
                          fontFamily: MONO,
                          fontVariantNumeric: "tabular-nums",
                        }}
                      >
                        {formaterSelonUnite(
                          totalSelonMode(moisAff, cumul, moisCourant),
                          unite,
                        )}
                      </div>
                    </div>
                  );
                })}

                <div
                  className="grid min-h-[42px] text-[13px] font-semibold"
                  style={{
                    gridTemplateColumns: AGGREGATE_GRID,
                    background: "#e3f1ea",
                    borderTop: "1px solid #bfdccf",
                  }}
                >
                  <div className="flex items-center px-2.5 py-2">Total</div>
                  <div />
                  {totauxAffiches.map((v, i) => (
                    <div
                      key={i}
                      className="flex items-center justify-end px-2.5 py-2"
                      style={{
                        fontFamily: MONO,
                        fontVariantNumeric: "tabular-nums",
                      }}
                    >
                      {formaterSelonUnite(v, unite)}
                    </div>
                  ))}
                  <div
                    className="flex items-center justify-end px-2.5 py-2"
                    style={{
                      fontFamily: MONO,
                      fontVariantNumeric: "tabular-nums",
                      color: "#14533f",
                    }}
                  >
                    {formaterSelonUnite(
                      totalSelonMode(totauxAffiches, cumul, moisCourant),
                      unite,
                    )}
                  </div>
                </div>
              </div>
            </div>
          )
        ) : detailData?.lignes.length ? (
          <>
            <div className="overflow-x-auto">
              <table className="min-w-full border-separate border-spacing-0">
                <thead className="sticky top-0 z-10 bg-[#f8fafc]">
                  <tr>
                    {config.detailColumns.map((col) => (
                      <th
                        key={col.key}
                        className={`${thCls} border-b border-[#e2e8f0] ${
                          col.align === "right" ? "text-right" : "text-left"
                        }`}
                      >
                        {col.label}
                      </th>
                    ))}
                  </tr>
                </thead>
                <tbody>
                  {detailData.lignes.map((ligne, index) => {
                    const none = estNone(ligne.code);
                    return (
                      <tr
                        key={`${ligne.source_id}-${index}`}
                        style={{ background: none ? "#fef3c7" : undefined }}
                      >
                        {config.detailColumns.map((col) => {
                          const valeur = col.render
                            ? col.render(ligne)
                            : valeurColonne(ligne, col.key);
                          const isAmount = col.key === "montant";
                          return (
                            <td
                              key={col.key}
                              className={`border-b border-[#eef2f4] px-2.5 py-2 text-[13px] ${
                                col.align === "right" ? "text-right" : "text-left"
                              }`}
                              style={
                                col.mono || isAmount
                                  ? {
                                      fontFamily: MONO,
                                      fontVariantNumeric: "tabular-nums",
                                    }
                                  : undefined
                              }
                            >
                              {col.key === "code" && none ? (
                                <SofTag ton="ambre">NONE</SofTag>
                              ) : isAmount ? (
                                formaterSelonUnite(ligne.montant, unite)
                              ) : (
                                (valeur ?? "—")
                              )}
                            </td>
                          );
                        })}
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
            {detailPages > 1 ? (
              <div className="flex justify-end border-t border-[#e2e8f0] px-4 py-3">
                <SofTablePager
                  page={detailPageCourante}
                  pages={detailPages}
                  disabled={chargement}
                  onPage={(p) => setPageNum(p)}
                />
              </div>
            ) : null}
          </>
        ) : (
          <div className="px-4 py-6 text-center text-[13.5px] text-[#64748b]">
            {detailData?.message ?? "Aucune donnée."}
          </div>
        )}
          </SofTableZoneChargement>
        )}
      </CardShell>
      </SofOraclePageChrome>
    </div>
  );
}
