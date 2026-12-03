import { useCallback, useEffect, useMemo, useState } from "react";
import { useNavigate } from "react-router-dom";
import { Check, ChevronRight, Loader2, Search, X } from "lucide-react";
import { toast } from "sonner";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { SofOraclePageChrome } from "@/portails/Sof/components/SofOraclePageChrome";
import { SofSeg } from "@/portails/Sof/components/SofSeg";
import { SofUniteSeg } from "@/portails/Sof/components/SofUniteSeg";
import { OracleChargement } from "@/portails/Sof/components/OracleChargement";
import {
  SofTableZoneChargement,
  sofChargementPagination,
} from "@/portails/Sof/components/SofTableChargement";
import {
  listerQualifications,
  obtenirDetailBeacTransfert,
  qualifierEtRecalculer,
  type CandidatBeac,
  type DetailBeacTransfert,
  type LigneQualification,
  type QualificationPage,
} from "@/portails/Sof/api/recettes-petrolieres-pages";
import { sofPageEnChargement, useDonneesOracle } from "@/portails/Sof/hooks/useDonneesOracle";
import { usePeriode } from "@/portails/Sof/hooks/PeriodeContext";
import {
  formaterSelonUnite,
  libelleUniteCourt,
  type UniteMontant,
} from "@/portails/Sof/lib/unite-montant";
import { useAuth } from "@/shared/hooks/use-auth";

/** Colonnes maquette pet-transferts. */
const GRILLE =
  "100px 130px 100px minmax(180px, 1.5fr) 150px 90px 190px 60px 110px";

const PAGE_SIZE = 100;
const SOF_VERT = "#2a7f62";
const PRESETS_1812 = ["ig-petrole-1812-201"];
const CELL = { padding: "6px 10px" } as const;

type Brouillon = {
  type_recette?: string;
  verifie_bgfi?: boolean;
};

function dateFr(iso: string | null): string {
  if (!iso) return "—";
  const [y, m, d] = iso.split("-");
  return `${d}/${m}/${y}`;
}

function KpiCard({
  label,
  valeur,
  sous,
  accent = SOF_VERT,
  fg = "#0f172a",
}: {
  label: string;
  valeur: string;
  sous: string;
  accent?: string;
  fg?: string;
}) {
  return (
    <div
      className="flex flex-col gap-1.5 rounded-lg border border-[#e2e8f0] bg-white"
      style={{ padding: "14px 16px", borderTop: `3px solid ${accent}` }}
    >
      <span className="text-[11.5px] font-semibold tracking-[0.06em] text-[#64748b] uppercase">
        {label}
      </span>
      <span
        className="text-[21px] font-semibold"
        style={{ fontVariantNumeric: "tabular-nums", color: fg }}
      >
        {valeur}
      </span>
      <span className="text-[12.5px] text-[#64748b]">{sous}</span>
    </div>
  );
}

function CaseBgfi({
  on,
  disabled,
  onToggle,
}: {
  on: boolean;
  disabled?: boolean;
  onToggle: () => void;
}) {
  return (
    <button
      type="button"
      disabled={disabled}
      onClick={onToggle}
      className="grid size-[18px] flex-none place-items-center rounded disabled:cursor-not-allowed disabled:opacity-50"
      style={{
        border: `1.5px solid ${on ? SOF_VERT : "#94a3b8"}`,
        background: on ? SOF_VERT : "#fff",
        color: "#fff",
      }}
      title="Vérifié sur relevé BGFI"
      aria-pressed={on}
    >
      {on ? <Check size={12} strokeWidth={3} /> : null}
    </button>
  );
}

function ModalDetailBeac({
  ligne,
  unite,
  onClose,
  onAppliquerType,
}: {
  ligne: LigneQualification;
  unite: UniteMontant;
  onClose: () => void;
  onAppliquerType?: (type: string) => void;
}) {
  const [detail, setDetail] = useState<DetailBeacTransfert | null>(null);
  const [chargement, setChargement] = useState(true);
  const [candidatSel, setCandidatSel] = useState<CandidatBeac | null>(null);
  const titre = `Transfert ${ligne.n_regl ?? ligne.ig_operation_id}`;
  const uL = libelleUniteCourt(unite);

  useEffect(() => {
    let stop = false;
    setChargement(true);
    obtenirDetailBeacTransfert(ligne.ig_operation_id)
      .then((res) => {
        if (stop) return;
        setDetail(res);
        setCandidatSel(res.candidats[0] ?? null);
      })
      .catch((e) =>
        toast.error(
          e instanceof Error ? e.message : "Impossible de charger OP BEAC.",
        ),
      )
      .finally(() => {
        if (!stop) setChargement(false);
      });
    return () => {
      stop = true;
    };
  }, [ligne.ig_operation_id]);

  const typePropose =
    candidatSel?.type_suggere ??
    detail?.type_suggere ??
    ligne.type_suggere ??
    null;

  return (
    <div
      className="fixed inset-0 z-[60] flex items-center justify-center p-5"
      style={{ background: "rgba(15,23,42,.45)" }}
      role="dialog"
      aria-modal
      aria-labelledby="detail-beac-titre"
      onClick={onClose}
    >
      <div
        className="flex max-h-[calc(100vh-40px)] w-full max-w-[860px] flex-col overflow-hidden bg-white"
        style={{
          borderRadius: 10,
          boxShadow: "0 24px 48px -12px rgba(15,23,42,.35)",
        }}
        onClick={(e) => e.stopPropagation()}
      >
        <div
          className="flex shrink-0 items-start gap-3 border-b border-[#e2e8f0]"
          style={{ padding: "20px 24px" }}
        >
          <span
            className="grid size-[38px] flex-none place-items-center rounded-lg"
            style={{ background: "#e3f1ea", color: "#1e6650" }}
          >
            <Search size={18} />
          </span>
          <div className="flex min-w-0 flex-1 flex-col gap-[3px]">
            <h2
              id="detail-beac-titre"
              className="m-0 text-[19px] font-semibold leading-[1.3] text-[#0f172a]"
              style={{ fontFamily: '"IBM Plex Serif", serif' }}
            >
              {titre}
            </h2>
            <p className="m-0 text-[13.5px] leading-[1.5] text-[#64748b]">
              Rapprochement OP BEAC ({uL}) · 1812-201{" "}
              {formaterSelonUnite(ligne.montant, unite)}
              {typePropose
                ? ` · type proposé : ${candidatSel?.type_suggere_libelle ?? detail?.type_suggere_libelle}`
                : ""}
            </p>
          </div>
          <button
            type="button"
            onClick={onClose}
            className="grid size-8 flex-none place-items-center rounded-md text-[#64748b] hover:bg-[#f1f5f9]"
            aria-label="Fermer"
          >
            <X size={16} />
          </button>
        </div>

        <div
          className="min-h-0 flex-1 overflow-auto"
          style={{ padding: "18px 24px" }}
        >
          {chargement ? (
            <div className="flex items-center justify-center gap-2 py-14 text-[13px] text-[#64748b]">
              <Loader2 size={16} className="animate-spin" /> Chargement OP
              BEAC…
            </div>
          ) : !detail || detail.candidats.length === 0 ? (
            <div className="py-10 text-center text-[13.5px] text-[#64748b]">
              {detail?.message ??
                "Aucun montant OP BEAC correspondant. Vérifiez le relevé BGFI."}
            </div>
          ) : (
            <div className="flex flex-col gap-3.5">
              <p className="m-0 text-[12.5px] text-[#64748b]">
                Cliquez une ligne pour voir le détail E-TAX / nature.
              </p>
              <div className="overflow-hidden rounded-md border border-[#e2e8f0] text-[13px]">
                <div
                  className="grid gap-2 bg-[#f8fafc] text-[11px] font-semibold tracking-[0.05em] text-[#64748b] uppercase"
                  style={{
                    gridTemplateColumns:
                      "100px 88px minmax(0,1.2fr) 100px 110px 120px",
                    padding: "8px 12px",
                  }}
                >
                  <span>N° regl</span>
                  <span>Date</span>
                  <span>Tiers</span>
                  <span>Compte</span>
                  <span>Type</span>
                  <span className="text-right">Montant</span>
                </div>
                {detail.candidats.map((c, i) => {
                  const actif = candidatSel === c;
                  return (
                    <button
                      key={`${c.n_regl}-${c.montant}-${i}`}
                      type="button"
                      onClick={() => setCandidatSel(c)}
                      className="grid w-full gap-2 border-t border-[#f1f5f9] text-left hover:bg-[#f0fdf4]"
                      style={{
                        gridTemplateColumns:
                          "100px 88px minmax(0,1.2fr) 100px 110px 120px",
                        padding: "8px 12px",
                        background: actif ? "#e3f1ea" : undefined,
                        fontVariantNumeric: "tabular-nums",
                      }}
                    >
                      <span
                        style={{
                          fontFamily:
                            '"IBM Plex Mono", ui-monospace, monospace',
                        }}
                      >
                        {c.n_regl ?? "—"}
                      </span>
                      <span>{dateFr(c.d_cpta ?? c.d_oper)}</span>
                      <span className="min-w-0 truncate">
                        {c.l_tiers ?? "—"}
                      </span>
                      <span
                        style={{
                          fontFamily:
                            '"IBM Plex Mono", ui-monospace, monospace',
                        }}
                      >
                        {c.compte ?? "—"}
                      </span>
                      <span className="truncate text-[#1e6650]">
                        {c.type_suggere_libelle ?? "—"}
                      </span>
                      <span className="text-right font-medium">
                        {formaterSelonUnite(c.montant, unite)}
                      </span>
                    </button>
                  );
                })}
              </div>

              {candidatSel ? (
                <div className="overflow-hidden rounded-md border border-[#e2e8f0] text-[13px]">
                  <div
                    className="border-b border-[#e2e8f0] bg-[#f8fafc] text-[12px] font-semibold text-[#334155]"
                    style={{ padding: "8px 12px" }}
                  >
                    Détail transaction
                    {candidatSel.ref_etax
                      ? ` · E-TAX ${candidatSel.ref_etax}`
                      : ""}
                  </div>
                  <div
                    className="grid gap-2 text-[12.5px] text-[#475569]"
                    style={{ padding: "10px 12px" }}
                  >
                    <div>
                      Objet : {candidatSel.l_obj ?? "—"}
                    </div>
                    <div>
                      Commentaire : {candidatSel.l_com ?? "—"}
                    </div>
                    <div>
                      Motif E-TAX : {candidatSel.motif_etax ?? "—"}
                    </div>
                  </div>
                  {(candidatSel.details_etax ?? detail.details_etax ?? [])
                    .length > 0 ? (
                    <div className="border-t border-[#e2e8f0]">
                      {(
                        candidatSel.details_etax ??
                        detail.details_etax ??
                        []
                      ).map((d, i) => (
                        <div
                          key={`${d.nature}-${i}`}
                          className="grid border-t border-[#f1f5f9] text-[12.5px]"
                          style={{
                            gridTemplateColumns: "80px minmax(0,1fr) 120px",
                            padding: "6px 12px",
                          }}
                        >
                          <span
                            style={{
                              fontFamily:
                                '"IBM Plex Mono", ui-monospace, monospace',
                            }}
                          >
                            {d.nature ?? "—"}
                          </span>
                          <span>{d.libelle_nature ?? "—"}</span>
                          <span className="text-right">
                            {formaterSelonUnite(d.montant, unite)}
                          </span>
                        </div>
                      ))}
                    </div>
                  ) : null}
                </div>
              ) : null}
            </div>
          )}
        </div>

        <div
          className="flex shrink-0 justify-end gap-2 border-t border-[#e2e8f0] bg-[#f8fafc]"
          style={{ padding: "14px 24px" }}
        >
          <button
            type="button"
            onClick={onClose}
            className="h-[38px] rounded-md border border-[#cbd5e1] bg-white px-4 text-[13.5px] font-semibold text-[#334155] hover:brightness-95"
          >
            Fermer
          </button>
          {typePropose && onAppliquerType ? (
            <button
              type="button"
              onClick={() => {
                onAppliquerType(typePropose);
                onClose();
              }}
              className="h-[38px] rounded-md px-4 text-[13.5px] font-semibold text-white"
              style={{ background: SOF_VERT }}
            >
              Appliquer le type
            </button>
          ) : null}
        </div>
      </div>
    </div>
  );
}

export default function QualificationTransferts() {
  const { hasAnyRole } = useAuth();
  const estChef = hasAnyRole(["CHEF_SOF"]);
  const navigate = useNavigate();
  const { periodeSof } = usePeriode();
  const periodeId = periodeSof?.id ?? null;

  const [unite, setUnite] = useState<UniteMontant>("M");
  const [afficherNa, setAfficherNa] = useState(false);
  const [page, setPage] = useState(1);
  const [data, setData] = useState<QualificationPage | null>(null);
  const [chargement, setChargement] = useState(true);
  const [brouillons, setBrouillons] = useState<Record<number, Brouillon>>({});
  const [enCours, setEnCours] = useState(false);
  const [detail, setDetail] = useState<LigneQualification | null>(null);

  const recharger = useCallback(
    async (na = afficherNa, pageCible = page) => {
      if (periodeId == null) {
        setData(null);
        setChargement(false);
        return;
      }
      setChargement(true);
      try {
        const res = await listerQualifications(
          periodeId,
          na,
          pageCible,
          PAGE_SIZE,
        );
        setData(res);
        setPage(res.page || pageCible);
        const prefill: Record<number, Brouillon> = {};
        for (const l of res.lignes ?? []) {
          if (
            l.type_recette === "NON_QUALIFIE" &&
            l.type_suggere &&
            l.type_suggere !== "NON_QUALIFIE" &&
            l.type_suggere !== "N/A"
          ) {
            prefill[l.ig_operation_id] = { type_recette: l.type_suggere };
          }
        }
        setBrouillons(prefill);
      } catch (e) {
        toast.error(e instanceof Error ? e.message : "Chargement impossible.");
      } finally {
        setChargement(false);
      }
    },
    [periodeId, afficherNa, page],
  );

  const rechargerOracle = useCallback(async () => {
    await recharger(afficherNa, page);
  }, [recharger, afficherNa, page]);

  const oracle = useDonneesOracle(
    PRESETS_1812,
    async (payload) => {
      if (payload === null) {
        setData(null);
        setBrouillons({});
        setChargement(false);
        return;
      }
      await rechargerOracle();
    },
    { pageCode: "recettes.petrole.1812" },
  );
  // Un seul chargement (extraction + page) → barre %.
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

  const moisLibelle = periodeSof?.mois_libelle
    ? periodeSof.mois_libelle.charAt(0).toUpperCase() +
      periodeSof.mois_libelle.slice(1)
    : "Mois";

  useEffect(() => {
    setPage(1);
  }, [periodeId]);

  function changerAfficherNa(v: boolean) {
    setAfficherNa(v);
    setPage(1);
    if (oracle.etat === "pret" || oracle.etat === "erreur") {
      void recharger(v, 1);
    }
  }

  const lignes = data?.lignes ?? [];
  const types = data?.types ?? [];
  const pages = data?.pages ?? 0;
  const totalOps = data?.kpis.operations ?? data?.nombre ?? 0;

  function typeDe(l: LigneQualification): string {
    // N/A : pas de préqualification BEAC — on garde le type importé / saisi.
    if (l.est_na || l.type_recette === "N/A") {
      return brouillons[l.ig_operation_id]?.type_recette ?? l.type_recette;
    }
    return (
      brouillons[l.ig_operation_id]?.type_recette ??
      (l.type_recette === "NON_QUALIFIE" &&
      l.type_suggere &&
      l.type_suggere !== "N/A"
        ? l.type_suggere
        : l.type_recette)
    );
  }

  function bgfiDe(l: LigneQualification): boolean {
    return brouillons[l.ig_operation_id]?.verifie_bgfi ?? l.verifie_bgfi;
  }

  function patcher(id: number, patch: Brouillon) {
    if (!estChef) return;
    setBrouillons((prev) => ({
      ...prev,
      [id]: { ...prev[id], ...patch },
    }));
  }

  /** KPI globaux, ajustés des brouillons de la page courante. */
  const nq = useMemo(() => {
    let delta = 0;
    for (const l of lignes) {
      const avant = l.type_recette === "NON_QUALIFIE";
      const apres = typeDe(l) === "NON_QUALIFIE";
      if (avant && !apres) delta -= 1;
      if (!avant && apres) delta += 1;
    }
    return Math.max(0, (data?.kpis.non_qualifiees ?? 0) + delta);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [lignes, brouillons, data?.kpis.non_qualifiees]);

  const nBgfi = useMemo(() => {
    let delta = 0;
    for (const l of lignes) {
      const avant = l.verifie_bgfi;
      const apres = bgfiDe(l);
      if (avant && !apres) delta -= 1;
      if (!avant && apres) delta += 1;
    }
    return Math.max(0, (data?.kpis.verifiees_bgfi ?? 0) + delta);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [lignes, brouillons, data?.kpis.verifiees_bgfi]);

  const aDesModifs = Object.keys(brouillons).length > 0;

  async function allerPage(pageCible: number) {
    if (periodeId == null) return;
    if (oracle.etat !== "pret" && oracle.etat !== "erreur") return;
    await recharger(afficherNa, pageCible);
  }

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

  async function qualifier() {
    if (!estChef || periodeId == null) return;
    // Persiste le type affiché (suggestion BEAC / brouillon), pas seulement les clés touchées.
    const aSauver = new Map<number, Brouillon>();
    for (const [idStr, patch] of Object.entries(brouillons)) {
      aSauver.set(Number(idStr), { ...patch });
    }
    for (const l of lignes) {
      const type = typeDe(l);
      const bgfi = bgfiDe(l);
      const patch: Brouillon = { ...(aSauver.get(l.ig_operation_id) ?? {}) };
      if (type !== l.type_recette) patch.type_recette = type;
      if (bgfi !== Boolean(l.verifie_bgfi)) patch.verifie_bgfi = bgfi;
      if (Object.keys(patch).length > 0) {
        aSauver.set(l.ig_operation_id, patch);
      }
    }
    const payload = [...aSauver.entries()]
      .filter(
        ([, patch]) => patch.type_recette != null || patch.verifie_bgfi != null,
      )
      .map(([id, patch]) => ({
        ig_operation_id: id,
        ...patch,
      }));

    setEnCours(true);
    try {
      // Un seul appel : enregistre + recalcule Consolidation automatiquement.
      const res = await qualifierEtRecalculer(periodeId, payload);
      await recharger(afficherNa, page);
      toast.success(
        res.message ??
          `Qualification enregistrée (${res.nb_qualifiees}) · consolidation recalculée.`,
      );
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Enregistrement impossible.");
    } finally {
      setEnCours(false);
    }
  }

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        onRecharger={() => oracle.recharger()}
        rechargementEnCours={oracle.enChargement}
        synchroEnCours={oracle.synchroEnCours}
        extraitLe={oracle.extraitLe}
        messageSync={oracle.message}
        title="Qualification des transferts (1812-201)"
        description="Opérations du compte 1812-201 à affecter à un type de recette pétrolière avant consolidation."
        actions={
          estChef ? (
            <button
              type="button"
              onClick={() => void qualifier()}
              disabled={enCours}
              className="inline-flex h-[38px] items-center gap-2 rounded-md px-3.5 text-[13.5px] font-semibold text-white hover:brightness-95 disabled:opacity-50"
              style={{
                background: SOF_VERT,
                border: `1px solid ${SOF_VERT}`,
              }}
              title={
                aDesModifs
                  ? "Enregistrer les qualifications"
                  : undefined
              }
            >
              {enCours ? (
                <Loader2 size={16} className="animate-spin" />
              ) : (
                <Check size={16} strokeWidth={2.4} />
              )}
              Qualifier
            </button>
          ) : null
        }
        onImporter={() => navigate("/sof/imports/extractions")}
        importDisabled={oracle.enChargement}
      />

      <SofOraclePageChrome oracle={oracle}>
        <div
          className="flex flex-wrap items-end gap-x-3.5 gap-y-3 rounded-lg border border-[#e2e8f0] bg-white"
          style={{ padding: "12px 14px" }}
        >
          <p className="text-[13px] text-[#64748b]">
            Période topbar
            {moisLibelle !== "Mois" ? ` · ${moisLibelle}` : ""}
            {periodeSof?.exercice_annee ? ` ${periodeSof.exercice_annee}` : ""}
          </p>
          <span className="flex-1" />
          <SofUniteSeg value={unite} onChange={setUnite} />
          <SofSeg
            label="Lignes N/A"
            options={[
              { cle: "Masquées", libelle: "Masquées" },
              { cle: "Affichées", libelle: "Affichées" },
            ]}
            value={afficherNa ? "Affichées" : "Masquées"}
            onChange={(v) => changerAfficherNa(v === "Affichées")}
          />
        </div>

        <div
          className="grid gap-3"
          style={{
            gridTemplateColumns: "repeat(auto-fit, minmax(min(100%, 200px), 1fr))",
          }}
        >
          <KpiCard
            label="Opérations"
            valeur={String(totalOps)}
            sous="Compte 1812-201"
          />
          <KpiCard
            label="Non qualifiées"
            valeur={String(nq)}
            sous={nq ? "À traiter avant consolidation" : "Toutes qualifiées"}
            accent="#b45309"
            fg={nq ? "#b91c1c" : "#0f172a"}
          />
          <KpiCard
            label="Vérifiées sur relevé BGFI"
            valeur={`${nBgfi} / ${totalOps}`}
            sous="Contrôle manuel"
          />
        </div>

        <section className="min-w-0 overflow-hidden rounded-lg border border-[#e2e8f0] bg-white">
          <div
            className="flex flex-wrap items-center justify-between gap-2.5 border-b border-[#e2e8f0]"
            style={{ padding: "12px 16px" }}
          >
            <span className="flex flex-col gap-0.5">
              <span className="text-[15px] font-semibold text-[#0f172a]">
                Opérations du compte 1812-201
              </span>
              <span className="text-[12.5px] text-[#64748b]">
                Type proposé automatiquement, modifiable
                {pages > 1
                  ? ` · ${totalOps.toLocaleString("fr-FR")} lignes · page ${page}/${pages}`
                  : ""}
              </span>
            </span>
            {pagination}
          </div>

          {enChargementPage ? (
            <OracleChargement progression={oracle.progression} />
          ) : lignes.length === 0 ? (
            <div
              className="text-center text-[13.5px] text-[#64748b]"
              style={{ padding: "24px 16px" }}
            >
              {data?.message ?? "Aucune opération."}
            </div>
          ) : (
            <>
              <SofTableZoneChargement chargement={chargementPagination}>
              <div className="overflow-x-auto">
                <div style={{ minWidth: 1040 }}>
                <div
                  className="grid border-b border-[#e2e8f0] bg-[#f8fafc]"
                  style={{ gridTemplateColumns: GRILLE }}
                >
                  {(
                    [
                      ["Date", "flex-start"],
                      ["N° règlement", "flex-start"],
                      ["Matricule", "flex-start"],
                      ["Société", "flex-start"],
                      ["Montant", "flex-end"],
                      ["Mode", "flex-start"],
                      ["Type", "flex-start"],
                      ["BGFI", "center"],
                      ["", "flex-end"],
                    ] as const
                  ).map(([l, jc], i) => (
                    <div
                      key={l || `col-${i}`}
                      className="text-[11px] font-semibold tracking-[0.05em] text-[#64748b] uppercase"
                      style={{
                        ...CELL,
                        display: "flex",
                        alignItems: "center",
                        justifyContent: jc,
                        paddingTop: 9,
                        paddingBottom: 9,
                      }}
                    >
                      {l}
                    </div>
                  ))}
                </div>
                {lignes.map((l) => {
                  const type = typeDe(l);
                  const estNa = Boolean(l.est_na) || type === "N/A";
                  const nonQual = type === "NON_QUALIFIE";
                  const bgfi = bgfiDe(l);
                  const matchBeac =
                    !estNa &&
                    Boolean(
                      l.type_suggere &&
                        l.type_suggere !== "NON_QUALIFIE" &&
                        l.type_suggere !== "N/A",
                    );
                  return (
                    <div
                      key={l.ig_operation_id}
                      className="grid min-h-[42px] border-b border-[#eef2f4] text-[13px]"
                      style={{ gridTemplateColumns: GRILLE }}
                    >
                      <div
                        className="flex items-center"
                        style={{
                          ...CELL,
                          fontFamily:
                            '"IBM Plex Mono", ui-monospace, monospace',
                        }}
                      >
                        {dateFr(l.d_cpta)}
                      </div>
                      <div
                        className="flex items-center"
                        style={{
                          ...CELL,
                          fontFamily:
                            '"IBM Plex Mono", ui-monospace, monospace',
                        }}
                      >
                        {l.n_regl ?? "—"}
                      </div>
                      <div
                        className="flex items-center text-[#475569]"
                        style={{
                          ...CELL,
                          fontFamily:
                            '"IBM Plex Mono", ui-monospace, monospace',
                        }}
                      >
                        {l.n_mattir ?? "—"}
                      </div>
                      <div
                        className="flex min-w-0 items-center font-medium"
                        style={CELL}
                      >
                        <span className="truncate">
                          {l.societe_nom ?? "—"}
                        </span>
                      </div>
                      <div
                        className={
                          matchBeac
                            ? "flex cursor-pointer items-center justify-end hover:underline"
                            : "flex items-center justify-end"
                        }
                        style={{
                          ...CELL,
                          fontFamily:
                            '"IBM Plex Mono", ui-monospace, monospace',
                          fontVariantNumeric: "tabular-nums",
                          textUnderlineOffset: 3,
                        }}
                        title={
                          estNa
                            ? "Ligne N/A — pas de rapprochement BEAC"
                            : matchBeac
                              ? "Voir le détail OP BEAC"
                              : "Aucun montant OP BEAC"
                        }
                        onClick={() => {
                          if (matchBeac) setDetail(l);
                        }}
                      >
                        {formaterSelonUnite(l.montant, unite)}
                      </div>
                      <div
                        className="flex items-center text-[#475569]"
                        style={CELL}
                      >
                        {l.mode}
                      </div>
                      <div className="flex items-center" style={CELL}>
                        <select
                          value={type}
                          disabled={!estChef || enCours}
                          onChange={(e) =>
                            patcher(l.ig_operation_id, {
                              type_recette: e.target.value,
                            })
                          }
                          className="h-[30px] w-full rounded border bg-white px-1.5 text-[12.5px] text-[#0f172a] outline-none disabled:opacity-60"
                          style={{
                            borderColor: nonQual ? "#b45309" : "#cbd5e1",
                            borderRadius: 4,
                          }}
                        >
                          {types.map((t) => (
                            <option key={t.valeur} value={t.valeur}>
                              {t.libelle}
                            </option>
                          ))}
                        </select>
                      </div>
                      <div
                        className="flex items-center justify-center"
                        style={CELL}
                      >
                        <CaseBgfi
                          on={bgfi}
                          disabled={!estChef || enCours}
                          onToggle={() =>
                            patcher(l.ig_operation_id, {
                              verifie_bgfi: !bgfi,
                            })
                          }
                        />
                      </div>
                      <div
                        className="flex items-center justify-end"
                        style={CELL}
                      >
                        <button
                          type="button"
                          disabled={!matchBeac}
                          onClick={() => {
                            if (matchBeac) setDetail(l);
                          }}
                          title={
                            estNa
                              ? "Ligne N/A — affichage manuel uniquement, sans préqualification BEAC"
                              : matchBeac
                                ? `Match OP BEAC · type proposé : ${l.type_suggere_libelle ?? l.type_suggere}`
                                : "Aucun montant OP BEAC — vérifier le relevé BGFI"
                          }
                          className={
                            matchBeac
                              ? "h-7 whitespace-nowrap rounded-[5px] border border-[#bfdccf] bg-[#f0f7f4] px-2.5 text-[12px] font-semibold text-[#1e6650] hover:brightness-95"
                              : "h-7 cursor-not-allowed whitespace-nowrap rounded-[5px] border border-[#fcd34d] bg-[#fffbeb] px-2.5 text-[12px] font-semibold text-[#92400e] line-through opacity-70"
                          }
                        >
                          Détail BEAC
                        </button>
                      </div>
                    </div>
                  );
                })}
                </div>
              </div>
              </SofTableZoneChargement>
              {pagination ? (
                <div
                  className="flex justify-end border-t border-[#e2e8f0] bg-[#f8fafc]"
                  style={{ padding: "10px 16px" }}
                >
                  {pagination}
                </div>
              ) : null}
            </>
          )}
        </section>
      </SofOraclePageChrome>

      {detail ? (
        <ModalDetailBeac
          ligne={detail}
          unite={unite}
          onClose={() => setDetail(null)}
          onAppliquerType={
            estChef
              ? (type) =>
                  patcher(detail.ig_operation_id, { type_recette: type })
              : undefined
          }
        />
      ) : null}
    </div>
  );
}
