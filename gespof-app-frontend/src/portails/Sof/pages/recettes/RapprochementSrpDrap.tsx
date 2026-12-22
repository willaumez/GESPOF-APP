import { useState, type CSSProperties } from "react";
import { Link } from "react-router-dom";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { Check, Loader2, MessageSquare, Upload } from "lucide-react";
import { toast } from "sonner";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { ExportExcel } from "@/portails/Sof/components/export/ExportExcel";
import {
  feuilleRapprochementPetrole,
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
  UNITE_MONTANT_DEFAUT, type UniteMontant,
} from "@/portails/Sof/lib/unite-montant";
import {
  clesRapprochementPetrole,
  enregistrerLigneRapprochement,
  optionsRapprochementPetrole,
  validerRapprochementPetrole,
  type LigneRapprochement,
} from "@/portails/Sof/api/recettes/recettes-petrolieres-pages";
import { DialogImportSrpDrap } from "@/portails/Sof/pages/recettes/Petrole/DialogImportSrpDrap";

/**
 * Recettes pétrolières › Rapprochement SRP/DRAP.
 * Par type de recette : montant DOMF (opérations retenues par « Traitement du mois » sur le
 * mois de la période) et montant SRP/DRAP saisi par le chef SOF. Tout écart non nul est
 * commenté avant validation. Tableau présenté comme « Contrôle OP BEAC par type ».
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

/** Norme tableaux SOF (comme RD Model Douanes / Rapprochement SRD). */
const RD_STICKY_SHADOW = "inset -8px 0 8px -8px rgba(15, 23, 42, 0.12)";
const RD_TH = "#1e6650";
const RD_TH_BORDURE = "#14533f";
const RD_ENTETE = "#1e6650";
const RD_LIGNE = "#ffffff";
const RD_LIGNE_HOVER = "#f8fafc";
const RD_TEXTE = "#0f172a";
const RD_BORDURE = "#cbd5e1";
const RD_LIGNE_HOVER_CLS =
  "[&>td]:bg-[var(--rd-fond)] hover:[&>td]:bg-[var(--rd-hover)] transition-colors [&>td]:transition-colors";
const styleTh = { background: RD_TH, borderColor: RD_TH_BORDURE, color: "#ffffff" } as const;

const styleLigne = (fond: string, hover: string, couleur: string = RD_TEXTE): CSSProperties => ({
  ["--rd-fond" as string]: fond,
  ["--rd-hover" as string]: hover,
  color: couleur,
});

function messageErreur(e: unknown): string {
  return e instanceof Error ? e.message : "Opération impossible.";
}

export default function RapprochementSrpDrap() {
  const contexte = useContexteRequetesSof();
  const queryClient = useQueryClient();
  const { hasAnyRole } = useAuth();
  const estChef = hasAnyRole(["CHEF_SOF"]);
  const periodeId = contexte.periodeId;

  const [unite, setUnite] = useState<UniteMontant>(UNITE_MONTANT_DEFAUT);
  const [brouillons, setBrouillons] = useState<Record<string, string>>({});
  const [commentaire, setCommentaire] = useState<{ ligne: LigneRapprochement; texte: string } | null>(null);
  const [importOuvert, setImportOuvert] = useState(false);
  const [enCours, setEnCours] = useState(false);

  const rapprochement = useQuery(optionsRapprochementPetrole(contexte));
  const data = rapprochement.data;
  const lignes = data?.lignes ?? [];
  const ecartsCommentes = data?.ecarts_commentes ?? false;

  const recharger = () => queryClient.invalidateQueries({ queryKey: clesRapprochementPetrole.racine });

  /** Montant SRP/DRAP en FCFA : saisie en cours (dans l'unité affichée) ou montant enregistré. */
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
      await enregistrerLigneRapprochement({ periode_id: periodeId, cle: l.cle, montant_externe: versFcfa(saisie, unite) });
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
      await enregistrerLigneRapprochement({ periode_id: periodeId, cle: commentaire.ligne.cle, commentaire: commentaire.texte });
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
      queryClient.setQueryData(clesRapprochementPetrole.page(contexte), await validerRapprochementPetrole(periodeId));
      toast.success("Rapprochement validé.");
    } catch (e) {
      toast.error(messageErreur(e));
    } finally {
      setEnCours(false);
    }
  }

  async function appliquerImport(montants: Map<string, string>) {
    if (!estChef || periodeId == null) return;
    const clesConnues = new Set(lignes.map((l) => l.cle));
    const aEnregistrer = [...montants.entries()].filter(([cle]) => clesConnues.has(cle));
    if (aEnregistrer.length === 0) {
      toast.error("Aucun code type reconnu dans les fichiers (ex. IS, RMP, RS…).");
      return;
    }
    setEnCours(true);
    try {
      for (const [cle, montant_externe] of aEnregistrer) {
        await enregistrerLigneRapprochement({ periode_id: periodeId, cle, montant_externe });
      }
      const ignores = [...montants.keys()].filter((c) => !clesConnues.has(c)).length;
      await recharger();
      setImportOuvert(false);
      toast.success(
        `${aEnregistrer.length} montant(s) SRP/DRAP importé(s)${ignores > 0 ? ` · ${ignores} code(s) ignoré(s)` : ""}.`,
      );
    } catch (e) {
      toast.error(messageErreur(e));
    } finally {
      setEnCours(false);
    }
  }

  const totalDomf = lignes.reduce((s, l) => s + parseMontant(l.montant_domf), 0);
  const totalExterne = lignes.reduce((s, l) => s + parseMontant(externeFcfa(l)), 0);
  const aucunDomf = lignes.length > 0 && totalDomf === 0;

  const montant = (valeur: string | number, options?: { gras?: boolean; ecart?: boolean; fond?: string }) => {
    const n = typeof valeur === "number" ? valeur : parseMontant(valeur);
    const zero = Math.abs(n) < 0.005;
    const fond = options?.fond;
    return (
      <td
        className={cn("border px-2 py-1.5 text-center tabular-nums whitespace-nowrap", options?.gras && "font-semibold")}
        style={{
          borderColor: fond ? RD_TH_BORDURE : RD_BORDURE,
          background: fond,
          color: fond ? "#ffffff" : options?.ecart ? (zero ? "#047857" : "#be123c") : undefined,
          ...MONO,
        }}
      >
        {zero ? "-" : formaterSelonUnite(n.toFixed(2), unite)}
      </td>
    );
  };

  const boutonExport = (
    <ExportExcel
      titre="Rapprochement SRP/DRAP"
      fichier={nomFichier("Rapprochement-SRP-DRAP", contexte)}
      disabled={lignes.length === 0}
      note="Montants enregistrés, en FCFA."
      feuilles={[{ id: "rapprochement", libelle: "Rapprochement", lignes: () => feuilleRapprochementPetrole(lignes) }]}
    />
  );

  const actions = estChef ? (
    <div className="flex flex-wrap gap-2">
      {boutonExport}
      <button
        type="button"
        className={BOUTON}
        disabled={lignes.length === 0 || enCours}
        onClick={() => setImportOuvert(true)}
      >
        <Upload size={16} />
        Importer
      </button>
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
        title="Rapprochement SRP/DRAP"
        description="DOMF vs SRP/DRAP par type — écarts à commenter avant validation."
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
              <span className="text-[15px] font-semibold text-[#0f172a]">Rapprochement par type</span>
              <span className="text-[12.5px] text-[#64748b]">
                DOMF : opérations retenues du mois · SRP/DRAP : montant communiqué, saisi par le chef SOF · écart = DOMF −
                SRP/DRAP ({libelleUniteCourt(unite)}).
              </span>
            </div>
          </div>
          <div className="overflow-x-auto">
            <table className="w-full min-w-[860px] border-separate text-[12px] text-[#0f172a]" style={{ borderSpacing: 0 }}>
              <thead>
                <tr className="text-[11px] font-semibold uppercase tracking-[0.04em] text-white">
                  <th
                    className="sticky z-[3] border px-2 py-2 text-left"
                    style={{ left: 0, minWidth: 220, boxShadow: RD_STICKY_SHADOW, ...styleTh }}
                  >
                    Type
                  </th>
                  {["DOMF", "SRP/DRAP", "Écart"].map((titre) => (
                    <th
                      key={titre}
                      className="border px-2 py-2 text-center font-semibold whitespace-nowrap"
                      style={{ ...styleTh, minWidth: 130 }}
                    >
                      {titre}
                    </th>
                  ))}
                  <th
                    className="border px-2 py-2 text-center font-semibold whitespace-nowrap"
                    style={{ ...styleTh, width: 56, minWidth: 56, maxWidth: 160 }}
                  >
                    Commentaire
                  </th>
                </tr>
              </thead>
              <tbody>
                {lignes.length === 0 ? (
                  <tr>
                    <td colSpan={5} className="border px-4 py-8 text-center text-[13px] text-[#64748b]" style={{ borderColor: RD_BORDURE }}>
                      {periodeId == null ? "Aucune période SROT pour la plage de la barre du haut." : (data?.message ?? "Aucun type de recette.")}
                    </td>
                  </tr>
                ) : (
                  lignes.map((l) => {
                    const e = ecart(l);
                    const aCommenter = Math.abs(e) > 0.005 && !l.commentaire;
                    return (
                      <tr key={l.cle} className={RD_LIGNE_HOVER_CLS} style={styleLigne(RD_LIGNE, RD_LIGNE_HOVER)}>
                        <td className="sticky z-[2] border px-2 py-1.5" style={{ left: 0, minWidth: 220, borderColor: RD_BORDURE, boxShadow: RD_STICKY_SHADOW }}>
                          {l.libelle}
                        </td>
                        {montant(l.montant_domf)}
                        {estChef ? (
                          <td className="border px-1.5 py-1" style={{ borderColor: RD_BORDURE }}>
                            <input
                              type="text"
                              inputMode="decimal"
                              aria-label={`SRP/DRAP ${l.libelle}`}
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
                                aria-label={`Commenter ${l.libelle}`}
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
                  })
                )}
                {lignes.length > 0 ? (
                  <tr className={RD_LIGNE_HOVER_CLS} style={styleLigne(RD_ENTETE, RD_ENTETE, "#ffffff")}>
                    <td
                      className="sticky z-[2] border px-2 py-1.5 font-semibold"
                      style={{
                        left: 0,
                        minWidth: 220,
                        borderColor: RD_TH_BORDURE,
                        background: RD_ENTETE,
                        color: "#ffffff",
                        boxShadow: RD_STICKY_SHADOW,
                      }}
                    >
                      Total
                    </td>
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
              <Link className="font-semibold text-[#1e6650] underline" to="/sof/recettes/petrolieres/traitement">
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
              <DialogTitle>Commenter l’écart DOMF / SRP-DRAP</DialogTitle>
              <DialogDescription>{commentaire?.ligne.libelle}</DialogDescription>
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
            <button
              type="button"
              className={BOUTON_VERT}
              style={{ background: SOF_VERT }}
              disabled={enCours}
              onClick={() => void enregistrerCommentaire()}
            >
              {enCours ? <Loader2 size={16} className="animate-spin" /> : null}
              Enregistrer
            </button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <DialogImportSrpDrap
        ouvert={importOuvert}
        enCours={enCours}
        codesConnus={lignes.map((l) => l.cle)}
        onFermer={() => setImportOuvert(false)}
        onAppliquer={(montants) => void appliquerImport(montants)}
      />
    </div>
  );
}
