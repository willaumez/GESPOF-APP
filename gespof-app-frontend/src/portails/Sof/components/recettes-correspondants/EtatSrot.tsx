import { useState } from "react";
import { Link } from "react-router-dom";
import { useQuery } from "@tanstack/react-query";
import { Lock } from "lucide-react";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/shared/components/ui/dialog";
import { useAuth } from "@/shared/hooks/use-auth";
import { cn } from "@/shared/lib/utils";
import { ExportExcel, type FeuilleExport } from "@/portails/Sof/components/export/ExportExcel";
import { toutesLesLignes } from "@/portails/Sof/lib/export-recettes";
import { feuilleComptesCorrespondants, feuilleSrotCorrespondants } from "@/portails/Sof/lib/export-correspondants";
import { libelleUniteCourt, type UniteMontant } from "@/portails/Sof/lib/unite-montant";
import type { ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";
import {
  clesCorrespondants,
  listerMontantsCorrespondants,
  optionsEtatSrotCorrespondants,
  type EtatSrotCorrespondants,
  type FiltresMontants,
  type SensCompte,
} from "@/portails/Sof/api/recettes/traitement-correspondants";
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
import { AvisSource } from "./AvisSource";
import { ListeMontantsCorrespondants } from "./MontantsCorrespondants";
import { MOIS, SENS, TRAITEMENT, afficher, libelleSens } from "./commun";

/** Première colonne figée, à la largeur de son contenu : l'espace libre va aux mois. */
const FIGEE = "sticky left-0 z-[1] w-px whitespace-nowrap";

interface Cellule {
  titre: string;
  mois: number;
  filtres: FiltresMontants;
}

/** État SROT d'un sens : lignes de la nomenclature par mois, puis ce qui reste hors SROT, avec son motif. */
export function EtatSrotSens({ contexte, sens, unite }: { contexte: ContexteRequetesSof; sens: SensCompte; unite: UniteMontant }) {
  const { hasAnyRole } = useAuth();
  const requete = useQuery(optionsEtatSrotCorrespondants(contexte));
  const [cellule, setCellule] = useState<Cellule | null>(null);

  if (requete.isPending) return <Chargement />;
  if (requete.isError) return <Vide>{messageErreur(requete.error)}</Vide>;
  const { execution, annee } = requete.data;
  const etat = requete.data.etats.find((e) => e.sens === sens);
  if (!execution || !etat) {
    return (
      <Vide>
        Aucune extraction pour {annee}. Elle se lance depuis{" "}
        <Link className="font-semibold text-[#1e6650] underline" to={TRAITEMENT}>
          Traitement du mois
        </Link>
        .
      </Vide>
    );
  }

  const courant = indexMoisPeriode(contexte.fin, annee);
  const styleMois = (i: number) => (i === courant ? { ...MONO, ...FOND_MOIS_PERIODE } : MONO);
  const entete = (premiere: string) => (
    <thead>
      <tr className={ENTETE}>
        <th className={cn(TH, FIGEE, "z-[2] text-left")}>{premiere}</th>
        {MOIS.map((m, i) => (
          <th key={m} className={cn(TH, "text-right", i === courant && TH_MOIS_PERIODE)} title={i < execution.mois_cloture ? "Mois clôturé" : undefined}>
            {i < execution.mois_cloture ? <Lock size={11} className="mr-1 inline" aria-label="Clôturé" /> : null}
            {m}
          </th>
        ))}
        <th className={cn(TH, "text-right")}>Total</th>
      </tr>
    </thead>
  );
  const total = (montant: string) => (
    <td className={cn(TD, "text-right font-semibold whitespace-nowrap")} style={MONO}>
      {afficher(montant, unite)}
    </td>
  );
  const cellules = (montants: string[], titre: string, filtres: FiltresMontants) =>
    montants.map((m, i) => (
      <td key={MOIS[i]} className={cn(TD, "p-0 text-right whitespace-nowrap")} style={styleMois(i)}>
        {nul(m) ? (
          <span className="px-2 text-[#94a3b8]">-</span>
        ) : (
          <button
            type="button"
            aria-label={`${titre}, ${MOIS[i]}`}
            className="w-full px-2 py-1.5 text-right hover:bg-[#e3f1ea]"
            onClick={() => setCellule({ titre, mois: i + 1, filtres: { ...filtres, sens, mois: i + 1 } })}
          >
            {afficher(m, unite)}
          </button>
        )}
      </td>
    ));

  return (
    <div className="flex flex-col gap-[18px]">
      <AvisSource execution={execution} />
      <Section
        titre={`${libelleSens(sens)} des correspondants ${annee}`}
        sousTitre={`Montants en ${libelleUniteCourt(unite)}, reportés dans la SROT. Cliquez un montant pour voir ses comptes.`}
      >
        <div className="overflow-x-auto">
          <table className={cn(TABLE, "min-w-[1500px] text-[12px]")}>
            {entete("Ligne SROT")}
            <tbody>
              {etat.lignes.map((l) => (
                <tr key={l.code} className={LIGNE_SURVOL}>
                  <td className={cn(TD, FIGEE)}>
                    <span className="mr-2 font-semibold text-[#1e6650]" style={MONO}>
                      {l.code}
                    </span>
                    {l.libelle}
                  </td>
                  {cellules(l.mois, `${l.code} · ${l.libelle}`, { statut: "RETENU", ligne_srot: l.code })}
                  {total(l.total)}
                </tr>
              ))}
              <tr className={LIGNE_TOTAL}>
                <td className={cn(TD, FIGEE)}>Total reporté dans la SROT</td>
                {etat.total.mois.map((m, i) => (
                  <td key={MOIS[i]} className={cn(TD, "text-right whitespace-nowrap")} style={styleMois(i)}>
                    {afficher(m, unite)}
                  </td>
                ))}
                {total(etat.total.total)}
              </tr>
            </tbody>
          </table>
        </div>
      </Section>

      <Section titre="Hors SROT" sousTitre="Catégories suivies mais non reportées, avec leur motif. Elles ne sont dans aucun total ci-dessus.">
        {etat.hors_srot.length === 0 ? (
          <p className="m-0 px-4 py-8 text-center text-[13px] text-[#64748b]">Aucun montant hors SROT.</p>
        ) : (
          <div className="overflow-x-auto">
            <table className={cn(TABLE, "min-w-[1500px] text-[12px]")}>
              {entete("Catégorie et motif")}
              <tbody>
                {etat.hors_srot.map((h) => (
                  <tr key={`${h.categorie}|${h.motif}`} className={LIGNE_SURVOL}>
                    <td className={cn(TD, FIGEE)}>
                      {h.categorie ?? "Sans catégorie"}
                      <span className="block text-[11.5px] text-[#64748b]">{h.motif ?? "Sans motif"}</span>
                    </td>
                    {cellules(h.mois, `Hors SROT · ${h.categorie ?? "Sans catégorie"}`, {
                      statut: "HORS_SROT",
                      categorie: h.categorie ?? undefined,
                    })}
                    {total(h.total)}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </Section>

      {cellule ? (
        <Dialog open onOpenChange={(o) => (o ? undefined : setCellule(null))}>
          <DialogContent className="flex max-h-[calc(100dvh-2rem)] w-full max-w-[calc(100%-2rem)] flex-col gap-0 overflow-hidden p-0 sm:max-w-[min(1180px,calc(100vw-2rem))]">
            <div className={DIALOG_CORPS}>
              <DialogHeader>
                <DialogTitle>{cellule.titre}</DialogTitle>
                <DialogDescription>
                  {libelleSens(sens)}, {MOIS[cellule.mois - 1]?.toLowerCase()} {annee}. Cliquez un compte pour voir ses opérations.
                </DialogDescription>
              </DialogHeader>
              <ListeMontantsCorrespondants contexte={contexte} unite={unite} modifiable={hasAnyRole(["CHEF_SOF"])} fixes={cellule.filtres} />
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

/** Export Excel : par sens, une ligne par compte, puis les lignes SROT. */
export function ExportCorrespondants({ contexte, sens }: { contexte: ContexteRequetesSof; sens?: SensCompte }) {
  const { data } = useQuery(optionsEtatSrotCorrespondants(contexte));
  const choisis = SENS.filter((s) => sens === undefined || s.valeur === sens);
  return (
    <ExportExcel
      titre={sens ? `${libelleSens(sens)} des correspondants` : "Correspondants"}
      fichier={`Correspondants-${sens ? `${libelleSens(sens).normalize("NFD").replace(/\p{Diacritic}/gu, "")}-` : ""}${data?.annee ?? ""}`}
      note="Montants en FCFA. Comptes : tous les comptes extraits ; la colonne Code porte la ligne SROT, ou la raison pour laquelle le compte n’est pas reporté."
      feuilles={data?.execution ? choisis.flatMap((s) => feuilles(contexte, data, s)) : []}
    />
  );
}

function feuilles(contexte: ContexteRequetesSof, etat: EtatSrotCorrespondants, s: (typeof SENS)[number]): FeuilleExport[] {
  const etatSens = etat.etats.find((e) => e.sens === s.valeur);
  return [
    {
      id: `comptes-${s.valeur}`,
      libelle: s.libelle,
      cle: clesCorrespondants.de(contexte, "montants"),
      charger: async (max, signal) =>
        feuilleComptesCorrespondants(
          await toutesLesLignes(
            (page, par_page) => listerMontantsCorrespondants(contexte, { sens: s.valeur, tri: "compte", ordre: "asc", page, par_page }, signal),
            max,
          ),
        ),
    },
    ...(etatSens ? [{ id: `srot-${s.valeur}`, libelle: `SROT ${s.libelle.toLowerCase()}`, lignes: () => feuilleSrotCorrespondants(etatSens) }] : []),
  ];
}
