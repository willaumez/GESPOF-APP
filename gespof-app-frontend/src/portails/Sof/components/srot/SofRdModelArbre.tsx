import { useMemo, useState, type CSSProperties, type ReactNode } from "react";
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
const POLICE_MONO = { fontFamily: '"IBM Plex Mono", ui-monospace, monospace', fontVariantNumeric: "tabular-nums" } as const;

/** Style grille type RD Model / Excel SOF. */
const RD_ENTETE = "#1e6650";
const RD_ENTETE_BORDURE = "#165340";
const RD_COLONNES = "#f1f5f9";
const RD_LIGNE = "#ffffff";
const RD_LIGNE_HOVER = "#f8fafc";
const RD_TEXTE = "#0f172a";
const RD_TYPE = "#e3f1ea";
const RD_TYPE_HOVER = "#d4ebe0";
const RD_TYPE_TEXTE = "#1e6650";
const RD_BORDURE = "#cbd5e1";
const RD_STICKY_SHADOW = "inset -8px 0 8px -8px rgba(15, 23, 42, 0.12)";
const RD_W_CODE = 110;
const RD_W_LIB = 280;
const RD_LEFT_LIB = RD_W_CODE;
const RD_LIGNE_HOVER_CLS =
  "[&>td]:bg-[var(--rd-fond)] hover:[&>td]:bg-[var(--rd-hover)] transition-colors [&>td]:transition-colors";

const BOUTON_BANDEAU =
  "inline-flex h-7 items-center gap-1.5 rounded-md border border-white/35 bg-white/10 px-2.5 text-[12.5px] font-semibold text-white hover:bg-white/20";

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

function montantCellule(valeur: number): string {
  if (!Number.isFinite(valeur) || valeur === 0) return "-";
  return formatMontant(valeur);
}

function styleLigne(fond: string, hover: string, couleur: string = RD_TEXTE): CSSProperties {
  return {
    ["--rd-fond" as string]: fond,
    ["--rd-hover" as string]: hover,
    color: couleur,
  };
}

type Props = {
  titre: string;
  description: string;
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
            className="flex flex-wrap items-start justify-between gap-3 px-3 py-2.5"
            style={{ background: RD_ENTETE, borderBottom: `1px solid ${RD_ENTETE_BORDURE}` }}
          >
            <div className="min-w-0">
              <span className="block text-[14px] font-semibold tracking-wide text-white">{titre}</span>
              {sousTitre ? (
                <span className="mt-0.5 block text-[12px] font-normal text-white/80">{sousTitre}</span>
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
                  className={BOUTON_BANDEAU}
                >
                  {arbreToutReplie ? (
                    <ChevronsUpDown size={14} />
                  ) : (
                    <ChevronsDownUp size={14} />
                  )}
                  {arbreToutReplie ? "Déplier" : "Replier"}
                </button>
              ) : null}
              <div className="flex rounded-md border border-white/35 bg-white/10 p-0.5">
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
                        color: on ? RD_TYPE_TEXTE : "#fff",
                        boxShadow: on ? "0 1px 2px rgba(15,23,42,.15)" : "none",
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
              <table
                className="w-full min-w-[720px] border-separate text-[12px] text-[#0f172a]"
                style={{ borderSpacing: 0 }}
              >
                <thead>
                  <tr className="text-[11px] font-semibold text-[#0f172a]">
                    <th
                      className="sticky z-[3] border px-2 py-1.5 text-left"
                      style={{
                        left: 0,
                        width: RD_W_CODE,
                        minWidth: RD_W_CODE,
                        background: RD_COLONNES,
                        borderColor: RD_BORDURE,
                      }}
                    >
                      Code
                    </th>
                    <th
                      className="sticky z-[3] border px-2 py-1.5 text-left"
                      style={{
                        left: RD_LEFT_LIB,
                        width: RD_W_LIB,
                        minWidth: RD_W_LIB,
                        background: RD_COLONNES,
                        borderColor: RD_BORDURE,
                        boxShadow: RD_STICKY_SHADOW,
                      }}
                    >
                      Libellé
                    </th>
                    <th
                      className="border px-2 py-1.5 text-center font-semibold whitespace-nowrap"
                      style={{ background: RD_COLONNES, borderColor: RD_BORDURE, minWidth: 120 }}
                    >
                      Mois
                    </th>
                    <th
                      className="border px-2 py-1.5 text-center font-semibold whitespace-nowrap"
                      style={{ background: RD_COLONNES, borderColor: RD_BORDURE, minWidth: 120 }}
                    >
                      Cumul
                    </th>
                  </tr>
                </thead>
                <tbody>
                  {lignesVisibles.length === 0 ? (
                    <tr>
                      <td
                        colSpan={4}
                        className="border px-4 py-6 text-center text-[13.5px] text-[#64748b]"
                        style={{ borderColor: RD_BORDURE }}
                      >
                        Aucune donnée pour la période — imports et calculs à brancher.
                      </td>
                    </tr>
                  ) : (
                    lignesVisibles.map((ligne) => {
                      const profondeur = ligne.chemin_parents.length;
                      const racine = profondeur === 0;
                      const arbre = modeVue === "arbre";
                      const retrait = arbre ? profondeur * RETRAIT : 0;
                      const replie = !!replies[ligne.cle];
                      const cliquable = !!ligne.code_drill;
                      const miseEnAvant = racine || ligne.titre;

                      return (
                        <tr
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
                            RD_LIGNE_HOVER_CLS,
                            cliquable ? "cursor-pointer" : "cursor-default",
                          )}
                          style={styleLigne(
                            miseEnAvant ? RD_TYPE : RD_LIGNE,
                            miseEnAvant ? RD_TYPE_HOVER : RD_LIGNE_HOVER,
                            miseEnAvant ? RD_TYPE_TEXTE : RD_TEXTE,
                          )}
                        >
                          <td
                            className={cn(
                              "sticky z-[2] border px-2 py-1.5 whitespace-nowrap",
                              miseEnAvant && "font-semibold",
                            )}
                            style={{
                              left: 0,
                              width: RD_W_CODE,
                              minWidth: RD_W_CODE,
                              borderColor: RD_BORDURE,
                              ...POLICE_MONO,
                            }}
                            title={
                              ligne.titre
                                ? "Code de regroupement (sans code officiel dans la nomenclature source)"
                                : undefined
                            }
                          >
                            {ligne.code || "\u00A0"}
                          </td>
                          <td
                            className="sticky z-[2] min-w-0 border px-2 py-1.5"
                            style={{
                              left: RD_LEFT_LIB,
                              width: RD_W_LIB,
                              minWidth: RD_W_LIB,
                              borderColor: RD_BORDURE,
                              boxShadow: RD_STICKY_SHADOW,
                            }}
                          >
                            <div
                              className="relative flex min-w-0 items-center gap-1.5"
                              style={{ paddingLeft: retrait }}
                            >
                              {arbre
                                ? ligne.chemin_parents.map((ancetre, i) => (
                                    <span
                                      key={ancetre}
                                      aria-hidden
                                      className="pointer-events-none absolute top-0 bottom-0 w-px bg-[#cbd5e1]"
                                      style={{ left: i * RETRAIT + 7 }}
                                    />
                                  ))
                                : null}
                              {arbre && ligne.nb_enfants > 0 ? (
                                <button
                                  type="button"
                                  className="flex shrink-0 rounded text-current/70 hover:bg-black/5"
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
                                <span className="inline-block w-[14px] shrink-0" aria-hidden />
                              ) : null}
                              <span
                                className={cn(
                                  "min-w-0 truncate",
                                  miseEnAvant && "font-semibold",
                                )}
                                title={ligne.libelle}
                              >
                                {ligne.libelle}
                              </span>
                              {arbre && replie ? (
                                <span
                                  className="shrink-0 rounded bg-black/5 px-1.5 text-[11px] tabular-nums opacity-70"
                                  title={`${ligne.nb_enfants} sous-rubrique${ligne.nb_enfants > 1 ? "s" : ""} repliée${ligne.nb_enfants > 1 ? "s" : ""}`}
                                >
                                  {ligne.nb_enfants}
                                </span>
                              ) : null}
                            </div>
                          </td>
                          <td
                            className="border px-2 py-1.5 text-center tabular-nums whitespace-nowrap"
                            style={{ borderColor: RD_BORDURE, ...POLICE_MONO }}
                          >
                            {montantCellule(ligne.mois)}
                          </td>
                          <td
                            className={cn(
                              "border px-2 py-1.5 text-center tabular-nums whitespace-nowrap",
                              miseEnAvant && "font-semibold",
                            )}
                            style={{ borderColor: RD_BORDURE, ...POLICE_MONO }}
                          >
                            {montantCellule(ligne.cumul)}
                          </td>
                        </tr>
                      );
                    })
                  )}
                </tbody>
              </table>
            </div>
          )}
        </section>
      </div>
      {drill}
    </>
  );
}
