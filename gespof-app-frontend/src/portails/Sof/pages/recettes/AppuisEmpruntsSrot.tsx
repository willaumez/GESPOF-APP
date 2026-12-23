import { Fragment, useLayoutEffect, useRef, useState, type ReactNode } from "react";
import { Link } from "react-router-dom";
import { useQuery } from "@tanstack/react-query";
import { Lock } from "lucide-react";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { SofUniteSeg } from "@/portails/Sof/components/SofUniteSeg";
import { ExportExcel } from "@/portails/Sof/components/export/ExportExcel";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/shared/components/ui/dialog";
import { useContexteRequetesSof } from "@/portails/Sof/hooks/useContexteRequetesSof";
import { useAuth } from "@/shared/hooks/use-auth";
import { cn } from "@/shared/lib/utils";
import { toutesLesLignes } from "@/portails/Sof/lib/export-recettes";
import { feuilleAppuisSrot, feuilleOperationsAppuis } from "@/portails/Sof/lib/export-appuis";
import { libelleUniteCourt, type UniteMontant } from "@/portails/Sof/lib/unite-montant";
import {
  clesAppuis,
  listerOperationsAppuis,
  optionsDetailCelluleAppui,
  optionsEtatSrotAppuis,
  type LigneEtatSrotAppui,
  type SerieAppui,
} from "@/portails/Sof/api/recettes/traitement-appuis";
import type { ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";
import { ListeOperationsAppuis } from "@/portails/Sof/components/recettes-appuis/OperationsAppuis";
import { MOIS, TRAITEMENT, afficher } from "@/portails/Sof/components/recettes-appuis/commun";
import { Chargement, Section, Vide } from "@/portails/Sof/components/traitement-recettes/elements";
import {
  BOUTON,
  DIALOG_CORPS,
  DIALOG_PIED,
  ENTETE,
  FOND_MOIS_PERIODE,
  LIGNE_SURVOL,
  LIGNE_TOTAL,
  MONO,
  TABLE,
  TD,
  TH,
  TH_MOIS_PERIODE,
  dateHeureFr,
  indexMoisPeriode,
  messageErreur,
} from "@/portails/Sof/components/traitement-recettes/styles";

const FIGEE = "sticky left-0 z-[1] w-px whitespace-nowrap";
/** Colonne Code figée juste après Natures : `left` vient de la largeur mesurée de Natures. */
const FIGEE_CODE = "sticky z-[1] w-px whitespace-nowrap";
const BLOC = "font-semibold [&>td]:bg-[#f1f5f9]";
const GRISEE = "italic [&>td]:bg-[#fafafa] [&>td]:text-[#94a3b8]";

/**
 * Recettes › Appuis, avances et emprunts › Emprunts et SROT : présentation de la feuille « Avance Appuis
 * et Emprunts » du RD Model. Les remboursements sont des dépenses, montrés grisés pour information.
 */
export default function AppuisEmpruntsSrot() {
  const contexte = useContexteRequetesSof();
  const [unite, setUnite] = useState<UniteMontant>("M");
  const [cellule, setCellule] = useState<{ ligne: LigneEtatSrotAppui; mois: number } | null>(null);
  const requete = useQuery(optionsEtatSrotAppuis(contexte));
  const etat = requete.data;
  const annee = etat?.exercice ?? contexte.fin?.slice(0, 4);
  const clos = etat?.mois_cloture ?? 0;
  const courant = etat ? indexMoisPeriode(contexte.fin, Number(etat.exercice)) : null;
  const styleMois = (i: number) => (i === courant ? { ...MONO, ...FOND_MOIS_PERIODE } : MONO);

  const refNatures = useRef<HTMLTableCellElement>(null);
  const [largeurNatures, setLargeurNatures] = useState(0);
  const tableauAffiche = requete.isSuccess;
  useLayoutEffect(() => {
    const th = refNatures.current;
    if (!th) return undefined;
    setLargeurNatures(th.offsetWidth);
    if (typeof ResizeObserver === "undefined") return undefined;
    const observateur = new ResizeObserver(() => setLargeurNatures(th.offsetWidth));
    observateur.observe(th);
    return () => observateur.disconnect();
  }, [tableauAffiche]);

  /** Cellules d'une série ; cliquables pour une ligne SROT ou une ligne d'information. */
  const cellules = (serie: SerieAppui, ligne: LigneEtatSrotAppui | null) =>
    serie.mois.map((m, i) => (
      <td key={MOIS[i]} className={cn(TD, ligne ? "p-0" : "", "text-right whitespace-nowrap")} style={styleMois(i)}>
        {ligne && Number(m) !== 0 ? (
          <button type="button" aria-label={`${ligne.libelle_agent} ${MOIS[i]}`} className="w-full px-2 py-1.5 text-right hover:bg-[#e3f1ea]" onClick={() => setCellule({ ligne, mois: i + 1 })}>
            {afficher(m, unite)}
          </button>
        ) : (
          <span className={ligne ? "px-2 text-[#cbd5e1]" : ""}>{afficher(m, unite)}</span>
        )}
      </td>
    ));
  const total = (serie: SerieAppui) => (
    <td className={cn(TD, "text-right font-semibold whitespace-nowrap")} style={MONO}>
      {afficher(serie.total, unite)}
    </td>
  );
  const libelle = (contenu: ReactNode, retrait = false) => <td className={cn(TD, FIGEE, retrait && "pl-8")}>{contenu}</td>;
  const code = (c: string | null | undefined) => (
    <td className={cn(TD, FIGEE_CODE, "text-[#1e6650]")} style={{ ...MONO, left: largeurNatures }}>
      {c ?? ""}
    </td>
  );

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        title="Emprunts et SROT"
        description={`Exercice ${annee ?? "…"} : émissions, tirages, emprunts et appuis reportés dans la SROT (lignes 83 à 89).`}
        actions={
          <div className="flex flex-wrap items-end gap-3">
            <SofUniteSeg value={unite} onChange={setUnite} />
            <ExportExcel
              titre="Appuis, avances et emprunts"
              fichier={`Avance-Appuis-Emprunts-${annee ?? ""}`}
              note="Montants en FCFA. Opérations : toutes celles de l’exercice."
              feuilles={
                etat
                  ? [
                      { id: "srot", libelle: "Avance Appuis et Emprunts", lignes: () => feuilleAppuisSrot(etat) },
                      {
                        id: "operations",
                        libelle: "Opérations",
                        cle: clesAppuis.de(contexte, "operations", { mois: "tous" }),
                        charger: async (max, signal) =>
                          feuilleOperationsAppuis(
                            await toutesLesLignes(async (page, par_page) => {
                              const r = await listerOperationsAppuis(contexte, { mois: "tous", page, par_page }, signal);
                              return { lignes: r.items, total: r.total, pages: r.pages };
                            }, max),
                          ),
                      },
                    ]
                  : []
              }
            />
          </div>
        }
      />
      {requete.isPending ? (
        <Chargement />
      ) : requete.isError ? (
        <Vide>{messageErreur(requete.error)}</Vide>
      ) : (
        <Section titre={`Avance Appuis et Emprunts ${requete.data.exercice}`} sousTitre={`Montants en ${libelleUniteCourt(unite)}. Cliquez un montant pour voir sa composition.`}>
          <div className="overflow-x-auto">
            <table className={cn(TABLE, "min-w-[1500px] text-[12px]")}>
              <thead>
                <tr className={ENTETE}>
                  <th ref={refNatures} className={cn(TH, FIGEE, "z-[2] text-left")}>
                    Natures
                  </th>
                  <th className={cn(TH, FIGEE_CODE, "z-[2] text-left")} style={{ left: largeurNatures }}>
                    Code
                  </th>
                  {MOIS.map((m, i) => (
                    <th key={m} className={cn(TH, "text-right", i === courant && TH_MOIS_PERIODE)} title={i < clos ? "Mois clôturé" : undefined}>
                      {i < clos ? <Lock size={11} className="mr-1 inline" aria-label="Clôturé" /> : null}
                      {m}
                    </th>
                  ))}
                  <th className={cn(TH, "text-right")}>Total</th>
                </tr>
              </thead>
              <tbody>
                {requete.data.lignes.map((l) => (
                  <Fragment key={l.id}>
                    {l.remboursement ? (
                      <>
                        <tr className={BLOC}>
                          {libelle(l.libelle_agent)}
                          {code(null)}
                          {cellules(l, null)}
                          {total(l)}
                        </tr>
                        <tr className={LIGNE_SURVOL}>
                          {libelle("Émission", true)}
                          {code(l.ligne_srot?.code)}
                          {cellules(l, l)}
                          {total(l)}
                        </tr>
                        <tr className={GRISEE} data-testid="remboursement">
                          {libelle(<>Remboursement <span className="text-[11px]">(dépense)</span></>, true)}
                          {code(l.remboursement.code)}
                          {cellules(l.remboursement, null)}
                          {total(l.remboursement)}
                        </tr>
                      </>
                    ) : (
                      <tr className={l.ligne_srot ? (l.bailleurs.length > 0 ? BLOC : LIGNE_SURVOL) : GRISEE}>
                        {libelle(l.libelle_agent)}
                        {code(l.ligne_srot?.code ?? "—")}
                        {cellules(l, l)}
                        {total(l)}
                      </tr>
                    )}
                    {l.bailleurs.map((b) => (
                      <tr key={b.code} className={LIGNE_SURVOL} data-testid="bailleur">
                        {libelle(b.libelle, true)}
                        {code(b.code)}
                        {cellules(b, null)}
                        {total(b)}
                      </tr>
                    ))}
                  </Fragment>
                ))}
                <tr className={LIGNE_TOTAL}>
                  {libelle(`Total Emprunts (ligne 82 = lignes ${requete.data.total.lignes_srot.join(", ")})`)}
                  {code("82")}
                  {cellules(requete.data.total, null)}
                  {total(requete.data.total)}
                </tr>
              </tbody>
            </table>
          </div>
          {requete.data.lignes.length > 0 && clos === 0 && !requete.data.lignes.some((l) => Number(l.total) !== 0) ? (
            <p className="m-0 border-t border-[#e2e8f0] px-4 py-2 text-[12px] text-[#64748b]">
              Aucun montant pour l’exercice. Les sources du mois se vérifient dans{" "}
              <Link className="font-semibold text-[#1e6650] underline" to={TRAITEMENT}>
                Traitement du mois
              </Link>
              .
            </p>
          ) : null}
        </Section>
      )}

      {cellule ? <DialogCellule contexte={contexte} ligne={cellule.ligne} mois={cellule.mois} unite={unite} annee={annee} onFermer={() => setCellule(null)} /> : null}
    </div>
  );
}

function DialogCellule({
  contexte,
  ligne,
  mois,
  unite,
  annee,
  onFermer,
}: {
  contexte: ContexteRequetesSof;
  ligne: LigneEtatSrotAppui;
  mois: number;
  unite: UniteMontant;
  annee: number | string | undefined;
  onFermer: () => void;
}) {
  const { hasAnyRole } = useAuth();
  const detail = useQuery(optionsDetailCelluleAppui(contexte, ligne.id, mois));
  const d = detail.data;
  const calculee = ligne.alimentation.code === "CALCULEE";

  return (
    <Dialog open onOpenChange={(o) => (o ? undefined : onFermer())}>
      <DialogContent className="flex max-h-[calc(100dvh-2rem)] w-full max-w-[calc(100%-2rem)] flex-col gap-0 overflow-hidden p-0 sm:max-w-[min(1080px,calc(100vw-2rem))]">
        <div className={DIALOG_CORPS}>
          <DialogHeader>
            <DialogTitle>
              {ligne.libelle_agent}
              {ligne.ligne_srot ? ` (${ligne.ligne_srot.code})` : ""} · {MOIS[mois - 1]} {annee}
            </DialogTitle>
            <DialogDescription>
              {calculee ? `Ligne calculée : valeur du CodeM ${ligne.code_m?.code ?? ""} des dépenses manuelles.` : "Ligne saisie : somme des opérations du mois."}
              {d ? ` Montant du mois : ${afficher(d.montant, unite)}${d.fige ? " (mois clôturé)" : ""}.` : ""}
            </DialogDescription>
          </DialogHeader>
          {detail.isPending ? (
            <Chargement compact />
          ) : detail.isError || !d ? (
            <Vide>{messageErreur(detail.error)}</Vide>
          ) : calculee ? (
            <>
              <Section titre="Composition" sousTitre="Lignes des grilles des dépenses manuelles qui forment le montant.">
                <table className={TABLE}>
                  <thead>
                    <tr className={ENTETE}>
                      <th className={cn(TH, "text-left")}>Composante</th>
                      <th className={cn(TH, "text-left")}>Grille</th>
                      <th className={cn(TH, "text-right")}>Montant</th>
                    </tr>
                  </thead>
                  <tbody>
                    {d.composantes.map((c) => (
                      <tr key={c.grille + c.cellule} className={LIGNE_SURVOL}>
                        <td className={TD}>{c.libelle}</td>
                        <td className={TD}>{c.grille}</td>
                        <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                          {afficher(c.montant, unite)}
                        </td>
                      </tr>
                    ))}
                    <tr className={LIGNE_TOTAL}>
                      <td className={TD} colSpan={2}>
                        Montant du mois
                      </td>
                      <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                        {afficher(d.montant, unite)}
                      </td>
                    </tr>
                  </tbody>
                </table>
              </Section>
              <Section titre="État du service" sousTitre={d.service ? `Fourni par ${d.service}.` : undefined}>
                {d.depots.length === 0 ? (
                  <p className="m-0 px-4 py-3 text-[13px] text-[#64748b]">Aucun état déposé pour ce mois : le montant vient de la grille saisie.</p>
                ) : (
                  <ul className="m-0 list-none divide-y divide-[#eef2f4] p-0">
                    {d.depots.map((x) => (
                      <li key={x.fichier + x.depose_le} className="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5 text-[13px]">
                        <span>
                          {x.fichier} <span className="text-[#64748b]">· déposé le {dateHeureFr(x.depose_le)}</span>
                        </span>
                        {x.page ? (
                          <Link className="font-semibold text-[#1e6650] underline" to={x.page}>
                            Voir l’import
                          </Link>
                        ) : null}
                      </li>
                    ))}
                  </ul>
                )}
              </Section>
            </>
          ) : (
            <ListeOperationsAppuis
              contexte={contexte}
              unite={unite}
              modifiable={hasAnyRole(["CHEF_SOF"]) && !d.fige}
              lignes={[{ id: ligne.id, libelle_agent: ligne.libelle_agent, detail_bailleur: ligne.bailleurs.length > 0, ligne_srot: ligne.ligne_srot }]}
              fixes={{ ligne: ligne.id, mois }}
            />
          )}
        </div>
        <DialogFooter className={DIALOG_PIED}>
          <button type="button" className={BOUTON} onClick={onFermer}>
            Fermer
          </button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
