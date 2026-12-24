import { Fragment, useState, type ReactNode } from "react";
import { Link } from "react-router-dom";
import { useQuery } from "@tanstack/react-query";
import { Lock } from "lucide-react";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { SofUniteSeg } from "@/portails/Sof/components/SofUniteSeg";
import { ExportExcel } from "@/portails/Sof/components/export/ExportExcel";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/shared/components/ui/dialog";
import { useContexteRequetesSof } from "@/portails/Sof/hooks/useContexteRequetesSof";
import { cn } from "@/shared/lib/utils";
import { toutesLesLignes } from "@/portails/Sof/lib/export-recettes";
import { feuilleAvancesSrot, feuilleLignesAvances } from "@/portails/Sof/lib/export-avances";
import { libelleUniteCourt, UNITE_MONTANT_DEFAUT, type UniteMontant } from "@/portails/Sof/lib/unite-montant";
import { clesAvances, listerLignesAvances, optionsDetailCelluleAvances, optionsEtatSrotAvances, type ExerciceAvanceBudget } from "@/portails/Sof/api/depenses/traitement-avances";
import type { ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";
import { MOIS, TRAITEMENT, afficher, nomMois } from "@/portails/Sof/components/depenses-avances/commun";
import { TableAvances } from "@/portails/Sof/components/depenses-avances/TableAvances";
import { Chargement, Pagination, Section, Vide } from "@/portails/Sof/components/traitement-recettes/elements";
import { DIALOG_CORPS, ENTETE, LIGNE_SURVOL, LIGNE_TOTAL, MONO, TABLE, TD, TH, messageErreur } from "@/portails/Sof/components/traitement-recettes/styles";

const FIGEE = "sticky left-0 z-[1] w-px whitespace-nowrap";
const BLOC = "font-semibold [&>td]:bg-[#eef2f6]";
const GRISEE = "italic [&>td]:bg-[#fafafa] [&>td]:text-[#94a3b8]";

type Cellule = { mois: number; code?: string; exercice?: ExerciceAvanceBudget; motif?: string; libelle: string };

/**
 * Dépenses › Avances au budget › Avances et SROT : part des avances par ligne SROT et par mois de
 * l'exercice (feuille « Avances au Budget » du RD Model), en deux blocs (avances antérieures, de
 * l'exercice), puis le hors SROT par motif, grisé.
 */
export default function AvancesSrot() {
  const contexte = useContexteRequetesSof();
  const [unite, setUnite] = useState<UniteMontant>(UNITE_MONTANT_DEFAUT);
  const [cellule, setCellule] = useState<Cellule | null>(null);
  const requete = useQuery(optionsEtatSrotAvances(contexte));
  const etat = requete.data;
  const annee = etat?.exercice ?? contexte.fin?.slice(0, 4);
  const clos = etat?.mois_cloture ?? 0;
  const moisPeriode = Number(contexte.fin?.slice(5, 7) ?? 0);

  const cellules = (valeurs: string[], cible: Omit<Cellule, "mois"> | null) =>
    valeurs.map((m, i) => (
      <td key={MOIS[i]} className={cn(TD, cible ? "p-0" : "", "text-right whitespace-nowrap")} style={MONO}>
        {cible && Number(m) !== 0 ? (
          <button type="button" aria-label={`${cible.libelle} ${MOIS[i]}`} className="w-full px-2 py-1.5 text-right hover:bg-[#e3f1ea]" onClick={() => setCellule({ ...cible, mois: i + 1 })}>
            {afficher(m, unite)}
          </button>
        ) : (
          <span className={cible ? "px-2 text-[#cbd5e1]" : ""}>{afficher(m, unite)}</span>
        )}
      </td>
    ));
  const total = (t: string) => (
    <td className={cn(TD, "text-right font-semibold whitespace-nowrap")} style={MONO}>
      {afficher(t, unite)}
    </td>
  );
  const libelle = (contenu: ReactNode, retrait = false) => <td className={cn(TD, FIGEE, retrait && "pl-8")}>{contenu}</td>;
  const code = (c: string) => (
    <td className={cn(TD, "whitespace-nowrap text-[#1e6650]")} style={MONO}>
      {c}
    </td>
  );

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        title="Avances et SROT"
        description={`Exercice ${annee ?? "…"} : part des avances au budget. La ligne SROT peut recevoir d’autres sources (règlements, dépenses manuelles, correspondants).`}
        actions={
          <div className="flex flex-wrap items-end gap-3">
            <SofUniteSeg value={unite} onChange={setUnite} />
            <ExportExcel
              titre="Avances au budget"
              fichier={`Avances-Budget-${annee ?? ""}`}
              note={`Montants en FCFA. Règlements : ceux de ${nomMois(moisPeriode)}.`}
              feuilles={
                etat
                  ? [
                      { id: "srot", libelle: "Avances au Budget", lignes: () => feuilleAvancesSrot(etat) },
                      {
                        id: "reglements",
                        libelle: "Règlements du mois",
                        cle: clesAvances.de(contexte, "lignes", { export: true }),
                        charger: async (max, signal) =>
                          feuilleLignesAvances(
                            await toutesLesLignes(async (page, par_page) => {
                              const r = await listerLignesAvances(contexte, { page, par_page }, signal);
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
      ) : requete.isError || !etat ? (
        <Vide>{messageErreur(requete.error)}</Vide>
      ) : (
        <Section titre={`Part des avances au budget par ligne SROT · ${etat.exercice}`} sousTitre={`Montants en ${libelleUniteCourt(unite)}. Cliquez un montant pour voir les règlements de la cellule.`}>
          <div className="overflow-x-auto">
            <table className={cn(TABLE, "min-w-[1500px] text-[12px]")}>
              <thead>
                <tr className={ENTETE}>
                  <th className={cn(TH, FIGEE, "z-[2] text-left")}>Ligne SROT</th>
                  <th className={cn(TH, "text-left")}>Code</th>
                  {MOIS.map((m, i) => (
                    <th key={m} className={cn(TH, "text-right")} title={i < clos ? "Mois clôturé" : undefined}>
                      {i < clos ? <Lock size={11} className="mr-1 inline" aria-label="Clôturé" /> : null}
                      {m}
                    </th>
                  ))}
                  <th className={cn(TH, "text-right")}>Total</th>
                </tr>
              </thead>
              <tbody>
                {etat.blocs.map((b) => (
                  <Fragment key={b.exercice.code}>
                    <tr className={BLOC} data-testid={`bloc-${b.exercice.code}`}>
                      {libelle(b.titre)}
                      {code("")}
                      {cellules(b.mois, null)}
                      {total(b.total)}
                    </tr>
                    {b.lignes.length === 0 ? (
                      <tr>
                        <td className={cn(TD, FIGEE, "pl-8 text-[#94a3b8] italic")} colSpan={15}>
                          Aucune ligne en {etat.exercice}.
                        </td>
                      </tr>
                    ) : (
                      b.lignes.map((l) => (
                        <tr key={l.code} className={LIGNE_SURVOL} data-testid={`ligne-${l.code}`}>
                          {libelle(l.libelle, true)}
                          {code(l.code)}
                          {cellules(l.mois, { code: l.code, exercice: b.exercice.code, libelle: `${l.code} · ${l.libelle}` })}
                          {total(l.total)}
                        </tr>
                      ))
                    )}
                  </Fragment>
                ))}
                <tr className={LIGNE_TOTAL}>
                  {libelle("Retenu en SROT")}
                  {code("")}
                  {cellules(etat.total.mois, null)}
                  {total(etat.total.total)}
                </tr>
                {Number(etat.a_classer.total) !== 0 ? (
                  <tr className="[&>td]:bg-[#fffbeb] [&>td]:text-[#92400e]" data-testid="a-classer">
                    {libelle("À classer (nature à 2 chiffres hors référentiel, hors report)")}
                    {code("—")}
                    {cellules(etat.a_classer.mois, null)}
                    {total(etat.a_classer.total)}
                  </tr>
                ) : null}
                {etat.hors_srot.map((h) => (
                  <tr key={h.motif} className={GRISEE} data-testid="hors-srot" title={h.explication ?? undefined}>
                    {libelle(`Hors SROT · ${h.motif || "sans motif"}`)}
                    {code("—")}
                    {cellules(h.mois, { motif: h.motif, libelle: `Hors SROT · ${h.motif}` })}
                    {total(h.total)}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {etat.mois_calcules.length === 0 ? (
            <p className="m-0 border-t border-[#e2e8f0] px-4 py-2 text-[12px] text-[#64748b]">
              Aucun mois calculé pour l’exercice. Le calcul se lance dans{" "}
              <Link className="font-semibold text-[#1e6650] underline" to={TRAITEMENT}>
                Traitement du mois
              </Link>
              .
            </p>
          ) : null}
        </Section>
      )}

      {cellule ? <DialogCellule contexte={contexte} cellule={cellule} unite={unite} annee={annee} onFermer={() => setCellule(null)} /> : null}
    </div>
  );
}

function DialogCellule({
  contexte,
  cellule,
  unite,
  annee,
  onFermer,
}: {
  contexte: ContexteRequetesSof;
  cellule: Cellule;
  unite: UniteMontant;
  annee: number | string | undefined;
  onFermer: () => void;
}) {
  const [page, setPage] = useState(1);
  const [parPage, setParPage] = useState(25);
  const detail = useQuery(optionsDetailCelluleAvances(contexte, { mois: cellule.mois, code: cellule.code, exercice: cellule.exercice, motif: cellule.motif, page, par_page: parPage }));
  const d = detail.data;

  return (
    <Dialog open onOpenChange={(o) => (o ? undefined : onFermer())}>
      <DialogContent className="flex max-h-[calc(100dvh-2rem)] w-full max-w-[calc(100%-2rem)] flex-col gap-0 overflow-hidden p-0 sm:max-w-[min(1280px,calc(100vw-2rem))]">
        <div className={DIALOG_CORPS}>
          <DialogHeader>
            <DialogTitle>
              {cellule.libelle} · {nomMois(cellule.mois)} {annee}
            </DialogTitle>
            <DialogDescription>{d ? `${d.total.toLocaleString("fr-FR")} règlement(s) · ${afficher(d.montant, unite)}` : "Règlements de la cellule."}</DialogDescription>
          </DialogHeader>
          {detail.isPending ? (
            <Chargement compact />
          ) : detail.isError || !d ? (
            <Vide>{messageErreur(detail.error)}</Vide>
          ) : (
            <div className="rounded-lg border border-[#e2e8f0]">
              <TableAvances lignes={d.items} unite={unite} resultat={false} />
              <Pagination
                page={d.page}
                pages={d.pages}
                total={d.total}
                parPage={d.par_page}
                chargement={detail.isFetching}
                onPage={setPage}
                onParPage={(n) => {
                  setParPage(n);
                  setPage(1);
                }}
                libelle="règlement(s)"
              />
            </div>
          )}
        </div>
      </DialogContent>
    </Dialog>
  );
}
