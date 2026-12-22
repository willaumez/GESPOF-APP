import { Fragment, useState } from "react";
import { Link } from "react-router-dom";
import { useQuery } from "@tanstack/react-query";
import { AlertTriangle, Lock } from "lucide-react";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { ExportExcel } from "@/portails/Sof/components/export/ExportExcel";
import { toutesLesLignes } from "@/portails/Sof/lib/export-recettes";
import { SofUniteSeg } from "@/portails/Sof/components/SofUniteSeg";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/shared/components/ui/dialog";
import { useContexteRequetesSof } from "@/portails/Sof/hooks/useContexteRequetesSof";
import { useAuth } from "@/shared/hooks/use-auth";
import { cn } from "@/shared/lib/utils";
import { formaterSelonUnite, libelleUniteCourt, type UniteMontant } from "@/portails/Sof/lib/unite-montant";
import { feuilleMandatsTva, feuilleTcdTva } from "@/portails/Sof/lib/export-remboursements-tva";
import { clesTva, listerMandatsTva, optionsEtatSrotTva, type EtatSrotTva, type LigneSrotTva } from "@/portails/Sof/api/recettes/traitement-tva";
import { ListeMandatsTva } from "@/portails/Sof/components/recettes-tva/MandatsTva";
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

const FIGEE = "sticky left-0 z-[1]";
const TRAITEMENT = "/sof/recettes/tva/traitement";

interface Cellule {
  ligne: LigneSrotTva;
  mois: number;
  petrole?: "oui" | "non";
}

/** Recettes › TVA › Remboursements et SROT : montants reportés par mois, et TVA nette. */
export default function RemboursementsTva() {
  const contexte = useContexteRequetesSof();
  const { hasAnyRole } = useAuth();
  const [unite, setUnite] = useState<UniteMontant>("M");
  const [cellule, setCellule] = useState<Cellule | null>(null);
  const etat = useQuery(optionsEtatSrotTva(contexte));

  const donnees = etat.data?.execution ? etat.data : null;

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        title="Remboursements et SROT"
        description={`Exercice ${etat.data?.annee ?? "…"} : remboursements de TVA reportés dans la SROT, et TVA nette.`}
        actions={
          <div className="flex flex-wrap items-end gap-3">
            <SofUniteSeg value={unite} onChange={setUnite} />
            <ExportExcel
              titre="Remboursements de TVA"
              fichier={`Remboursements-TVA-${donnees?.annee ?? ""}`}
              note="Montants en FCFA. Mandats : tous les mandats retenus de l’exercice."
              feuilles={
                donnees
                  ? [
                      { id: "tcd", libelle: "TCD TVA DC", largeurs: [8, 8, 18], lignes: () => feuilleTcdTva(donnees) },
                      {
                        id: "mandats",
                        libelle: "Mandats",
                        largeurs: [8, 8, 12, 14, 12, 12, 8, 12, 12, 34, 16, 16, 12, 12],
                        cle: clesTva.de(contexte, "mandats"),
                        charger: async (max, signal) =>
                          feuilleMandatsTva(
                            await toutesLesLignes(
                              (page, par_page) => listerMandatsTva(contexte, { statut: "RETENU", page, par_page }, signal),
                              max,
                            ),
                          ),
                      },
                    ]
                  : []
              }
            />
          </div>
        }
      />
      {etat.isPending ? (
        <Chargement />
      ) : etat.isError ? (
        <Vide>{messageErreur(etat.error)}</Vide>
      ) : !donnees ? (
        <Vide>
          {etat.data.message} L’extraction se lance depuis{" "}
          <Link className="font-semibold text-[#1e6650] underline" to={TRAITEMENT}>
            Traitement du mois
          </Link>
          .
        </Vide>
      ) : (
        <>
          <TableauRemboursements etat={donnees} unite={unite} courant={indexMoisPeriode(contexte.fin, donnees.annee)} onCellule={setCellule} />
          <TvaNette etat={donnees} unite={unite} courant={indexMoisPeriode(contexte.fin, donnees.annee)} />
        </>
      )}

      {cellule && donnees ? (
        <Dialog open onOpenChange={(o) => (o ? undefined : setCellule(null))}>
          <DialogContent className="flex max-h-[calc(100dvh-2rem)] w-full max-w-[calc(100%-2rem)] flex-col gap-0 overflow-hidden p-0 sm:max-w-[min(1180px,calc(100vw-2rem))]">
            <div className={DIALOG_CORPS}>
              <DialogHeader>
                <DialogTitle>
                  {cellule.ligne.code} · {cellule.ligne.libelle}
                </DialogTitle>
                <DialogDescription>
                  {donnees.mois[cellule.mois - 1]} {donnees.annee}
                  {cellule.petrole ? `, ${cellule.petrole === "oui" ? "pétrole" : "hors pétrole"}` : ""}
                </DialogDescription>
              </DialogHeader>
              <ListeMandatsTva
                contexte={contexte}
                unite={unite}
                modifiable={hasAnyRole(["CHEF_SOF"])}
                fixes={{ statut: "RETENU", ligne_srot: cellule.ligne.code, mois: cellule.mois, petrole: cellule.petrole }}
              />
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

function EnteteMois({ etat, titre, courant }: { etat: EtatSrotTva; titre: string; courant: number | null }) {
  const cloture = etat.execution?.mois_cloture ?? 0;
  return (
    <thead>
      <tr className={ENTETE}>
        <th className={cn(TH, FIGEE, "z-[2] min-w-[260px] text-left")}>{titre}</th>
        {etat.mois.map((m, i) => (
          <th key={m} className={cn(TH, "text-right", i === courant && TH_MOIS_PERIODE)} title={i < cloture ? "Mois clôturé" : undefined}>
            {i < cloture ? <Lock size={11} className="mr-1 inline" aria-label="Clôturé" /> : null}
            {m}
          </th>
        ))}
        <th className={cn(TH, "text-right")}>Total</th>
      </tr>
    </thead>
  );
}

/** Deux décimales au plus ; tiret pour un mois sans montant. */
const afficher = (montant: string, unite: UniteMontant) => (nul(montant) ? "-" : formaterSelonUnite(montant, unite));
const somme = (montants: string[]) => montants.reduce((s, m) => s + Number(m), 0).toFixed(2);
const styleMois = (i: number, courant: number | null) => (i === courant ? { ...MONO, ...FOND_MOIS_PERIODE } : MONO);

function TableauRemboursements({
  etat,
  unite,
  courant,
  onCellule,
}: {
  etat: EtatSrotTva;
  unite: UniteMontant;
  courant: number | null;
  onCellule: (c: Cellule) => void;
}) {
  const rangee = (ligne: LigneSrotTva, montants: string[], petrole?: "oui" | "non") =>
    montants.map((m, i) => (
      <td key={etat.mois[i]} className={cn(TD, "p-0 text-right whitespace-nowrap")} style={styleMois(i, courant)}>
        {nul(m) ? (
          <span className="px-2 text-[#94a3b8]">-</span>
        ) : (
          <button
            type="button"
            aria-label={`${ligne.code} ${etat.mois[i]}${petrole ? (petrole === "oui" ? " pétrole" : " hors pétrole") : ""}`}
            className="w-full px-2 py-1.5 text-right hover:bg-[#e3f1ea]"
            onClick={() => onCellule({ ligne, mois: i + 1, petrole })}
          >
            {afficher(m, unite)}
          </button>
        )}
      </td>
    ));
  const total = (m: string) => (
    <td className={cn(TD, "text-right font-semibold whitespace-nowrap")} style={MONO}>
      {afficher(m, unite)}
    </td>
  );

  return (
    <Section titre={`Remboursements ${etat.annee}`} sousTitre={`Montants en ${libelleUniteCourt(unite)}. Cliquez un montant pour voir ses mandats.`}>
      <div className="overflow-x-auto">
        <table className={cn(TABLE, "min-w-[1500px] text-[12px]")}>
          <EnteteMois etat={etat} titre="Ligne SROT" courant={courant} />
          <tbody>
            {etat.lignes.map((l) => (
              <Fragment key={l.code}>
                <tr className="font-semibold [&>td]:bg-[#f1f5f9]">
                  <td className={cn(TD, FIGEE)}>
                    <span className="mr-2 text-[#1e6650]" style={MONO}>
                      {l.code}
                    </span>
                    {l.libelle}
                  </td>
                  {rangee(l, l.total)}
                  {total(l.cumul)}
                </tr>
                {(["oui", "non"] as const).map((petrole) => {
                  const montants = petrole === "oui" ? l.petrole : l.hors_petrole;
                  return (
                    <tr key={petrole} className={LIGNE_SURVOL}>
                      <td className={cn(TD, FIGEE, "pl-8 text-[#475569]")}>{petrole === "oui" ? "Pétrole" : "Hors pétrole"}</td>
                      {rangee(l, montants, petrole)}
                      {total(somme(montants))}
                    </tr>
                  );
                })}
              </Fragment>
            ))}
            <tr className={LIGNE_TOTAL}>
              <td className={cn(TD, FIGEE)}>Total des remboursements</td>
              {etat.total.montants.map((m, i) => (
                <td key={etat.mois[i]} className={cn(TD, "text-right whitespace-nowrap")} style={styleMois(i, courant)}>
                  {afficher(m, unite)}
                </td>
              ))}
              {total(etat.total.cumul)}
            </tr>
          </tbody>
        </table>
      </div>
    </Section>
  );
}

function TvaNette({ etat, unite, courant }: { etat: EtatSrotTva; unite: UniteMontant; courant: number | null }) {
  const nette = etat.tva_nette;
  if (!nette) return <Vide>La nomenclature SROT n’a pas de ligne T.V.A. qui retranche ces remboursements.</Vide>;
  const sansBrute = nette.mois_sans_brute.length === 12 ? ["toute l’année"] : nette.mois_sans_brute.map((m) => etat.mois[m - 1]?.toLowerCase());
  return (
    <Section titre="TVA nette" sousTitre="Ligne T.V.A. de la SROT : TVA brute et précomptée de la chaîne fiscale, moins les remboursements.">
      {sansBrute.length > 0 ? (
        <p role="alert" className="m-0 flex items-start gap-2 border-b border-[#fde68a] bg-[#fffbeb] px-4 py-2.5 text-[12.5px] text-[#92400e]">
          <AlertTriangle size={15} className="mt-0.5 flex-none" />
          <span>
            Pas de TVA brute pour {sansBrute.join(", ")} : la TVA nette de ces mois n’est pas significative. Faites d’abord{" "}
            <Link className="font-semibold underline" to="/sof/recettes/fiscales/traitement">
              Recettes fiscales › Traitement du mois
            </Link>
            .
          </span>
        </p>
      ) : null}
      <div className="overflow-x-auto">
        <table className={cn(TABLE, "min-w-[1500px] text-[12px]")}>
          <EnteteMois etat={etat} titre="Composante" courant={courant} />
          <tbody>
            {nette.composantes.map((c) => (
              <tr key={c.code} className={LIGNE_SURVOL}>
                <td className={cn(TD, FIGEE)}>
                  <span className="mr-2 font-semibold text-[#1e6650]" style={MONO}>
                    {c.signe > 0 ? "+" : "−"} {c.code}
                  </span>
                  {c.libelle}
                </td>
                {c.montants.map((m, i) => (
                  <td key={etat.mois[i]} className={cn(TD, "text-right whitespace-nowrap")} style={styleMois(i, courant)}>
                    {afficher(m, unite)}
                  </td>
                ))}
                <td className={cn(TD, "text-right font-semibold whitespace-nowrap")} style={MONO}>
                  {afficher(c.cumul, unite)}
                </td>
              </tr>
            ))}
            <tr className={LIGNE_TOTAL}>
              <td className={cn(TD, FIGEE)}>TVA nette</td>
              {nette.montants.map((m, i) => (
                <td
                  key={etat.mois[i]}
                  className={cn(TD, "text-right whitespace-nowrap", nette.mois_sans_brute.includes(i + 1) && "text-[#b45309]")}
                  style={styleMois(i, courant)}
                >
                  {afficher(m, unite)}
                </td>
              ))}
              <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                {afficher(nette.cumul, unite)}
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </Section>
  );
}
