import { useEffect, useRef, useState } from "react";
import {
  AlertTriangle,
  CheckCircle2,
  Circle,
  Clock,
  Loader2,
} from "lucide-react";
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
} from "@/shared/components/ui/dialog";
import { BandeauRechargerDonnees } from "@/portails/Sof/components/BandeauRechargerDonnees";
import { ExtractionProgress } from "@/portails/Sof/components/recettes-douanieres/ExtractionProgress";
import type {
  ActualisationResultat,
  EtapeActualisation,
} from "@/portails/Sof/api/commun/page-donnees";
import { cn } from "@/shared/lib/utils";

const SOF = "#2a7f62";
/** Déverrouillage forcé (sans écart) : double-clic → actif N secondes. */
const DEVERROUILLAGE_SEC = 5;

const STATUT_STYLE: Record<
  string,
  { label: string; row: string; chip: string }
> = {
  nouveau: {
    label: "Nouveau",
    row: "bg-[#f0fdf4]",
    chip: "bg-[#dcfce7] text-[#166534]",
  },
  modifie: {
    label: "Modifié",
    row: "bg-[#fffbeb]",
    chip: "bg-[#fef3c7] text-[#92400e]",
  },
  identique: {
    label: "Identique",
    row: "",
    chip: "bg-[#f1f5f9] text-[#64748b]",
  },
  absent: {
    label: "Absent du nouveau",
    row: "bg-[#fef2f2]",
    chip: "bg-[#fee2e2] text-[#b91c1c]",
  },
};

interface ActualiserDialogProps {
  open: boolean;
  pourcentage: number;
  etape: string | null;
  message: string | null;
  etapes: EtapeActualisation[];
  etat?: string | null;
  resultat?: ActualisationResultat | null;
  pageCode?: string | null;
  validationEnCours?: boolean;
  onValider?: (opts?: { force?: boolean }) => void;
  /** Relance Actualiser depuis le pied du dialog (même bouton que l’en-tête page). */
  onActualiser?: () => void;
  /** Relance Actualiser en relisant Oracle (sans réutiliser la lecture de moins de 30 min). */
  onRelireOracle?: () => void;
  extraitLe?: string | null;
  actualiserEnCours?: boolean;
  /** Escape / clic overlay — abandonne l’attente UI (job peut continuer côté serveur). */
  onDismiss?: () => void;
}

function cellMono(cle: string): boolean {
  return (
    cle.includes("montant") ||
    cle === "dotation" ||
    cle === "regl_total" ||
    cle === "ecart" ||
    cle === "delta" ||
    cle === "code" ||
    cle === "cle"
  );
}

function formaterCellule(cle: string, val: string): string {
  if (
    cellMono(cle) &&
    val !== "" &&
    !Number.isNaN(Number(val)) &&
    cle !== "code" &&
    cle !== "cle"
  ) {
    return Number(val).toLocaleString("fr-FR");
  }
  return val;
}

const COLONNES_DOUANES: Array<{ cle: string; libelle: string }> = [
  { cle: "cle", libelle: "Compte" },
  { cle: "libelle", libelle: "Libellé" },
  { cle: "montant_pg", libelle: "En base (PG)" },
  { cle: "montant_nouveau", libelle: "DOMF (nouveau)" },
  { cle: "delta", libelle: "Δ" },
  { cle: "statut_cmp", libelle: "Statut" },
];

/** Douanes : colonnes fixes (ignore DRPHP / écart / anciens libellés du job stocké). */
function colonnesPourAffichage(
  pageCode: string | null | undefined,
  colonnes: Array<{ cle: string; libelle: string }>,
  indicesDouane?: boolean,
): Array<{ cle: string; libelle: string }> {
  const douane =
    Boolean(indicesDouane) ||
    (pageCode?.startsWith("recettes.douanes") ?? false) ||
    colonnes.some(
      (c) =>
        c.cle === "montant_externe" ||
        c.cle === "ecart" ||
        c.libelle.toLowerCase().includes("drphp"),
    );
  if (douane) return COLONNES_DOUANES;
  return colonnes;
}

function valeurCellule(
  row: Record<string, string>,
  cle: string,
): string {
  if (row[cle] != null && row[cle] !== "") return row[cle];
  if (cle === "montant_nouveau" && row.montant_domf) return row.montant_domf;
  return row[cle] ?? "";
}

export function ActualiserDialog({
  open,
  pourcentage,
  etape,
  message,
  etapes,
  etat,
  resultat,
  pageCode = null,
  validationEnCours = false,
  onValider,
  onActualiser,
  onRelireOracle,
  extraitLe = null,
  actualiserEnCours = false,
  onDismiss,
}: ActualiserDialogProps) {
  const aValider = etat === "A_VALIDER";
  // Lectures Oracle récentes (préchargement, autre page) réutilisées au lieu d’être relues.
  const lecturesReutilisees = (resultat?.imports ?? []).filter(
    (i) => i.source === "oracle_recent" || i.source === "cache_oracle",
  );
  const libelleEtape =
    etapes.find((e) => e.code === etape)?.libelle ??
    (etape === "synthese"
      ? "Synthèse métier"
      : etape === "validation"
        ? "Validation d’enregistrement"
        : etape?.startsWith("import:")
          ? "Import Oracle"
          : "Actualisation");
  const tableauGlobal = resultat?.tableau;
  const onglets = resultat?.tableaux ?? [];
  const [ongletCle, setOngletCle] = useState<string | null>(null);
  const ongletActif =
    onglets.find((o) => o.cle === ongletCle) ?? onglets[0] ?? null;
  const tableau = ongletActif?.tableau ?? tableauGlobal;
  const indicesDouane =
    etapes.some((e) => /douane|rusid|domf\s*\/\s*drphp/i.test(e.libelle)) ||
    /douane|rusid/i.test(message ?? "");
  const colonnes = ongletActif
    ? (tableau?.colonnes ?? [])
    : colonnesPourAffichage(
        pageCode ?? resultat?.page_code,
        tableau?.colonnes ?? [],
        indicesDouane,
      );
  // Décision Valider : toujours sur l’ensemble des écarts de la page (tous onglets).
  const resume = tableauGlobal?.resume;
  const resumeAffiche = tableau?.resume;
  const nbEcarts =
    (resume?.nouveaux ?? 0) + (resume?.modifies ?? 0) + (resume?.absents ?? 0);
  const aDesEcarts = nbEcarts > 0;
  const [forceRestant, setForceRestant] = useState(0);
  const forceTimerRef = useRef<ReturnType<typeof setInterval> | null>(null);
  const forceActif = forceRestant > 0;
  const peutValider = aDesEcarts || forceActif;

  useEffect(() => {
    if (!open || !aValider || aDesEcarts) {
      if (forceTimerRef.current) {
        clearInterval(forceTimerRef.current);
        forceTimerRef.current = null;
      }
      setForceRestant(0);
    }
  }, [open, aValider, aDesEcarts, resume?.nouveaux, resume?.modifies, resume?.absents]);

  useEffect(() => {
    return () => {
      if (forceTimerRef.current) clearInterval(forceTimerRef.current);
    };
  }, []);

  function demarrerDeverrouillageForce() {
    if (validationEnCours || aDesEcarts) return;
    if (forceTimerRef.current) clearInterval(forceTimerRef.current);
    setForceRestant(DEVERROUILLAGE_SEC);
    forceTimerRef.current = setInterval(() => {
      setForceRestant((s) => {
        if (s <= 1) {
          if (forceTimerRef.current) {
            clearInterval(forceTimerRef.current);
            forceTimerRef.current = null;
          }
          return 0;
        }
        return s - 1;
      });
    }, 1000);
  }

  return (
    <Dialog
      open={open}
      onOpenChange={(next) => {
        if (!next) onDismiss?.();
      }}
    >
      <DialogContent
        className={cn(
          "gap-4 border-[#e2e8f0] p-5 sm:rounded-[12px]",
          aValider
            ? "w-[min(96vw,1280px)] max-w-[min(96vw,1280px)] sm:max-w-[min(96vw,1280px)]"
            : "w-full max-w-[calc(100%-2rem)] sm:max-w-xl",
        )}
        onPointerDownOutside={(e) => {
          if (onDismiss) onDismiss();
          else e.preventDefault();
        }}
        onEscapeKeyDown={(e) => {
          if (onDismiss) onDismiss();
          else e.preventDefault();
        }}
      >
        <DialogHeader>
          <DialogTitle className="text-[15px] font-semibold text-[#0f172a]">
            {aValider
              ? "Comparaison Nouveau ↔ Postgres"
              : "Actualisation en cours"}
          </DialogTitle>
        </DialogHeader>

        {!aValider ? (
          <ExtractionProgress
            accent={SOF}
            vocabulaire="chargement"
            progression={{
              actuel: pourcentage,
              total: 100,
              compte: "lot",
              libelle: message?.trim() ? message : libelleEtape,
              pourcentage,
              message: null,
            }}
          />
        ) : null}

        <ul
          className={cn(
            aValider
              ? "m-0 grid list-none gap-2 p-0 [grid-template-columns:repeat(auto-fit,minmax(210px,1fr))]"
              : "m-0 list-none space-y-2 p-0",
          )}
        >
          {etapes.map((e) => {
            const actif = e.code === etape;
            const ok = e.statut === "ok";
            const err = e.statut === "erreur";
            const enAttenteValidation =
              aValider && e.code === "validation" && !ok;
            const enCours = actif && !ok && !err && !enAttenteValidation;
            const statut = ok
              ? "OK"
              : err
                ? "Erreur"
                : enAttenteValidation
                  ? "À valider"
                  : enCours
                    ? "En cours…"
                    : "En attente";
            return (
              <li
                key={e.code}
                className={cn(
                  "flex min-w-0 items-center gap-2.5 rounded-lg border px-3 py-2",
                  ok
                    ? "border-[#bbf7d0] bg-[#f0fdf4] text-[#166534]"
                    : err
                      ? "border-[#fecaca] bg-[#fef2f2] text-[#b91c1c]"
                      : enAttenteValidation
                        ? "border-[#fde68a] bg-[#fffbeb] text-[#92400e]"
                        : enCours
                          ? "border-[#86efac] bg-[#f0f7f4] text-[#0f172a]"
                          : "border-[#e2e8f0] bg-white text-[#94a3b8]",
                )}
              >
                <span className="flex size-5 shrink-0 items-center justify-center">
                  {ok ? (
                    <CheckCircle2 size={16} />
                  ) : err ? (
                    <AlertTriangle size={16} />
                  ) : enAttenteValidation ? (
                    <Clock size={16} />
                  ) : enCours ? (
                    <Loader2 size={16} className="animate-spin text-[#2a7f62]" />
                  ) : (
                    <Circle size={14} />
                  )}
                </span>
                <span className="min-w-0 flex-1">
                  <span
                    className="block truncate text-[12.5px] font-medium leading-tight"
                    title={e.libelle}
                  >
                    {e.libelle}
                  </span>
                  <span className="mt-0.5 block text-[11px] leading-tight opacity-80">
                    {statut}
                  </span>
                </span>
              </li>
            );
          })}
        </ul>

        {aValider ? (
          <div className="min-h-0 space-y-2">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
              <p className="m-0 text-[12.5px] font-semibold text-[#0f172a]">
                Écarts par rapport aux données déjà en base
              </p>
              {tableau ? (
                <p className="m-0 text-[11.5px] text-[#64748b]">
                  {tableau.total.toLocaleString("fr-FR")} ligne
                  {tableau.total > 1 ? "s" : ""}
                  {tableau.tronque ? " (aperçu tronqué)" : ""}
                </p>
              ) : null}
            </div>

            {onglets.length > 1 ? (
              <div
                className="flex gap-1 rounded-lg border border-[#e2e8f0] bg-white p-1"
                role="tablist"
                aria-label="Résultats par onglet"
              >
                {onglets.map((o) => {
                  const actif = o.cle === ongletActif?.cle;
                  const r = o.tableau.resume;
                  const nbEcartsOnglet = r
                    ? r.nouveaux + r.modifies + r.absents
                    : 0;
                  return (
                    <button
                      key={o.cle}
                      type="button"
                      role="tab"
                      aria-selected={actif}
                      onClick={() => setOngletCle(o.cle)}
                      className={cn(
                        "flex min-w-0 flex-1 items-center justify-between gap-3 rounded-md px-3 py-2 text-left text-[13px] font-semibold transition-colors",
                        actif
                          ? "bg-[#edf7f2] text-[#1e6650] shadow-sm"
                          : "text-[#64748b] hover:bg-[#f8fafc] hover:text-[#334155]",
                      )}
                      style={
                        actif ? { boxShadow: `inset 0 -2px 0 ${SOF}` } : undefined
                      }
                    >
                      <span className="min-w-0 truncate">{o.libelle}</span>
                      <span className="flex shrink-0 items-center gap-1.5 whitespace-nowrap text-[11.5px] font-semibold tabular-nums">
                        <span
                          className={cn(
                            "rounded-md px-2 py-0.5",
                            actif
                              ? "bg-[#d8efe6] text-[#1e6650]"
                              : "bg-[#f1f5f9] text-[#64748b]",
                          )}
                          style={{
                            fontFamily:
                              '"IBM Plex Mono", ui-monospace, monospace',
                          }}
                        >
                          {o.tableau.total.toLocaleString("fr-FR")} l.
                        </span>
                        <span
                          className={cn(
                            "rounded-md px-2 py-0.5",
                            nbEcartsOnglet > 0
                              ? "bg-[#fef3c7] text-[#92400e]"
                              : "bg-[#dcfce7] text-[#166534]",
                          )}
                        >
                          {nbEcartsOnglet > 0
                            ? `${nbEcartsOnglet.toLocaleString("fr-FR")} écart${nbEcartsOnglet > 1 ? "s" : ""}`
                            : "Aucun écart"}
                        </span>
                      </span>
                    </button>
                  );
                })}
              </div>
            ) : null}

            {resumeAffiche ? (
              <div className="flex flex-wrap gap-2 text-[11.5px]">
                <span className="rounded-full bg-[#dcfce7] px-2.5 py-0.5 font-semibold text-[#166534]">
                  {resumeAffiche.nouveaux} nouveaux
                </span>
                <span className="rounded-full bg-[#fef3c7] px-2.5 py-0.5 font-semibold text-[#92400e]">
                  {resumeAffiche.modifies} modifiés
                </span>
                <span className="rounded-full bg-[#f1f5f9] px-2.5 py-0.5 font-semibold text-[#64748b]">
                  {resumeAffiche.identiques} identiques
                </span>
                <span className="rounded-full bg-[#fee2e2] px-2.5 py-0.5 font-semibold text-[#b91c1c]">
                  {resumeAffiche.absents} absents
                </span>
              </div>
            ) : null}

            {tableau && tableau.lignes.length > 0 && colonnes.length > 0 ? (
              <div className="max-h-[min(52vh,520px)] overflow-auto rounded-lg border border-[#e2e8f0]">
                <table className="w-full min-w-[720px] border-collapse text-[12.5px]">
                  <thead className="sticky top-0 z-[1] bg-[#f8fafc]">
                    <tr className="border-b border-[#e2e8f0]">
                      {colonnes.map((c) => (
                        <th
                          key={c.cle}
                          className={cn(
                            "px-2.5 py-2 text-[10.5px] font-semibold uppercase tracking-[0.04em] text-[#64748b]",
                            cellMono(c.cle) ? "text-right" : "text-left",
                          )}
                        >
                          {c.libelle}
                        </th>
                      ))}
                    </tr>
                  </thead>
                  <tbody>
                    {tableau.lignes.map((row, i) => {
                      const st =
                        STATUT_STYLE[row.statut_cmp ?? ""] ??
                        STATUT_STYLE.identique;
                      return (
                        <tr
                          key={i}
                          className={cn(
                            "border-b border-[#eef2f4] text-[#0f172a]",
                            st.row,
                          )}
                        >
                          {colonnes.map((c) => {
                            const val = valeurCellule(row, c.cle);
                            if (c.cle === "statut_cmp") {
                              return (
                                <td key={c.cle} className="px-2.5 py-1.5">
                                  <span
                                    className={cn(
                                      "inline-flex rounded-full px-2 py-0.5 text-[11px] font-semibold",
                                      st.chip,
                                    )}
                                  >
                                    {st.label}
                                  </span>
                                </td>
                              );
                            }
                            return (
                              <td
                                key={c.cle}
                                className={
                                  cellMono(c.cle)
                                    ? "px-2.5 py-1.5 text-right tabular-nums"
                                    : "px-2.5 py-1.5"
                                }
                                style={
                                  cellMono(c.cle)
                                    ? {
                                        fontFamily:
                                          '"IBM Plex Mono", ui-monospace, monospace',
                                      }
                                    : undefined
                                }
                              >
                                {formaterCellule(c.cle, val)}
                              </td>
                            );
                          })}
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
              </div>
            ) : (
              <div className="rounded-lg border border-dashed border-[#e2e8f0] px-3 py-6 text-center text-[12.5px] text-[#64748b]">
                Aucune ligne à comparer.
              </div>
            )}
            {message ? (
              <p className="m-0 text-[12px] text-[#64748b]">{message}</p>
            ) : null}
          </div>
        ) : null}

        {aValider && lecturesReutilisees.length > 0 ? (
          <p className="m-0 rounded-md bg-[#f1f5f9] px-3 py-2 text-[12px] text-[#475569]">
            Comparaison faite avec {lecturesReutilisees.length > 1 ? "des lectures" : "une lecture"} Oracle
            de moins de 30 minutes ({lecturesReutilisees.map((i) => i.libelle).join(", ")}).
            {onRelireOracle ? " « Relire Oracle maintenant » relit chaque source (quelques minutes)." : null}
          </p>
        ) : null}

        {aValider ? (
          <div className="flex flex-wrap items-center justify-between gap-x-3 gap-y-2">
            <p className="m-0 min-w-0 flex-1 text-[12.5px] font-medium text-[#64748b]">
              {resume && !aDesEcarts
                ? forceActif
                  ? `Déverrouillé — cliquez pour forcer l’enregistrement (${forceRestant} s).`
                  : "Aucun écart — double-cliquez sur Valider pour forcer (5 s)."
                : null}
            </p>
            <div className="flex shrink-0 flex-wrap items-center justify-end gap-2">
            {onRelireOracle ? (
              <button
                type="button"
                onClick={onRelireOracle}
                disabled={validationEnCours || actualiserEnCours}
                title="Relit Oracle pour chaque source de la page, au lieu de réutiliser une lecture de moins de 30 minutes."
                className="inline-flex h-9 items-center rounded-md border border-[#cbd5e1] bg-white px-3.5 text-[13px] font-medium text-[#0f172a] disabled:cursor-wait disabled:opacity-60"
              >
                Relire Oracle maintenant
              </button>
            ) : null}
            {onActualiser ? (
              <BandeauRechargerDonnees
                compact
                onRecharger={onActualiser}
                enCours={actualiserEnCours}
                synchroEnCours={actualiserEnCours}
                extraitLe={extraitLe}
                message={message}
                disabled={validationEnCours || actualiserEnCours}
                className="h-9"
              />
            ) : null}
            <button
              type="button"
              onClick={onDismiss}
              className="inline-flex h-9 items-center rounded-md border border-[#e2e8f0] bg-white px-3.5 text-[13px] font-medium text-[#475569]"
            >
              {aDesEcarts ? "Plus tard" : "Fermer"}
            </button>
            {onValider ? (
              <button
                type="button"
                aria-disabled={validationEnCours || !peutValider}
                title={
                  aDesEcarts
                    ? undefined
                    : forceActif
                      ? `Forcer l’enregistrement (${forceRestant} s)`
                      : "Double-cliquez pour déverrouiller 5 s"
                }
                onClick={(e) => {
                  e.preventDefault();
                  e.stopPropagation();
                  if (validationEnCours) return;
                  if (!peutValider) return;
                  onValider({ force: !aDesEcarts && forceActif });
                }}
                onDoubleClick={(e) => {
                  e.preventDefault();
                  e.stopPropagation();
                  if (validationEnCours || aDesEcarts) return;
                  demarrerDeverrouillageForce();
                }}
                className={cn(
                  "inline-flex h-9 select-none items-center rounded-md px-3.5 text-[13px] font-semibold text-white",
                  validationEnCours && "cursor-wait opacity-60",
                  !validationEnCours &&
                    !peutValider &&
                    "cursor-pointer opacity-60",
                  !validationEnCours &&
                    peutValider &&
                    !aDesEcarts &&
                    forceActif &&
                    "ring-2 ring-[#fbbf24] ring-offset-1",
                )}
                style={{
                  background:
                    "linear-gradient(180deg, #2a7f62 0%, #1e6650 100%)",
                }}
              >
                {validationEnCours
                  ? "Enregistrement…"
                  : forceActif && !aDesEcarts
                    ? `Forcer l’enregistrement (${forceRestant} s)`
                    : "Valider l’enregistrement"}
              </button>
            ) : null}
            </div>
          </div>
        ) : null}
      </DialogContent>
    </Dialog>
  );
}
