import { Fragment, useState, type CSSProperties } from "react";
import { Link } from "react-router-dom";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { Check, Loader2, MessageSquare } from "lucide-react";
import { toast } from "sonner";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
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
const RD_W_COMPTE = 104;
const RD_W_LIBELLE = 280;
const RD_LIGNE_HOVER_CLS =
  "[&>td]:bg-[var(--rd-fond)] hover:[&>td]:bg-[var(--rd-hover)] transition-colors [&>td]:transition-colors";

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

  const montant = (valeur: string | number, options?: { gras?: boolean; ecart?: boolean }) => {
    const n = typeof valeur === "number" ? valeur : parseMontant(valeur);
    const zero = Math.abs(n) < 0.005;
    return (
      <td
        className={cn("border px-2 py-1.5 text-center whitespace-nowrap", options?.gras && "font-semibold")}
        style={{ borderColor: RD_BORDURE, color: options?.ecart ? (zero ? "#047857" : "#be123c") : undefined, ...MONO }}
      >
        {zero ? "-" : formaterSelonUnite(n.toFixed(2), unite)}
      </td>
    );
  };

  const figees = (compte: string, libelle: string, gras?: boolean) => (
    <>
      <td
        className={cn("sticky z-[2] border px-2 py-1.5 whitespace-nowrap", gras && "font-semibold")}
        style={{ left: 0, width: RD_W_COMPTE, minWidth: RD_W_COMPTE, borderColor: RD_BORDURE, ...MONO }}
      >
        {compte || "\u00A0"}
      </td>
      <td
        className={cn("sticky z-[2] border px-2 py-1.5", gras && "font-semibold")}
        style={{ left: RD_W_COMPTE, width: RD_W_LIBELLE, minWidth: RD_W_LIBELLE, borderColor: RD_BORDURE, boxShadow: RD_STICKY_SHADOW }}
      >
        {libelle}
      </td>
    </>
  );

  const actions = estChef ? (
    <div className="flex flex-wrap gap-2">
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
  ) : null;

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        title="Rapprochement SRD/DRHP"
        description={
          <>
            Montants DOMF (lignes retenues dans « Traitement du mois ») et DRHP (Service des Recettes Douanières) par compte.
            <br />
            Tout écart non nul doit être commenté avant validation.
          </>
        }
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
          <div className="overflow-x-auto">
            <table className="w-full min-w-[980px] border-separate text-[12px] text-[#0f172a]" style={{ borderSpacing: 0 }}>
              <thead>
                <tr>
                  <th colSpan={6} className="border-b px-3 py-2.5 text-left" style={{ background: RD_ENTETE, borderColor: RD_ENTETE_BORDURE }}>
                    <span className="block text-[14px] font-semibold tracking-wide text-white">Rapprochement par compte</span>
                    <span className="mt-0.5 block text-[12px] font-normal text-white/80">
                      DOMF : lignes retenues du mois · DRHP : montant communiqué, saisi par le chef SOF · écart = DOMF − DRHP (
                      {libelleUniteCourt(unite)}).
                    </span>
                  </th>
                </tr>
                <tr className="text-[11px] font-semibold text-[#0f172a]">
                  <th
                    className="sticky z-[3] border px-2 py-1.5 text-left"
                    style={{ left: 0, width: RD_W_COMPTE, minWidth: RD_W_COMPTE, background: RD_COLONNES, borderColor: RD_BORDURE }}
                  >
                    Compte
                  </th>
                  <th
                    className="sticky z-[3] border px-2 py-1.5 text-left"
                    style={{ left: RD_W_COMPTE, width: RD_W_LIBELLE, minWidth: RD_W_LIBELLE, background: RD_COLONNES, borderColor: RD_BORDURE, boxShadow: RD_STICKY_SHADOW }}
                  >
                    Libellé
                  </th>
                  {["DOMF", "DRHP", "Écart"].map((titre) => (
                    <th key={titre} className="border px-2 py-1.5 text-center font-semibold whitespace-nowrap" style={{ background: RD_COLONNES, borderColor: RD_BORDURE, minWidth: 130 }}>
                      {titre}
                    </th>
                  ))}
                  <th className="border px-2 py-1.5 text-left font-semibold" style={{ background: RD_COLONNES, borderColor: RD_BORDURE, minWidth: 220 }}>
                    Commentaire
                  </th>
                </tr>
              </thead>
              <tbody>
                {lignes.length === 0 ? (
                  <tr>
                    <td colSpan={6} className="border px-4 py-8 text-center text-[13px] text-[#64748b]" style={{ borderColor: RD_BORDURE }}>
                      {periodeId == null ? "Aucune période SROT pour la plage de la barre du haut." : (data?.message ?? "Aucun compte douanier actif.")}
                    </td>
                  </tr>
                ) : (
                  groupes.map((g) => {
                    const domf = somme(g.lignes, (l) => parseMontant(l.montant_domf));
                    const externe = somme(g.lignes, (l) => parseMontant(externeFcfa(l)));
                    return (
                      <Fragment key={g.type ?? g.libelle}>
                        <tr className={RD_LIGNE_HOVER_CLS} style={styleLigne(RD_TYPE, RD_TYPE_HOVER, RD_TYPE_TEXTE)}>
                          {figees("", g.libelle, true)}
                          <td colSpan={4} className="border" style={{ borderColor: RD_BORDURE }} />
                        </tr>
                        {g.lignes.map((l) => {
                          const e = ecart(l);
                          const aCommenter = Math.abs(e) > 0.005 && !l.commentaire;
                          return (
                            <tr key={l.cle} className={RD_LIGNE_HOVER_CLS} style={styleLigne(RD_LIGNE, RD_LIGNE_HOVER)}>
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
                              <td className="border px-2 py-1" style={{ borderColor: RD_BORDURE }}>
                                <div className="flex min-w-0 items-center gap-1.5">
                                  <span
                                    className={cn("min-w-0 flex-1 truncate", aCommenter ? "font-semibold text-[#be123c]" : "text-[#475569]")}
                                    title={l.commentaire ?? undefined}
                                  >
                                    {l.commentaire || (aCommenter ? "Écart à commenter" : "—")}
                                  </span>
                                  {estChef ? (
                                    <button
                                      type="button"
                                      aria-label={`Commenter ${l.cle}`}
                                      className="grid size-7 flex-none place-items-center rounded border border-[#cbd5e1] bg-white text-[#334155] hover:bg-[#f1f5f9]"
                                      onClick={() => setCommentaire({ ligne: l, texte: l.commentaire ?? "" })}
                                    >
                                      <MessageSquare size={14} />
                                    </button>
                                  ) : null}
                                </div>
                              </td>
                            </tr>
                          );
                        })}
                        <tr className={RD_LIGNE_HOVER_CLS} style={styleLigne(RD_TYPE, RD_TYPE_HOVER, RD_TYPE_TEXTE)}>
                          {figees("", g.libelle_total ?? `Total ${g.libelle}`, true)}
                          {montant(domf, { gras: true })}
                          {montant(externe, { gras: true })}
                          {montant(domf - externe, { gras: true, ecart: true })}
                          <td className="border" style={{ borderColor: RD_BORDURE }} />
                        </tr>
                      </Fragment>
                    );
                  })
                )}
                {lignes.length > 0 ? (
                  <tr className={RD_LIGNE_HOVER_CLS} style={styleLigne(RD_ENTETE, RD_ENTETE, "#ffffff")}>
                    {figees("", "TOTAL DOUANE", true)}
                    {montant(totalDomf, { gras: true })}
                    {montant(totalExterne, { gras: true })}
                    {montant(totalDomf - totalExterne, { gras: true })}
                    <td className="border px-2 py-1.5 font-semibold" style={{ borderColor: RD_BORDURE }}>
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
