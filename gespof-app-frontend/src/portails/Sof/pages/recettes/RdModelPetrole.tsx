import { Fragment, useState, type CSSProperties, type ReactNode } from "react";
import { Link, useSearchParams } from "react-router-dom";
import { useQuery } from "@tanstack/react-query";
import { Download, Loader2 } from "lucide-react";
import { toast } from "sonner";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { SofChargement, SOF_CHARGEMENT_DONNEES } from "@/portails/Sof/components/SofTableChargement";
import { SofUniteSeg } from "@/portails/Sof/components/SofUniteSeg";
import { useContexteRequetesSof } from "@/portails/Sof/hooks/useContexteRequetesSof";
import { cn } from "@/shared/lib/utils";
import { formaterSelonUnite, libelleUniteCourt, UNITE_MONTANT_DEFAUT, type UniteMontant } from "@/portails/Sof/lib/unite-montant";
import type { ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";
import {
  optionsRdModelPetrole,
  optionsSynthesePetrole,
  type RdModelPetrole,
  type SynthesePetrole,
} from "@/portails/Sof/api/recettes/traitement-petrole";

/**
 * Recettes pétrolières › RD Model et contrôle OP BEAC (à la place de « Détail par société »).
 * - RD Model › Pétrole : recettes par société, groupées par type, pour l'exercice de la
 *   période (toutes les exécutions de l'année), avec le report SROT et l'export Excel ;
 * - Contrôle OP BEAC : paiements OP BEAC de la période comparés aux montants retenus.
 * Les données viennent de « Traitement du mois » (extraction, qualification, clôture).
 */

type Onglet = "rd-model" | "controle-beac";

const ONGLETS: Array<{ id: Onglet; libelle: string }> = [
  { id: "rd-model", libelle: "RD Model" },
  { id: "controle-beac", libelle: "Contrôle OP BEAC" },
];

const CHEMIN_TRAITEMENT = "/sof/recettes/petrolieres/traitement";
const BOUTON =
  "inline-flex h-[38px] items-center gap-2 rounded-md border border-[#cbd5e1] bg-white px-3.5 text-[13.5px] font-semibold text-[#0f172a] hover:brightness-95 disabled:cursor-not-allowed disabled:opacity-50";
const MONO = { fontFamily: '"IBM Plex Mono", ui-monospace, monospace', fontVariantNumeric: "tabular-nums" } as const;

function dateFr(iso: string | null | undefined): string {
  if (!iso) return "—";
  const [a, m, j] = iso.slice(0, 10).split("-");
  return `${j}/${m}/${a}`;
}

function messageErreur(e: unknown): string {
  return e instanceof Error ? e.message : "Opération impossible.";
}

export default function RdModelPetrole() {
  const contexte = useContexteRequetesSof();
  const [parametres, setParametres] = useSearchParams();
  const onglet: Onglet = parametres.get("onglet") === "controle-beac" ? "controle-beac" : "rd-model";
  const [unite, setUnite] = useState<UniteMontant>(UNITE_MONTANT_DEFAUT);

  function changerOnglet(id: Onglet) {
    const p = new URLSearchParams(parametres);
    p.set("onglet", id);
    setParametres(p, { replace: true });
  }

  const barreOnglets = (
    <div className="flex flex-wrap items-center justify-between gap-3">
      <div
        className="flex flex-wrap gap-1.5 rounded-lg border border-[#e2e8f0] bg-white p-1.5"
        role="tablist"
        aria-label="RD Model et contrôle OP BEAC"
      >
        {ONGLETS.map((o) => (
          <button
            key={o.id}
            type="button"
            role="tab"
            aria-selected={o.id === onglet}
            onClick={() => changerOnglet(o.id)}
            className={cn(
              "h-[34px] rounded-md px-3.5 text-[13px] font-semibold transition-colors",
              o.id === onglet ? "bg-[#1e6650] text-white" : "text-[#334155] hover:bg-[#e3f1ea] hover:text-[#1e6650]",
            )}
          >
            {o.libelle}
          </button>
        ))}
      </div>
      <SofUniteSeg value={unite} onChange={setUnite} />
    </div>
  );

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        title="RD Model et contrôle OP BEAC"
        description={
          <>
            Recettes pétrolières par société, groupées par type, et contrôle des paiements OP BEAC.
            <br />
            Données de « Traitement du mois » : extraction, qualification des transferts, clôture.
          </>
        }
        onglets={barreOnglets}
      />
      <div role="tabpanel">
        {onglet === "rd-model" ? (
          <OngletRdModel contexte={contexte} unite={unite} />
        ) : (
          <ControleBeacPeriode contexte={contexte} unite={unite} />
        )}
      </div>
    </div>
  );
}

// ------------------------------------------------------------------ éléments communs

function Chargement({ compact = false }: { compact?: boolean }) {
  return (
    <SofChargement
      message={SOF_CHARGEMENT_DONNEES}
      compact={compact}
      minHeight={compact ? 160 : undefined}
      className="rounded-lg border border-[#e2e8f0] bg-white"
    />
  );
}

function Vide({ children }: { children: ReactNode }) {
  return (
    <div className="rounded-lg border border-[#e2e8f0] bg-white px-4 py-10 text-center text-[13.5px] text-[#64748b]">
      {children}
    </div>
  );
}

function Section({ titre, sousTitre, outils, children }: { titre: string; sousTitre?: ReactNode; outils?: ReactNode; children: ReactNode }) {
  return (
    <section className="min-w-0 overflow-hidden rounded-lg border border-[#e2e8f0] bg-white">
      <div className="flex flex-wrap items-end justify-between gap-x-4 gap-y-3 border-b border-[#e2e8f0]" style={{ padding: "12px 16px" }}>
        <div className="flex min-w-0 flex-col gap-0.5">
          <span className="text-[15px] font-semibold text-[#0f172a]">{titre}</span>
          {sousTitre ? <span className="text-[12.5px] text-[#64748b]">{sousTitre}</span> : null}
        </div>
        {outils ? <div className="ml-auto flex flex-wrap items-end gap-x-3 gap-y-2">{outils}</div> : null}
      </div>
      {children}
    </section>
  );
}

type Colonne<T> = { titre: string; droite?: boolean; largeur: string; rendu: (l: T) => ReactNode };

function Tableau<T extends { id: number }>({ colonnes, lignes, vide, largeurMin = 960 }: { colonnes: Colonne<T>[]; lignes: T[]; vide: string; largeurMin?: number }) {
  const grille = colonnes.map((c) => c.largeur).join(" ");
  return (
    <div className="overflow-x-auto">
      <div style={{ minWidth: largeurMin }}>
        <div className="grid border-b border-[#e2e8f0] bg-[#f8fafc]" style={{ gridTemplateColumns: grille }}>
          {colonnes.map((c, i) => (
            <div
              key={`${c.titre}-${i}`}
              className={cn("px-2.5 py-[9px] text-[11px] font-semibold tracking-[0.05em] text-[#64748b] uppercase", c.droite && "text-right")}
            >
              {c.titre}
            </div>
          ))}
        </div>
        {lignes.length === 0 ? (
          <div className="px-4 py-8 text-center text-[13.5px] text-[#64748b]">{vide}</div>
        ) : (
          lignes.map((l) => (
            <div key={l.id} className="grid min-h-[44px] border-b border-[#eef2f4] text-[13px]" style={{ gridTemplateColumns: grille }}>
              {colonnes.map((c, i) => (
                <div key={i} className={cn("flex min-w-0 items-center px-2.5 py-1.5", c.droite && "justify-end")}>
                  {c.rendu(l)}
                </div>
              ))}
            </div>
          ))
        )}
      </div>
    </div>
  );
}

/** Contrôle OP BEAC de la période : il suppose une extraction faite dans « Traitement du mois ». */
function ControleBeacPeriode({ contexte, unite }: { contexte: ContexteRequetesSof; unite: UniteMontant }) {
  const synthese = useQuery(optionsSynthesePetrole(contexte));
  if (synthese.isPending) return <Chargement />;
  if (synthese.isError) return <Vide>{messageErreur(synthese.error)}</Vide>;
  if (!synthese.data.execution) {
    return (
      <Vide>
        Aucune extraction pour cette période.{" "}
        <Link className="font-semibold text-[#1e6650] underline" to={CHEMIN_TRAITEMENT}>
          Lancer l’extraction dans « Traitement du mois »
        </Link>
      </Vide>
    );
  }
  return <OngletControleBeac synthese={synthese.data} unite={unite} />;
}

// ------------------------------------------------------------------ RD Model

function millions(v: string): number {
  return Number(v) / 1e6;
}

/** Export Excel au format RD Model : A code (type ou NIF), B libellé, un mois par colonne, ligne vide entre blocs. */
async function exporterRdModel(rd: RdModelPetrole) {
  const XLSX = await import("xlsx");
  const lignes: Array<Array<string | number | null>> = [["NIF", "Sociétés pétrolières", ...rd.mois, "Total"]];
  const nombres = (montants: string[], total: string) => [...montants.map(millions), millions(total)];
  for (const bloc of rd.blocs) {
    lignes.push([bloc.cle_bloc ?? bloc.type, bloc.libelle, ...nombres(bloc.montants, bloc.total)]);
    for (const l of bloc.lignes) {
      lignes.push([l.code, l.libelle, ...nombres(l.montants, l.total)]);
    }
    lignes.push([]);
  }
  lignes.push(["", rd.pied.total_net.libelle, ...nombres(rd.pied.total_net.montants, rd.pied.total_net.total)]);
  const feuille = XLSX.utils.aoa_to_sheet(lignes);
  for (const cle of Object.keys(feuille)) {
    const cellule = feuille[cle] as { t?: string; z?: string } | undefined;
    if (!cle.startsWith("!") && cellule?.t === "n") cellule.z = "#,##0.00";
  }
  feuille["!cols"] = [{ wch: 14 }, { wch: 44 }, ...rd.mois.map(() => ({ wch: 14 })), { wch: 13 }];
  const classeur = XLSX.utils.book_new();
  XLSX.utils.book_append_sheet(classeur, feuille, "Pétrole");
  XLSX.writeFile(classeur, `RD-Model-Petrole-${rd.annee}.xlsx`);
}

/** Largeurs colonnes figées RD Model (NIF + sociétés). */
const RD_W_NIF = 118;
const RD_W_SOC = 240;
const RD_LEFT_SOC = RD_W_NIF;
const RD_STICKY_SHADOW = "inset -8px 0 8px -8px rgba(15, 23, 42, 0.12)";
/** Grille neutre (type Excel) — pas de teinte SOF sur le tableau. */
const RD_ENTETE = "#1e6650";
const RD_ENTETE_BORDURE = "#165340";
const RD_COLONNES = "#f1f5f9";
const RD_LIGNE = "#ffffff";
const RD_LIGNE_HOVER = "#f8fafc";
const RD_TEXTE = "#0f172a";
/** Lignes de type / total (comme Excel) — pas les lignes détail. */
const RD_TYPE = "#e3f1ea";
const RD_TYPE_HOVER = "#d4ebe0";
const RD_TYPE_TEXTE = "#1e6650";
const RD_ALERTE = "#f8d0d4";
const RD_ALERTE_HOVER = "#f3b8be";
const RD_ALERTE_TEXTE = "#9f1239";
const RD_BORDURE = "#cbd5e1";
const RD_LIGNE_HOVER_CLS =
  "[&>td]:bg-[var(--rd-fond)] hover:[&>td]:bg-[var(--rd-hover)] transition-colors [&>td]:transition-colors";

function montantRd(valeur: string, unite: UniteMontant): string {
  const n = Number(String(valeur).replace(/[\s\u00A0\u202F']/g, "").replace(",", "."));
  if (!Number.isFinite(n) || n === 0) return "-";
  return formaterSelonUnite(valeur, unite);
}

function OngletRdModel({ contexte, unite }: { contexte: ContexteRequetesSof; unite: UniteMontant }) {
  const rd = useQuery(optionsRdModelPetrole(contexte));
  const [export_, setExport] = useState(false);
  if (rd.isPending) return <Chargement compact />;
  if (rd.isError) return <Vide>{messageErreur(rd.error)}</Vide>;
  const d = rd.data;

  const celluleMontants = (montants: string[], total: string, gras?: boolean) =>
    [...montants, total].map((m, i) => (
      <td
        key={i}
        className={cn(
          "border px-1.5 py-1 text-center tabular-nums whitespace-nowrap",
          gras && "font-semibold",
        )}
        style={{ borderColor: RD_BORDURE, ...MONO }}
      >
        {montantRd(m, unite)}
      </td>
    ));

  const cellulesStickies = (code: string, libelle: ReactNode, gras?: boolean) => (
    <>
      <td
        className={cn("sticky z-[2] border px-2 py-1 whitespace-nowrap", gras && "font-semibold")}
        style={{ left: 0, width: RD_W_NIF, minWidth: RD_W_NIF, borderColor: RD_BORDURE, ...MONO }}
      >
        {code || "\u00A0"}
      </td>
      <td
        className={cn("sticky z-[2] min-w-0 border px-2 py-1", gras && "font-semibold")}
        style={{ left: RD_LEFT_SOC, width: RD_W_SOC, minWidth: RD_W_SOC, borderColor: RD_BORDURE, boxShadow: RD_STICKY_SHADOW }}
      >
        {libelle}
      </td>
    </>
  );

  const styleLigne = (fond: string, hover: string, couleur: string = RD_TEXTE): CSSProperties =>
    ({
      ["--rd-fond" as string]: fond,
      ["--rd-hover" as string]: hover,
      color: couleur,
    });

  return (
    <div className="flex flex-col gap-[18px]">
      <section className="min-w-0 overflow-hidden rounded-lg border border-[#e2e8f0] bg-white">
        <div
          className="flex flex-wrap items-start justify-between gap-3 px-3 py-2.5"
          style={{ background: RD_ENTETE, borderBottom: `1px solid ${RD_ENTETE_BORDURE}` }}
        >
          <div className="min-w-0">
            <span className="block text-[14px] font-semibold tracking-wide text-white">
              RD Model › Pétrole {d.annee}
            </span>
            <span className="mt-0.5 block text-[12px] font-normal text-white/80">
              Montants en {libelleUniteCourt(unite)}, toutes les exécutions de l’exercice. Un bloc par type, dans
              l’ordre du référentiel.
            </span>
          </div>
          <button
            type="button"
            className="inline-flex h-[34px] shrink-0 items-center gap-2 rounded-md border border-white/35 bg-white/10 px-3 text-[13px] font-semibold text-white hover:bg-white/20 disabled:cursor-not-allowed disabled:opacity-50"
            disabled={export_}
            onClick={async () => {
              setExport(true);
              try {
                await exporterRdModel(d);
              } catch (e) {
                toast.error(messageErreur(e));
              } finally {
                setExport(false);
              }
            }}
          >
            {export_ ? <Loader2 size={16} className="animate-spin" /> : <Download size={16} />}
            Exporter (Excel)
          </button>
        </div>
        <div className="overflow-x-auto">
          <table className="w-full min-w-[1680px] border-separate text-[12px] text-[#0f172a]" style={{ borderSpacing: 0 }}>
            <thead>
              <tr className="text-[11px] font-semibold text-[#0f172a]">
                <th
                  className="sticky z-[3] border px-2 py-1.5 text-left"
                  style={{ left: 0, width: RD_W_NIF, minWidth: RD_W_NIF, background: RD_COLONNES, borderColor: RD_BORDURE }}
                >
                  NIF
                </th>
                <th
                  className="sticky z-[3] border px-2 py-1.5 text-left"
                  style={{
                    left: RD_LEFT_SOC,
                    width: RD_W_SOC,
                    minWidth: RD_W_SOC,
                    background: RD_COLONNES,
                    borderColor: RD_BORDURE,
                    boxShadow: RD_STICKY_SHADOW,
                  }}
                >
                  Sociétés pétrolières
                </th>
                {[...d.mois, "Total"].map((m) => (
                  <th
                    key={m}
                    className="border px-1.5 py-1.5 text-center font-semibold capitalize whitespace-nowrap"
                    style={{ background: RD_COLONNES, borderColor: RD_BORDURE }}
                  >
                    {m === "Total" ? "TOTAL" : m.toLocaleLowerCase("fr-FR")}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {d.blocs.map((b) => (
                <Fragment key={b.type}>
                  <tr className={RD_LIGNE_HOVER_CLS} style={styleLigne(RD_TYPE, RD_TYPE_HOVER, RD_TYPE_TEXTE)}>
                    {cellulesStickies(
                      b.cle_bloc ?? b.type,
                      <span>
                        {b.libelle}
                        <span className="ml-1.5 text-[11px] font-normal text-[#5a8f78]">
                          ({b.type} · {b.ligne_srot})
                        </span>
                      </span>,
                      true,
                    )}
                    {celluleMontants(b.montants, b.total, true)}
                  </tr>
                  {b.lignes.map((l, i) => {
                    const alerte = l.genre === "non_prevue" || l.genre === "exceptionnelle";
                    return (
                      <tr
                        key={`${b.type}-${i}`}
                        className={RD_LIGNE_HOVER_CLS}
                        style={styleLigne(
                          alerte ? RD_ALERTE : RD_LIGNE,
                          alerte ? RD_ALERTE_HOVER : RD_LIGNE_HOVER,
                          alerte ? RD_ALERTE_TEXTE : RD_TEXTE,
                        )}
                      >
                        {cellulesStickies(
                          l.code,
                          l.genre === "non_prevue" ? (
                            <span title={(l.societes ?? []).map((s) => s.nom).join(", ")}>{l.libelle}</span>
                          ) : l.genre === "exceptionnelle" ? (
                            <span className="italic">{l.libelle}</span>
                          ) : (
                            <span className="pl-2">{l.libelle}</span>
                          ),
                        )}
                        {celluleMontants(l.montants, l.total)}
                      </tr>
                    );
                  })}
                </Fragment>
              ))}
              <tr className={RD_LIGNE_HOVER_CLS} style={styleLigne(RD_TYPE, RD_TYPE_HOVER, RD_TYPE_TEXTE)}>
                {cellulesStickies("", <span className="font-semibold">{d.pied.total_net.libelle}</span>, true)}
                {celluleMontants(d.pied.total_net.montants, d.pied.total_net.total, true)}
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <Section titre="Report SROT" sousTitre={`Somme de chaque bloc, par mois, sur la ligne SROT de son type (${libelleUniteCourt(unite)}).`}>
        <div className="overflow-x-auto">
          <table className="w-full min-w-[1680px] border-separate text-[12px] text-[#0f172a]" style={{ borderSpacing: 0 }}>
            <thead>
              <tr className="text-[11px] font-semibold text-[#0f172a]">
                <th
                  className="sticky z-[3] border px-2 py-1.5 text-left"
                  style={{ left: 0, width: RD_W_NIF, minWidth: RD_W_NIF, background: RD_COLONNES, borderColor: RD_BORDURE }}
                >
                  Ligne
                </th>
                <th
                  className="sticky z-[3] border px-2 py-1.5 text-left"
                  style={{
                    left: RD_LEFT_SOC,
                    width: RD_W_SOC,
                    minWidth: RD_W_SOC,
                    background: RD_COLONNES,
                    borderColor: RD_BORDURE,
                    boxShadow: RD_STICKY_SHADOW,
                  }}
                >
                  Libellé SROT
                </th>
                {[...d.mois, "Total"].map((m) => (
                  <th
                    key={m}
                    className="border px-1.5 py-1.5 text-center capitalize whitespace-nowrap"
                    style={{ background: RD_COLONNES, borderColor: RD_BORDURE }}
                  >
                    {m === "Total" ? "TOTAL" : m.toLocaleLowerCase("fr-FR")}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {d.srot.map((s) => (
                <tr key={`srot-${s.ligne}`} className={RD_LIGNE_HOVER_CLS} style={styleLigne(RD_LIGNE, RD_LIGNE_HOVER)}>
                  {cellulesStickies(
                    s.ligne,
                    <span>
                      {s.libelle ?? "—"}{" "}
                      <span className="text-[11px] text-[#64748b]">({s.types.join(" + ")})</span>
                    </span>,
                  )}
                  {celluleMontants(s.montants, s.total)}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </Section>

      {d.signalements.length > 0 ? (
        <div className="rounded-lg border border-[#fde68a] bg-[#fffbeb] px-4 py-3 text-[12.5px] text-[#92400e]">
          {d.signalements.map((s) => (
            <p key={s} className="m-0">
              {s}
            </p>
          ))}
        </div>
      ) : null}
    </div>
  );
}

// ------------------------------------------------------------------ Contrôle OP BEAC

function OngletControleBeac({ synthese, unite }: { synthese: SynthesePetrole; unite: UniteMontant }) {
  const c = synthese.controle_beac;
  const paiements = c.non_rapproches.map((p, i) => ({ ...p, id: i }));
  const lignes = [
    ...c.types.map((t) => ({ ...t, total: false as const })),
    { type: "total", libelle: "Total", op_beac: c.total_op_beac, gespof: c.total_gespof, ecart: c.ecart, total: true as const },
  ];

  const styleLigne = (fond: string, hover: string, couleur: string = RD_TEXTE): CSSProperties =>
    ({
      ["--rd-fond" as string]: fond,
      ["--rd-hover" as string]: hover,
      color: couleur,
    });

  const celluleMontant = (valeur: string, options?: { gras?: boolean; ecart?: boolean }) => {
    const n = Number(String(valeur).replace(/[\s\u00A0\u202F']/g, "").replace(",", "."));
    const zero = Number.isFinite(n) && n === 0;
    const couleurEcart = options?.ecart ? (zero ? "#047857" : "#be123c") : undefined;
    return (
      <td
        className={cn("border px-2 py-1.5 text-center tabular-nums whitespace-nowrap", options?.gras && "font-semibold")}
        style={{ borderColor: RD_BORDURE, color: couleurEcart, ...MONO }}
      >
        {zero ? "-" : formaterSelonUnite(valeur, unite)}
      </td>
    );
  };

  return (
    <div className="flex flex-col gap-[18px]">
      <section className="min-w-0 overflow-hidden rounded-lg border border-[#e2e8f0] bg-white">
        <div className="overflow-x-auto">
          <table className="w-full min-w-[720px] border-separate text-[12px] text-[#0f172a]" style={{ borderSpacing: 0 }}>
            <thead>
              <tr>
                <th
                  colSpan={4}
                  className="border-b px-3 py-2.5 text-left"
                  style={{ background: RD_ENTETE, borderColor: RD_ENTETE_BORDURE }}
                >
                  <span className="block text-[14px] font-semibold tracking-wide text-white">Contrôle OP BEAC par type</span>
                  <span className="mt-0.5 block text-[12px] font-normal text-white/80">
                    Paiements OP BEAC (code motif rattaché au type) comparés aux montants retenus dans GESPOF (
                    {libelleUniteCourt(unite)}).
                  </span>
                </th>
              </tr>
              <tr className="text-[11px] font-semibold text-[#0f172a]">
                <th
                  className="sticky z-[3] border px-2 py-1.5 text-left"
                  style={{ left: 0, minWidth: 220, background: RD_COLONNES, borderColor: RD_BORDURE, boxShadow: RD_STICKY_SHADOW }}
                >
                  Type
                </th>
                {["OP BEAC", "GESPOF", "Écart"].map((titre) => (
                  <th
                    key={titre}
                    className="border px-2 py-1.5 text-center font-semibold whitespace-nowrap"
                    style={{ background: RD_COLONNES, borderColor: RD_BORDURE, minWidth: 120 }}
                  >
                    {titre}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {lignes.map((t) => (
                <tr
                  key={t.type}
                  className={RD_LIGNE_HOVER_CLS}
                  style={styleLigne(
                    t.total ? RD_TYPE : RD_LIGNE,
                    t.total ? RD_TYPE_HOVER : RD_LIGNE_HOVER,
                    t.total ? RD_TYPE_TEXTE : RD_TEXTE,
                  )}
                >
                  <td
                    className={cn("sticky z-[2] border px-2 py-1.5", t.total && "font-semibold")}
                    style={{ left: 0, minWidth: 220, borderColor: RD_BORDURE, boxShadow: RD_STICKY_SHADOW }}
                  >
                    {t.libelle}
                  </td>
                  {celluleMontant(t.op_beac, { gras: t.total })}
                  {celluleMontant(t.gespof, { gras: t.total })}
                  {celluleMontant(t.ecart, { gras: t.total, ecart: true })}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </section>

      <Section
        titre={`Paiements OP BEAC non rapprochés (${c.non_rapproches.length})`}
        sousTitre="Paiements qu’aucune opération retenue ou à qualifier ne justifie."
      >
        <Tableau
          colonnes={[
            { titre: "Date", largeur: "92px", rendu: (p) => <span style={MONO}>{dateFr(p.date)}</span> },
            { titre: "N° règlement", largeur: "110px", rendu: (p) => <span style={MONO}>{p.n_regl ?? "—"}</span> },
            { titre: "Tiers", largeur: "minmax(200px,1.5fr)", rendu: (p) => <span className="truncate">{p.tiers ?? p.matricule ?? "—"}</span> },
            { titre: "Motif", largeur: "minmax(200px,1.3fr)", rendu: (p) => <span className="truncate">{p.motif}</span> },
            { titre: "Type", largeur: "150px", rendu: (p) => p.type_libelle ?? "—" },
            { titre: "Montant", droite: true, largeur: "140px", rendu: (p) => <span style={MONO}>{formaterSelonUnite(p.montant, unite)}</span> },
          ]}
          lignes={paiements}
          vide="Tous les paiements OP BEAC sont rapprochés."
        />
      </Section>
    </div>
  );
}
