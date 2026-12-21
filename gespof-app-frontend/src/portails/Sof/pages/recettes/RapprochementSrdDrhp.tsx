import { Fragment, useState, type CSSProperties } from "react";
import { Link } from "react-router-dom";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { Check, Loader2, MessageSquare } from "lucide-react";
import { toast } from "sonner";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { ExportExcel } from "@/portails/Sof/components/export/ExportExcel";
import {
  feuilleRapprochementDouane,
  nomFichier,
} from "@/portails/Sof/lib/export-recettes";
import { SofChargement, SOF_CHARGEMENT_DONNEES } from "@/portails/Sof/components/SofTableChargement";
import { SofUniteSeg } from "@/portails/Sof/components/SofUniteSeg";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/shared/components/ui/dialog";
import { useContexteRequetesSof } from "@/portails/Sof/hooks/useContexteRequetesSof";
import { useAuth } from "@/shared/hooks/use-auth";
import { cn } from "@/shared/lib/utils";
import {
  formaterSelonUnite,
  libelleUniteCourt,
  parseMontant,
  versFcfa,
  UNITE_MONTANT_DEFAUT,
  type UniteMontant,
} from "@/portails/Sof/lib/unite-montant";
import {
  clesRapprochementDouane,
  enregistrerLigneRapprochementDouane,
  optionsRapprochementDouane,
  validerRapprochementDouane,
  type LigneRapprochement,
} from "@/portails/Sof/api/recettes/recettes-douanieres-pages";

/**
 * Recettes douanières › Rapprochement SRD/DRHP (Service des Recettes Douanières).
 * Une ligne par compte : DOMF (lignes retenues par « Traitement du mois » sur le mois de la
 * période), DRHP saisi par le chef SOF, écart = DOMF − DRHP ; sous-total par type, total général.
 * Tout écart non nul est commenté avant validation. Présentation du rapprochement SRP/DRAP.
 */

const SOF_VERT = "#2a7f62";
const MONO = { fontFamily: '"IBM Plex Mono", ui-monospace, monospace', fontVariantNumeric: "tabular-nums" } as const;
const BOUTON =
  "inline-flex h-[38px] items-center gap-2 rounded-md border border-[#cbd5e1] bg-white px-3.5 text-[13.5px] font-semibold text-[#0f172a] hover:brightness-95 disabled:cursor-not-allowed disabled:opacity-50";
const BOUTON_VERT =
  "inline-flex h-[38px] items-center gap-2 rounded-md px-3.5 text-[13.5px] font-semibold text-white hover:brightness-95 disabled:cursor-not-allowed disabled:opacity-50";
const DIALOG_CONTENU =
  "flex max-h-[calc(100dvh-2rem)] w-full max-w-[calc(100%-2rem)] flex-col gap-0 overflow-hidden p-0 sm:max-w-[min(560px,calc(100vw-2rem))]";
const DIALOG_PIED = "m-0 gap-2 rounded-none border-t border-[#e2e8f0] bg-transparent px-4 py-3 sm:justify-end";

const RD_STICKY_SHADOW = "inset -8px 0 8px -8px rgba(15, 23, 42, 0.12)";
const RD_TH = "#1e6650";
const RD_TH_BORDURE = "#14533f";
const RD_ENTETE = "#1e6650";
const RD_LIGNE = "#ffffff";
const RD_LIGNE_HOVER = "#f8fafc";
const RD_TEXTE = "#0f172a";
const RD_TYPE = "#e3f1ea";
const RD_TYPE_TEXTE = "#1e6650";
const RD_BORDURE = "#cbd5e1";
const RD_W_TYPE = 72;
const RD_W_COMPTE = 104;
const RD_W_LIBELLE = 280;
const RD_LIGNE_HOVER_CLS =
  "[&>td:not(.rd-type)]:bg-[var(--rd-fond)] hover:[&>td:not(.rd-type)]:bg-[var(--rd-hover)] [&>td:not(.rd-type)]:transition-colors";

const styleLigne = (fond: string, hover: string, couleur: string = RD_TEXTE): CSSProperties => ({
  ["--rd-fond" as string]: fond,
  ["--rd-hover" as string]: hover,
  color: couleur,
});

function messageErreur(e: unknown): string {
  return e instanceof Error ? e.message : "Opération impossible.";
}

export default function RapprochementSrdDrhp() {
  const contexte = useContexteRequetesSof();
  const queryClient = useQueryClient();
  const { hasAnyRole } = useAuth();
  const estChef = hasAnyRole(["CHEF_SOF"]);
  const periodeId = contexte.periodeId;

  const [unite, setUnite] = useState<UniteMontant>(UNITE_MONTANT_DEFAUT);
  const [brouillons, setBrouillons] = useState<Record<string, string>>({});
  const [commentaire, setCommentaire] = useState<{ ligne: LigneRapprochement; texte: string } | null>(null);
  const [enCours, setEnCours] = useState(false);

  const rapprochement = useQuery(optionsRapprochementDouane(contexte));
  const data = rapprochement.data;
  const lignes = data?.lignes ?? [];
  const groupes = data?.groupes?.length ? data.groupes : lignes.length ? [{ libelle: "Comptes", lignes }] : [];
  const ecartsCommentes = data?.ecarts_commentes ?? false;

  const recharger = () => queryClient.invalidateQueries({ queryKey: clesRapprochementDouane.racine });

  /** Montant DRHP en FCFA : saisie en cours (dans l'unité affichée) ou montant enregistré. */
  function externeFcfa(l: LigneRapprochement): string {
    return brouillons[l.cle] !== undefined ? versFcfa(brouillons[l.cle], unite) : l.montant_externe;
  }

  function ecart(l: LigneRapprochement): number {
    return parseMontant(l.montant_domf) - parseMontant(externeFcfa(l));
  }

  async function enregistrerExterne(l: LigneRapprochement) {
    if (!estChef || periodeId == null) return;
    const saisie = brouillons[l.cle];
    if (saisie === undefined) return;
    try {
      await enregistrerLigneRapprochementDouane({ periode_id: periodeId, cle: l.cle, montant_externe: versFcfa(saisie, unite) });
      await recharger();
      setBrouillons((b) => {
        const reste = { ...b };
        delete reste[l.cle];
        return reste;
      });
    } catch (e) {
      toast.error(messageErreur(e));
    }
  }

  async function enregistrerCommentaire() {
    if (!estChef || periodeId == null || !commentaire) return;
    setEnCours(true);
    try {
      await enregistrerLigneRapprochementDouane({ periode_id: periodeId, cle: commentaire.ligne.cle, commentaire: commentaire.texte });
      await recharger();
      setCommentaire(null);
      toast.success("Commentaire enregistré.");
    } catch (e) {
      toast.error(messageErreur(e));
    } finally {
      setEnCours(false);
    }
  }

  async function valider() {
    if (!estChef || periodeId == null) return;
    setEnCours(true);
    try {
      queryClient.setQueryData(clesRapprochementDouane.page(contexte), await validerRapprochementDouane(periodeId));
      toast.success("Rapprochement validé.");
    } catch (e) {
      toast.error(messageErreur(e));
    } finally {
      setEnCours(false);
    }
  }

  const somme = (ls: LigneRapprochement[], f: (l: LigneRapprochement) => number) => ls.reduce((s, l) => s + f(l), 0);
  const totalDomf = somme(lignes, (l) => parseMontant(l.montant_domf));
  const totalExterne = somme(lignes, (l) => parseMontant(externeFcfa(l)));
  const aucunDomf = lignes.length > 0 && totalDomf === 0;

  const montant = (
    valeur: string | number,
    options?: { gras?: boolean; ecart?: boolean; separateurBas?: boolean; fond?: string },
  ) => {
    const n = typeof valeur === "number" ? valeur : parseMontant(valeur);
    const zero = Math.abs(n) < 0.005;
    const fondTotal = options?.fond;
    return (
      <td
        className={cn(
          "border px-2 py-1.5 text-center whitespace-nowrap",
          options?.gras && "font-semibold",
          options?.separateurBas && "border-b-2 border-b-[#94a3b8]",
        )}
        style={{
          borderColor: fondTotal ? RD_TH_BORDURE : RD_BORDURE,
          background: fondTotal,
          color: fondTotal
            ? "#ffffff"
            : options?.ecart
              ? zero
                ? "#047857"
                : "#be123c"
              : undefined,
          ...MONO,
        }}
      >
        {zero ? "-" : formaterSelonUnite(n.toFixed(2), unite)}
      </td>
    );
  };

  const celluleType = (libelle: string, rowSpan: number) => {
    const peuDeLignes = rowSpan <= 3;
    const texte = peuDeLignes ? libelle.trim().split(/\s+/).join("\n") : libelle;
    return (
      <td
        rowSpan={rowSpan}
        className={cn(
          "rd-type sticky z-[2] border border-[#cbd5e1] bg-[#e3f1ea] px-1.5 py-2.5 text-center align-middle",
          peuDeLignes ? "min-w-[72px] w-[72px]" : "min-w-[64px] w-16",
        )}
        style={{ left: 0, width: RD_W_TYPE, minWidth: RD_W_TYPE, background: RD_TYPE }}
      >
        <span
          className={cn(
            "inline-block text-[14px] font-bold leading-tight tracking-[0.06em] text-[#1e6650]",
            peuDeLignes ? "whitespace-pre-line" : "whitespace-nowrap",
          )}
          style={{ writingMode: "vertical-rl", transform: "rotate(180deg)" }}
          title={libelle}
        >
          {texte}
        </span>
      </td>
    );
  };

  const figees = (compte: string, libelle: string, gras?: boolean) => (
    <>
      <td
        className={cn("sticky z-[2] border px-2 py-1.5 whitespace-nowrap", gras && "font-semibold")}
        style={{ left: RD_W_TYPE, width: RD_W_COMPTE, minWidth: RD_W_COMPTE, borderColor: RD_BORDURE, ...MONO }}
      >
        {compte || "\u00A0"}
      </td>
      <td
        className={cn("sticky z-[2] border px-2 py-1.5", gras && "font-semibold")}
        style={{
          left: RD_W_TYPE + RD_W_COMPTE,
          width: RD_W_LIBELLE,
          minWidth: RD_W_LIBELLE,
          borderColor: RD_BORDURE,
          boxShadow: RD_STICKY_SHADOW,
        }}
      >
        {libelle}
      </td>
    </>
  );

  /** Sous-total de type : Compte + Libellé fusionnés, texte à gauche, sans séparateur vertical. */
  const totalLibelle = (libelle: string) => (
    <td
      colSpan={2}
      className="rd-fige sticky z-[2] border px-2 py-1.5 text-left font-semibold"
      style={{
        left: RD_W_TYPE,
        width: RD_W_COMPTE + RD_W_LIBELLE,
        minWidth: RD_W_COMPTE + RD_W_LIBELLE,
        borderColor: RD_BORDURE,
        boxShadow: RD_STICKY_SHADOW,
      }}
    >
      {libelle}
    </td>
  );

  /** TOTAL DOUANE : Types + Compte + Libellé fusionnés. */
  const totalGeneral = (libelle: string) => (
    <td
      colSpan={3}
      className="rd-fige sticky z-[2] border px-2 py-1.5 text-left font-semibold"
      style={{
        left: 0,
        width: RD_W_TYPE + RD_W_COMPTE + RD_W_LIBELLE,
        minWidth: RD_W_TYPE + RD_W_COMPTE + RD_W_LIBELLE,
        borderColor: RD_TH_BORDURE,
        background: RD_ENTETE,
        color: "#ffffff",
        boxShadow: RD_STICKY_SHADOW,
      }}
    >
      {libelle}
    </td>
  );

  const boutonExport = (
    <ExportExcel
      titre="Rapprochement SRD/DRHP"
      fichier={nomFichier("Rapprochement-SRD-DRHP", contexte)}
      disabled={lignes.length === 0}
      note="Montants enregistrés, en FCFA."
      feuilles={[{ id: "rapprochement", libelle: "Rapprochement", lignes: () => feuilleRapprochementDouane(groupes) }]}
    />
  );

  const actions = estChef ? (
    <div className="flex flex-wrap gap-2">
      {boutonExport}
      <button
        type="button"
        className={BOUTON}
        disabled={lignes.length === 0}
        onClick={() => {
          const aCommenter = lignes.find((l) => Math.abs(ecart(l)) > 0.005 && !l.commentaire) ?? lignes[0];
          if (aCommenter) setCommentaire({ ligne: aCommenter, texte: aCommenter.commentaire ?? "" });
        }}
      >
        <MessageSquare size={16} />
        {ecartsCommentes ? "Écarts commentés" : "Commenter un écart"}
      </button>
      <button
        type="button"
        className={BOUTON_VERT}
        style={{ background: SOF_VERT }}
        disabled={enCours || !ecartsCommentes || lignes.length === 0}
        title={ecartsCommentes ? undefined : "Commentez d’abord les écarts non nuls."}
        onClick={() => void valider()}
      >
        {enCours ? <Loader2 size={16} className="animate-spin" /> : <Check size={16} strokeWidth={2.4} />}
        Valider
      </button>
    </div>
  ) : (
    boutonExport
  );

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        title="Rapprochement SRD/DRHP"
        description="DOMF vs DRHP par compte — écarts à commenter avant validation."
        actions={actions}
        onglets={
          <div className="flex flex-wrap items-center justify-between gap-3">
            <span className="text-[12.5px] text-[#64748b]">
              {data?.valide
                ? "Rapprochement validé."
                : ecartsCommentes
                  ? "Écarts commentés : le rapprochement peut être validé."
                  : "Écart non nul à commenter avant validation."}
            </span>
            <SofUniteSeg value={unite} onChange={setUnite} />
          </div>
        }
      />

      {rapprochement.isPending && periodeId != null ? (
        <SofChargement message={SOF_CHARGEMENT_DONNEES} className="rounded-lg border border-[#e2e8f0] bg-white" />
      ) : rapprochement.isError ? (
        <div className="rounded-lg border border-[#e2e8f0] bg-white px-4 py-10 text-center text-[13.5px] text-[#64748b]">
          {messageErreur(rapprochement.error)}
        </div>
      ) : (
        <section className="min-w-0 overflow-hidden rounded-lg border border-[#e2e8f0] bg-white">
          <div className="flex flex-wrap items-end gap-x-4 gap-y-3 border-b border-[#e2e8f0] bg-white px-4 py-3">
            <div className="flex min-w-0 flex-col gap-0.5 pb-0.5">
              <span className="text-[15px] font-semibold text-[#0f172a]">Rapprochement par compte</span>
              <span className="text-[12.5px] text-[#64748b]">
                DOMF : lignes retenues du mois · DRHP : montant communiqué, saisi par le chef SOF · écart = DOMF − DRHP (
                {libelleUniteCourt(unite)}).
              </span>
            </div>
          </div>
          <div className="overflow-x-auto">
            <table className="w-full min-w-[980px] border-separate text-[12px] text-[#0f172a]" style={{ borderSpacing: 0 }}>
              <thead>
                <tr className="text-[11px] font-semibold uppercase tracking-[0.04em] text-white">
                  <th
                    className="sticky z-[3] border px-1.5 py-2 text-center"
                    style={{ left: 0, width: RD_W_TYPE, minWidth: RD_W_TYPE, background: RD_TH, borderColor: RD_TH_BORDURE, color: "#ffffff" }}
                  >
                    Types
                  </th>
                  <th
                    className="sticky z-[3] border px-2 py-2 text-left"
                    style={{ left: RD_W_TYPE, width: RD_W_COMPTE, minWidth: RD_W_COMPTE, background: RD_TH, borderColor: RD_TH_BORDURE, color: "#ffffff" }}
                  >
                    Compte
                  </th>
                  <th
                    className="sticky z-[3] border px-2 py-2 text-left"
                    style={{
                      left: RD_W_TYPE + RD_W_COMPTE,
                      width: RD_W_LIBELLE,
                      minWidth: RD_W_LIBELLE,
                      background: RD_TH,
                      borderColor: RD_TH_BORDURE,
                      color: "#ffffff",
                      boxShadow: RD_STICKY_SHADOW,
                    }}
                  >
                    Libellé
                  </th>
                  {["DOMF", "DRHP", "Écart"].map((titre) => (
                    <th
                      key={titre}
                      className="border px-2 py-2 text-center font-semibold whitespace-nowrap"
                      style={{ background: RD_TH, borderColor: RD_TH_BORDURE, color: "#ffffff", minWidth: 130 }}
                    >
                      {titre}
                    </th>
                  ))}
                  <th
                    className="border px-2 py-2 text-center font-semibold whitespace-nowrap"
                    style={{ background: RD_TH, borderColor: RD_TH_BORDURE, color: "#ffffff", width: 56, minWidth: 56, maxWidth: 160 }}
                  >
                    Commentaire
                  </th>
                </tr>
              </thead>
              <tbody>
                {lignes.length === 0 ? (
                  <tr>
                    <td colSpan={7} className="border px-4 py-8 text-center text-[13px] text-[#64748b]" style={{ borderColor: RD_BORDURE }}>
                      {periodeId == null ? "Aucune période SROT pour la plage de la barre du haut." : (data?.message ?? "Aucun compte douanier actif.")}
                    </td>
                  </tr>
                ) : (
                  groupes.map((g) => {
                    const domf = somme(g.lignes, (l) => parseMontant(l.montant_domf));
                    const externe = somme(g.lignes, (l) => parseMontant(externeFcfa(l)));
                    const n = g.lignes.length;
                    const rowspan = n + 1;
                    return (
                      <Fragment key={g.type ?? g.libelle}>
                        {g.lignes.map((l, i) => {
                          const e = ecart(l);
                          const aCommenter = Math.abs(e) > 0.005 && !l.commentaire;
                          return (
                            <tr key={l.cle} className={RD_LIGNE_HOVER_CLS} style={styleLigne(RD_LIGNE, RD_LIGNE_HOVER)}>
                              {i === 0 ? celluleType(g.libelle, rowspan) : null}
                              {figees(l.cle, l.libelle)}
                              {montant(l.montant_domf)}
                              {estChef ? (
                                <td className="border px-1.5 py-1" style={{ borderColor: RD_BORDURE }}>
                                  <input
                                    type="text"
                                    inputMode="decimal"
                                    aria-label={`DRHP ${l.cle}`}
                                    disabled={enCours}
                                    value={brouillons[l.cle] ?? formaterSelonUnite(l.montant_externe, unite)}
                                    onChange={(ev) => setBrouillons((b) => ({ ...b, [l.cle]: ev.target.value }))}
                                    onBlur={() => void enregistrerExterne(l)}
                                    className="h-[28px] w-full rounded border border-[#cbd5e1] bg-white px-1.5 text-center text-[12px] outline-none focus:border-[#2a7f62] disabled:opacity-60"
                                    style={MONO}
                                  />
                                </td>
                              ) : (
                                montant(l.montant_externe)
                              )}
                              {montant(e, { ecart: true })}
                              <td
                                className="border px-1.5 py-1 whitespace-nowrap"
                                style={{ borderColor: RD_BORDURE, width: 56, minWidth: 56, maxWidth: 160 }}
                              >
                                <div className="flex items-center justify-center gap-1.5">
                                  {l.commentaire ? (
                                    <span className="max-w-[96px] truncate text-[12px] text-[#475569]" title={l.commentaire}>
                                      {l.commentaire}
                                    </span>
                                  ) : null}
                                  {estChef ? (
                                    <button
                                      type="button"
                                      aria-label={`Commenter ${l.cle}`}
                                      className={cn(
                                        "grid size-7 flex-none place-items-center rounded border bg-white text-[#334155] hover:bg-[#f1f5f9]",
                                        aCommenter ? "border-[#fca5a5] text-[#be123c]" : "border-[#cbd5e1]",
                                      )}
                                      onClick={() => setCommentaire({ ligne: l, texte: l.commentaire ?? "" })}
                                    >
                                      <MessageSquare size={14} />
                                    </button>
                                  ) : l.commentaire ? null : (
                                    <span className="text-[#94a3b8]">—</span>
                                  )}
                                </div>
                              </td>
                            </tr>
                          );
                        })}
                        <tr className={RD_LIGNE_HOVER_CLS} style={styleLigne(RD_TYPE, RD_TYPE, RD_TYPE_TEXTE)}>
                          {n === 0 ? celluleType(g.libelle, 1) : null}
                          {totalLibelle(g.libelle_total ?? `Total ${g.libelle}`)}
                          {montant(domf, { gras: true, separateurBas: true })}
                          {montant(externe, { gras: true, separateurBas: true })}
                          {montant(domf - externe, { gras: true, ecart: true, separateurBas: true })}
                          <td className="border border-b-2 border-b-[#94a3b8]" style={{ borderColor: RD_BORDURE }} />
                        </tr>
                      </Fragment>
                    );
                  })
                )}
                {lignes.length > 0 ? (
                  <tr className={RD_LIGNE_HOVER_CLS} style={styleLigne(RD_ENTETE, RD_ENTETE, "#ffffff")}>
                    {totalGeneral("TOTAL DOUANE")}
                    {montant(totalDomf, { gras: true, fond: RD_ENTETE })}
                    {montant(totalExterne, { gras: true, fond: RD_ENTETE })}
                    {montant(totalDomf - totalExterne, { gras: true, fond: RD_ENTETE })}
                    <td
                      className="border px-2 py-1.5 font-semibold"
                      style={{ borderColor: RD_TH_BORDURE, background: RD_ENTETE, color: "#ffffff" }}
                    >
                      {data?.valide ? "Validé" : ""}
                    </td>
                  </tr>
                ) : null}
              </tbody>
            </table>
          </div>
          {aucunDomf ? (
            <div className="border-t border-[#e2e8f0] px-4 py-2.5 text-[12.5px] text-[#92400e]">
              Aucun montant retenu pour ce mois.{" "}
              <Link className="font-semibold text-[#1e6650] underline" to="/sof/recettes/douanieres/traitement">
                Lancer l’extraction dans « Traitement du mois »
              </Link>
            </div>
          ) : null}
        </section>
      )}

      <Dialog open={commentaire !== null} onOpenChange={(o) => (o ? null : setCommentaire(null))}>
        <DialogContent className={DIALOG_CONTENU}>
          <div className="min-h-0 flex-1 space-y-4 overflow-y-auto p-4">
            <DialogHeader>
              <DialogTitle>Commenter l’écart DOMF / DRHP</DialogTitle>
              <DialogDescription>
                {commentaire?.ligne.cle} · {commentaire?.ligne.libelle}
              </DialogDescription>
            </DialogHeader>
            <label className="flex flex-col gap-1.5 text-[13px] font-semibold text-[#334155]">
              Commentaire
              <textarea
                aria-label="Commentaire"
                rows={3}
                value={commentaire?.texte ?? ""}
                onChange={(e) => setCommentaire((c) => (c ? { ...c, texte: e.target.value } : c))}
                className="rounded-md border border-[#cbd5e1] px-2.5 py-2 text-[13.5px] font-normal outline-none focus:border-[#2a7f62]"
              />
            </label>
          </div>
          <DialogFooter className={DIALOG_PIED}>
            <button type="button" className={BOUTON} onClick={() => setCommentaire(null)}>
              Annuler
            </button>
            <button type="button" className={BOUTON_VERT} style={{ background: SOF_VERT }} disabled={enCours} onClick={() => void enregistrerCommentaire()}>
              {enCours ? <Loader2 size={16} className="animate-spin" /> : null}
              Enregistrer
            </button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}
