import { Fragment, useState } from "react";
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
import { feuilleMouvementsRetenues, feuilleRetenuesSrot } from "@/portails/Sof/lib/export-retenues";
import { libelleUniteCourt, type UniteMontant } from "@/portails/Sof/lib/unite-montant";
import { clesRetenues, listerMouvementsRetenues, optionsEtatSrotRetenues, type CompteEtatSrot } from "@/portails/Sof/api/recettes/traitement-retenues";
import { ListeAjustementsRetenues } from "@/portails/Sof/components/recettes-retenues/AjustementsRetenues";
import { ListeMouvementsRetenues } from "@/portails/Sof/components/recettes-retenues/MouvementsRetenues";
import { MOIS, TRAITEMENT, afficher } from "@/portails/Sof/components/recettes-retenues/commun";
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
  indexMoisPeriode,
  messageErreur,
  nul,
} from "@/portails/Sof/components/traitement-recettes/styles";

const FIGEE = "sticky left-0 z-[1] w-px whitespace-nowrap";

/**
 * Recettes › Retenues pension et CNAMGS › Retenues et SROT : lignes 410 et 420 avec leurs comptes,
 * par mois, au format de « Imputations Dépenses » (lignes 76 à 80).
 */
export default function RetenuesSrot() {
  const contexte = useContexteRequetesSof();
  const { hasAnyRole } = useAuth();
  const [unite, setUnite] = useState<UniteMontant>("M");
  const [cellule, setCellule] = useState<{ compte: CompteEtatSrot; mois: number } | null>(null);
  const requete = useQuery(optionsEtatSrotRetenues(contexte));
  const etat = requete.data;
  const annee = etat?.annee ?? contexte.fin?.slice(0, 4);
  const courant = etat ? indexMoisPeriode(contexte.fin, Number(etat.annee)) : null;
  const styleMois = (i: number) => (i === courant ? { ...MONO, ...FOND_MOIS_PERIODE } : MONO);

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        title="Retenues et SROT"
        description={`Exercice ${annee ?? "…"} : retenues pension (410) et assurance maladie (420) reportées dans la SROT.`}
        actions={
          <div className="flex flex-wrap items-end gap-3">
            <SofUniteSeg value={unite} onChange={setUnite} />
            <ExportExcel
              titre="Retenues pension et CNAMGS"
              fichier={`Retenues-pension-CNAMGS-${annee ?? ""}`}
              note="Montants en FCFA. Mouvements : tous ceux lus dans l’exercice, avec leur statut."
              feuilles={
                etat
                  ? [
                      { id: "srot", libelle: "Retenues et SROT", lignes: () => feuilleRetenuesSrot(etat) },
                      {
                        id: "mouvements",
                        libelle: "Mouvements",
                        cle: clesRetenues.de(contexte, "mouvements"),
                        charger: async (max, signal) =>
                          feuilleMouvementsRetenues(
                            await toutesLesLignes((page, par_page) => listerMouvementsRetenues(contexte, { page, par_page }, signal), max),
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
        <>
          {!requete.data.execution ? (
            <p className="m-0 rounded-lg border border-[#fde68a] bg-[#fffbeb] px-4 py-2.5 text-[12.5px] text-[#92400e]">
              La source n’a pas encore été lue pour cet exercice : seuls les ajustements comptent. Lisez-la depuis{" "}
              <Link className="font-semibold underline" to={TRAITEMENT}>
                Traitement du mois
              </Link>
              .
            </p>
          ) : null}
          <Section titre={`Retenues ${requete.data.annee}`} sousTitre={`Montants en ${libelleUniteCourt(unite)}. Cliquez un montant pour voir ses mouvements et son ajustement.`}>
            <div className="overflow-x-auto">
              <table className={cn(TABLE, "min-w-[1500px] text-[12px]")}>
                <thead>
                  <tr className={ENTETE}>
                    <th className={cn(TH, FIGEE, "z-[2] text-left")}>Ligne SROT et comptes</th>
                    {MOIS.map((m, i) => (
                      <th key={m} className={cn(TH, "text-right", i === courant && TH_MOIS_PERIODE)} title={i < (requete.data.execution?.mois_cloture ?? 0) ? "Mois clôturé" : undefined}>
                        {i < (requete.data.execution?.mois_cloture ?? 0) ? <Lock size={11} className="mr-1 inline" aria-label="Clôturé" /> : null}
                        {m}
                      </th>
                    ))}
                    <th className={cn(TH, "text-right")}>Total</th>
                  </tr>
                </thead>
                <tbody>
                  {requete.data.lignes.map((l) => (
                    <Fragment key={l.code}>
                      <tr className="font-semibold [&>td]:bg-[#f1f5f9]">
                        <td className={cn(TD, FIGEE)}>
                          <span className="mr-2 text-[#1e6650]" style={MONO}>
                            {l.code}
                          </span>
                          {l.libelle}
                        </td>
                        {l.mois.map((m, i) => (
                          <td key={MOIS[i]} className={cn(TD, "text-right whitespace-nowrap")} style={styleMois(i)}>
                            {afficher(m, unite)}
                          </td>
                        ))}
                        <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                          {afficher(l.total, unite)}
                        </td>
                      </tr>
                      {l.comptes.map((c) => (
                        <tr key={c.compte} className={LIGNE_SURVOL}>
                          <td className={cn(TD, FIGEE, "pl-8 text-[#475569]")}>
                            {c.libelle_ligne} <span style={MONO}>({c.compte})</span>
                          </td>
                          {c.mois.map((m, i) => (
                            <td key={MOIS[i]} className={cn(TD, "p-0 text-right whitespace-nowrap")} style={styleMois(i)}>
                              {nul(m) ? (
                                <span className="px-2 text-[#94a3b8]">-</span>
                              ) : (
                                <button
                                  type="button"
                                  aria-label={`${c.compte} ${MOIS[i]}`}
                                  className={cn("w-full px-2 py-1.5 text-right hover:bg-[#e3f1ea]", !nul(c.ajustements[i]) && "text-[#3730a3]")}
                                  title={nul(c.ajustements[i]) ? undefined : "Comprend un ajustement"}
                                  onClick={() => setCellule({ compte: c, mois: i + 1 })}
                                >
                                  {afficher(m, unite)}
                                </button>
                              )}
                            </td>
                          ))}
                          <td className={cn(TD, "text-right font-semibold whitespace-nowrap")} style={MONO}>
                            {afficher(c.total, unite)}
                          </td>
                        </tr>
                      ))}
                    </Fragment>
                  ))}
                  <tr className={LIGNE_TOTAL}>
                    <td className={cn(TD, FIGEE)}>Total des retenues</td>
                    {requete.data.total.mois.map((m, i) => (
                      <td key={MOIS[i]} className={cn(TD, "text-right whitespace-nowrap")} style={styleMois(i)}>
                        {afficher(m, unite)}
                      </td>
                    ))}
                    <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                      {afficher(requete.data.total.total, unite)}
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
            <p className="m-0 border-t border-[#e2e8f0] px-4 py-2 text-[12px] text-[#64748b]">
              <span className="font-semibold text-[#3730a3]">En bleu</span> : le montant comprend un ajustement.
            </p>
          </Section>
        </>
      )}

      {cellule ? (
        <Dialog open onOpenChange={(o) => (o ? undefined : setCellule(null))}>
          <DialogContent className="flex max-h-[calc(100dvh-2rem)] w-full max-w-[calc(100%-2rem)] flex-col gap-0 overflow-hidden p-0 sm:max-w-[min(1180px,calc(100vw-2rem))]">
            <div className={DIALOG_CORPS}>
              <DialogHeader>
                <DialogTitle>
                  {cellule.compte.libelle_ligne} ({cellule.compte.compte})
                </DialogTitle>
                <DialogDescription>
                  {MOIS[cellule.mois - 1]} {annee} : mouvements retenus {afficher(String(Number(cellule.compte.mois[cellule.mois - 1]) - Number(cellule.compte.ajustements[cellule.mois - 1])), unite)}
                  {nul(cellule.compte.ajustements[cellule.mois - 1]) ? "" : `, ajustement ${afficher(cellule.compte.ajustements[cellule.mois - 1], unite)}`}.
                </DialogDescription>
              </DialogHeader>
              <ListeMouvementsRetenues
                contexte={contexte}
                unite={unite}
                modifiable={hasAnyRole(["CHEF_SOF"])}
                fixes={{ compte: cellule.compte.compte, mois: cellule.mois }}
              />
              {nul(cellule.compte.ajustements[cellule.mois - 1]) ? null : (
                <ListeAjustementsRetenues
                  contexte={contexte}
                  unite={unite}
                  modifiable={hasAnyRole(["CHEF_SOF"])}
                  fixes={{ compte: cellule.compte.compte, mois: cellule.mois }}
                />
              )}
            </div>
            <DialogFooter className={DIALOG_PIED}>
              <button type="button" className={BOUTON} onClick={() => setCellule(null)}>
                Fermer
              </button>
            </DialogFooter>
          </DialogContent>
        </Dialog>
      ) : null}
    </div>
  );
}
