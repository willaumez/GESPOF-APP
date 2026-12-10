import { useMemo, useState, type ReactNode } from "react";
import {
  ChevronDown,
  ChevronRight,
  ChevronsDownUp,
  ChevronsUpDown,
  Loader2,
  RefreshCw,
} from "lucide-react";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { SofChargement } from "@/portails/Sof/components/SofTableChargement";
import {
  type EtatRdModel,
  type LigneEtatRdModel,
  type ModeRdModel,
} from "@/portails/Sof/api/srot/rd-model";
import { formatMontant } from "@/shared/lib/format";
import { cn } from "@/shared/lib/utils";

const RETRAIT = 20;
const POLICE_MONO = '"IBM Plex Mono", ui-monospace, monospace';
/** Padding horizontal px-2.5 (10+10) + petit jeu pour mono. */
const PADDING_CODE_PX = 24;

function grilleColonnes(largeurCodePx: number): string {
  return `${largeurCodePx}px minmax(220px, 1.6fr) 140px 140px`;
}

type ModeVue = "liste" | "arbre";

type LigneArbre = {
  cle: string;
  ligne_rd: number;
  code: string;
  code_drill: string;
  libelle: string;
  type: string;
  niveau: number;
  titre: boolean;
  mois: number;
  cumul: number;
  nb_enfants: number;
  chemin_parents: string[];
};

type NoeudArbre = LigneEtatRdModel & {
  ligne_rd: number;
  enfants: NoeudArbre[];
};

function construireArbreParParent(lignes: LigneEtatRdModel[]): NoeudArbre[] {
  const byRd = new Map<number, NoeudArbre>();
  for (const l of lignes) {
    const rd = l.ligne_rd;
    if (rd == null || rd < 1) continue;
    byRd.set(rd, { ...l, ligne_rd: rd, enfants: [] });
  }
  const racines: NoeudArbre[] = [];
  for (const l of lignes) {
    const rd = l.ligne_rd;
    if (rd == null || !byRd.has(rd)) continue;
    const noeud = byRd.get(rd)!;
    const parent = l.parent_ligne_rd;
    if (parent != null && parent > 0 && byRd.has(parent)) {
      byRd.get(parent)!.enfants.push(noeud);
    } else {
      racines.push(noeud);
    }
  }
  return racines;
}

/** Repli si parent_ligne_rd absent : empile selon le niveau (comme nomenclature). */
function construireArbreParNiveau(lignes: LigneEtatRdModel[]): NoeudArbre[] {
  const racines: NoeudArbre[] = [];
  const pile: NoeudArbre[] = [];
  lignes.forEach((l, i) => {
    const noeud: NoeudArbre = {
      ...l,
      ligne_rd: l.ligne_rd != null && l.ligne_rd > 0 ? l.ligne_rd : i + 1,
      enfants: [],
    };
    while (pile.length > 0 && pile[pile.length - 1]!.niveau >= noeud.niveau) {
      pile.pop();
    }
    if (pile.length === 0) {
      racines.push(noeud);
    } else {
      pile[pile.length - 1]!.enfants.push(noeud);
    }
    pile.push(noeud);
  });
  return racines;
}

function construireArbre(lignes: LigneEtatRdModel[]): NoeudArbre[] {
  const avecParent = lignes.some(
    (l) => l.parent_ligne_rd != null && l.parent_ligne_rd > 0,
  );
  return avecParent
    ? construireArbreParParent(lignes)
    : construireArbreParNiveau(lignes);
}

function aplatirArbre(
  noeuds: NoeudArbre[],
  cheminParents: string[] = [],
): LigneArbre[] {
  const out: LigneArbre[] = [];
  for (const n of noeuds) {
    const type = (n.type ?? "").toUpperCase();
    const titre =
      !!n.code_synthetique || type === "AGREGAT" || type === "TOTAL";
    const codeDrill =
      n.code_synthetique || !n.drill ? "" : (n.code_source || n.code);
    const cle = String(n.ligne_rd);
    out.push({
      cle,
      ligne_rd: n.ligne_rd,
      code: n.code,
      code_drill: codeDrill,
      libelle: n.libelle,
      type,
      niveau: n.niveau,
      titre,
      mois: Number(n.mois) || 0,
      cumul: Number(n.cumul) || 0,
      nb_enfants: n.enfants.length,
      chemin_parents: cheminParents,
    });
    if (n.enfants.length > 0) {
      out.push(...aplatirArbre(n.enfants, [...cheminParents, cle]));
    }
  }
  return out;
}

type Props = {
  titre: string;
  description: string;
  remplace: string;
  etat: EtatRdModel | null;
  chargement: boolean;
  mode: ModeRdModel;
  onMode: (m: ModeRdModel) => void;
  estChef: boolean;
  recalc: boolean;
  onRecalculer: () => void;
  onDrill: (code: string) => void;
  drill?: ReactNode;
};

export function SofRdModelArbre({
  titre,
  description,
  remplace,
  etat,
  chargement,
  mode,
  onMode,
  estChef,
  recalc,
  onRecalculer,
  onDrill,
  drill,
}: Props) {
  const [modeVue, setModeVue] = useState<ModeVue>("arbre");
  const [replies, setReplies] = useState<Record<string, boolean>>({});

  const lignesPlates = useMemo(() => {
    if (!etat?.lignes?.length) return [];
    return aplatirArbre(construireArbre(etat.lignes));
  }, [etat]);

  /** Une largeur unique (code le plus long) → colonnes alignées entre toutes les lignes. */
  const grille = useMemo(() => {
    let maxChars = 4; // en-tête « CODE »
    for (const l of lignesPlates) {
      if (l.code.length > maxChars) maxChars = l.code.length;
    }
    // IBM Plex Mono ≈ 0.6em/ch à 13px → mesure via canvas si dispo, sinon ~7.8px/ch
    let largeurTexte = maxChars * 7.8;
    if (typeof document !== "undefined") {
      const canvas = document.createElement("canvas");
      const ctx = canvas.getContext("2d");
      if (ctx) {
        ctx.font = `13px ${POLICE_MONO}`;
        largeurTexte = ctx.measureText("M".repeat(maxChars)).width;
      }
    }
    const largeurCodePx = Math.ceil(largeurTexte + PADDING_CODE_PX);
    return grilleColonnes(Math.max(largeurCodePx, 56));
  }, [lignesPlates]);

  const lignesVisibles = useMemo(() => {
    if (modeVue === "liste") return lignesPlates;
    return lignesPlates.filter(
      (l) => !l.chemin_parents.some((ancetre) => replies[ancetre]),
    );
  }, [lignesPlates, modeVue, replies]);

  const parentsAvecEnfants = useMemo(
    () => lignesPlates.filter((l) => l.nb_enfants > 0),
    [lignesPlates],
  );
  const arbreToutReplie =
    parentsAvecEnfants.length > 0 &&
    parentsAvecEnfants.every((l) => !!replies[l.cle]);

  function toutReplier(replier: boolean) {
    const next: Record<string, boolean> = {};
    for (const l of parentsAvecEnfants) {
      next[l.cle] = replier;
    }
    setReplies(next);
  }

  const sousTitre = etat
    ? `Exercice ${etat.exercice} · mois ${etat.mois} · ${etat.origine} · FCFA · ${etat.lignes.length} lignes`
    : undefined;

  return (
    <>
      <div className="flex flex-col gap-[18px]">
        <SofPageHeader
          title={titre}
          description={description}
          remplace={remplace}
          actions={
            <div className="flex flex-wrap items-center gap-2">
              <div className="inline-flex h-10 overflow-hidden rounded-[10px] border border-[#e2e8f0]">
                <button
                  type="button"
                  onClick={() => onMode("auto")}
                  className="px-3 text-sm font-medium"
                  style={{
                    background: mode === "auto" ? "#2a7f62" : "#fff",
                    color: mode === "auto" ? "#fff" : "#334155",
                  }}
                >
                  RD Model
                </button>
                <button
                  type="button"
                  onClick={() => onMode("srot")}
                  className="px-3 text-sm font-medium"
                  style={{
                    background: mode === "srot" ? "#2a7f62" : "#fff",
                    color: mode === "srot" ? "#fff" : "#334155",
                  }}
                >
                  Synthèse
                </button>
              </div>
              {estChef ? (
                <button
                  type="button"
                  disabled={recalc}
                  onClick={onRecalculer}
                  className="inline-flex h-10 items-center gap-1.5 rounded-[10px] border border-[#e2e8f0] bg-white px-3.5 text-sm font-medium text-[#334155] disabled:opacity-50"
                >
                  {recalc ? (
                    <Loader2 className="size-4 animate-spin" />
                  ) : (
                    <RefreshCw className="size-4" />
                  )}
                  Recalculer AUTO
                </button>
              ) : null}
            </div>
          }
        />

        <section className="min-w-0 overflow-hidden rounded-lg border border-[#e2e8f0] bg-white">
          <div
            className="flex flex-wrap items-center justify-between gap-2.5 border-b border-[#e2e8f0]"
            style={{ padding: "12px 16px" }}
          >
            <div className="flex min-w-0 flex-wrap items-center gap-2.5">
              <span className="text-[15px] font-semibold text-[#0f172a]">
                {titre}
              </span>
              {sousTitre ? (
                <span className="text-[12.5px] text-[#64748b]">{sousTitre}</span>
              ) : null}
            </div>
            <div className="flex flex-wrap items-center gap-2">
              {modeVue === "arbre" ? (
                <button
                  type="button"
                  onClick={() => toutReplier(!arbreToutReplie)}
                  title={
                    arbreToutReplie
                      ? "Déplier toutes les rubriques"
                      : "Replier toutes les rubriques"
                  }
                  className="inline-flex h-7 items-center gap-1.5 rounded-md border border-[#cbd5e1] bg-white px-2.5 text-[12.5px] font-semibold text-[#475569] hover:bg-[#f8fafc]"
                >
                  {arbreToutReplie ? (
                    <ChevronsUpDown size={14} />
                  ) : (
                    <ChevronsDownUp size={14} />
                  )}
                  {arbreToutReplie ? "Déplier" : "Replier"}
                </button>
              ) : null}
              <div className="flex rounded-md border border-[#cbd5e1] bg-[#f8fafc] p-0.5">
                {(
                  [
                    { id: "liste" as const, label: "Liste" },
                    { id: "arbre" as const, label: "Arbre" },
                  ] as const
                ).map((opt) => {
                  const on = modeVue === opt.id;
                  return (
                    <button
                      key={opt.id}
                      type="button"
                      onClick={() => setModeVue(opt.id)}
                      title={
                        opt.id === "liste"
                          ? "Toutes les rubriques, sans retrait"
                          : "Libellés en retrait selon le niveau, parents repliables"
                      }
                      className="h-7 rounded px-2.5 text-[12.5px] font-semibold"
                      style={{
                        background: on ? "#fff" : "transparent",
                        color: on ? "#1e6650" : "#475569",
                        boxShadow: on
                          ? "0 1px 2px rgba(15,23,42,.15)"
                          : "none",
                      }}
                    >
                      {opt.label}
                    </button>
                  );
                })}
              </div>
            </div>
          </div>

          {chargement && !etat ? (
            <SofChargement minHeight={240} />
          ) : (
            <div className="overflow-x-auto">
              <div style={{ minWidth: 720 }}>
                <div
                  className="grid border-b border-[#e2e8f0] bg-[#f8fafc]"
                  style={{ gridTemplateColumns: grille }}
                >
                  {(
                    [
                      ["Code", "flex-start"],
                      ["Libellé", "flex-start"],
                      ["Mois", "flex-end"],
                      ["Cumul", "flex-end"],
                    ] as const
                  ).map(([l, jc]) => (
                    <div
                      key={l}
                      className="whitespace-nowrap px-2.5 py-[9px] text-[11px] font-semibold tracking-[0.05em] text-[#64748b] uppercase"
                      style={{
                        display: "flex",
                        alignItems: "center",
                        justifyContent: jc,
                      }}
                    >
                      {l}
                    </div>
                  ))}
                </div>

                {lignesVisibles.length === 0 ? (
                  <div className="px-4 py-6 text-center text-[13.5px] text-[#64748b]">
                    Aucune donnée pour la période — imports et calculs à
                    brancher.
                  </div>
                ) : (
                  lignesVisibles.map((ligne) => {
                    const profondeur = ligne.chemin_parents.length;
                    const racine = profondeur === 0;
                    const arbre = modeVue === "arbre";
                    const retrait = arbre ? profondeur * RETRAIT : 0;
                    const replie = !!replies[ligne.cle];
                    const cliquable = !!ligne.code_drill;

                    return (
                      <div
                        key={ligne.cle}
                        role={cliquable ? "button" : undefined}
                        tabIndex={cliquable ? 0 : undefined}
                        onClick={() => {
                          if (ligne.code_drill) onDrill(ligne.code_drill);
                        }}
                        onKeyDown={(e) => {
                          if (!cliquable) return;
                          if (e.key === "Enter" || e.key === " ") {
                            e.preventDefault();
                            onDrill(ligne.code_drill);
                          }
                        }}
                        className={cn(
                          "relative grid min-h-[40px] border-b text-[13px]",
                          racine ? "border-[#dfe7e3]" : "border-[#eef2f4]",
                          cliquable ? "cursor-pointer" : "cursor-default",
                          racine
                            ? "bg-[#f3f7f5] hover:bg-[#eaf2ee]"
                            : ligne.titre
                              ? "bg-[#fafbfc] hover:bg-[#f4f8f6]"
                              : "bg-white hover:bg-[#f4f8f6]",
                        )}
                        style={{ gridTemplateColumns: grille }}
                      >
                        <div
                          className="flex min-w-0 items-center gap-1.5 px-2.5 py-1.5"
                          style={{ fontFamily: POLICE_MONO }}
                        >
                          <span
                            className={cn(
                              "whitespace-nowrap",
                              ligne.titre
                                ? "text-[12px] text-[#94a3b8]"
                                : racine
                                  ? "font-semibold text-[#0f172a]"
                                  : "text-[#0f172a]",
                            )}
                            title={
                              ligne.titre
                                ? "Code de regroupement (sans code officiel dans la nomenclature source)"
                                : undefined
                            }
                          >
                            {ligne.code}
                          </span>
                        </div>

                        <div
                          className="relative flex min-w-0 items-center gap-1.5 py-1.5 pr-2.5"
                          style={{ paddingLeft: 10 + retrait }}
                        >
                          {arbre
                            ? ligne.chemin_parents.map((ancetre, i) => (
                                <span
                                  key={ancetre}
                                  aria-hidden
                                  className="pointer-events-none absolute top-0 bottom-0 w-px bg-[#e2e8f0]"
                                  style={{ left: 10 + i * RETRAIT + 7 }}
                                />
                              ))
                            : null}
                          {arbre && ligne.nb_enfants > 0 ? (
                            <button
                              type="button"
                              className="flex shrink-0 rounded text-[#64748b] hover:bg-[#e2e8f0]"
                              onClick={(e) => {
                                e.stopPropagation();
                                setReplies((s) => ({
                                  ...s,
                                  [ligne.cle]: !s[ligne.cle],
                                }));
                              }}
                              aria-label={replie ? "Déplier" : "Replier"}
                              aria-expanded={!replie}
                            >
                              {replie ? (
                                <ChevronRight size={14} />
                              ) : (
                                <ChevronDown size={14} />
                              )}
                            </button>
                          ) : arbre ? (
                            <span
                              className="inline-block w-[14px] shrink-0"
                              aria-hidden
                            />
                          ) : null}
                          <span
                            className={cn(
                              "min-w-0 truncate",
                              racine
                                ? "font-semibold tracking-[0.01em] text-[#0f3d2e]"
                                : ligne.titre
                                  ? "font-semibold text-[#1e293b]"
                                  : "text-[#334155]",
                            )}
                            title={ligne.libelle}
                          >
                            {ligne.libelle}
                          </span>
                          {arbre && replie ? (
                            <span
                              className="shrink-0 rounded bg-[#eef2f4] px-1.5 text-[11px] tabular-nums text-[#64748b]"
                              title={`${ligne.nb_enfants} sous-rubrique${ligne.nb_enfants > 1 ? "s" : ""} repliée${ligne.nb_enfants > 1 ? "s" : ""}`}
                            >
                              {ligne.nb_enfants}
                            </span>
                          ) : null}
                        </div>

                        <div
                          className="flex items-center justify-end whitespace-nowrap px-2.5 py-1.5 tabular-nums text-[#334155]"
                          style={{ fontFamily: POLICE_MONO }}
                        >
                          {formatMontant(ligne.mois)}
                        </div>
                        <div
                          className="flex items-center justify-end whitespace-nowrap px-2.5 py-1.5 tabular-nums text-[#334155]"
                          style={{
                            fontFamily: POLICE_MONO,
                            fontWeight: ligne.titre || racine ? 600 : undefined,
                          }}
                        >
                          {formatMontant(ligne.cumul)}
                        </div>
                      </div>
                    );
                  })
                )}
              </div>
            </div>
          )}
        </section>
      </div>
      {drill}
    </>
  );
}
