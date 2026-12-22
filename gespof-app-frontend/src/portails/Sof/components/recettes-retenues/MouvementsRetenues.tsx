import { useCallback, useState } from "react";
import { useQuery } from "@tanstack/react-query";
import { Loader2, Undo2, XCircle } from "lucide-react";
import { toast } from "sonner";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/shared/components/ui/dialog";
import { cn } from "@/shared/lib/utils";
import { formaterSelonUnite, type UniteMontant } from "@/portails/Sof/lib/unite-montant";
import type { ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";
import {
  optionsMouvementsRetenues,
  useDeciderRetenues,
  type DecisionRetenues,
  type FiltresMouvements,
  type MouvementRetenue,
} from "@/portails/Sof/api/recettes/traitement-retenues";
import { Champ, Chargement, Liste, Pagination, Recherche, SaisieMotif, Vide } from "@/portails/Sof/components/traitement-recettes/elements";
import {
  BOUTON,
  BOUTON_VERT,
  DIALOG,
  DIALOG_CORPS,
  DIALOG_PIED,
  ENTETE,
  LIGNE_SURVOL,
  MONO,
  TABLE,
  TD,
  TH,
  dateFr,
  erreursChamps,
  messageErreur,
} from "@/portails/Sof/components/traitement-recettes/styles";
import { COULEURS_STATUT, MOIS } from "./commun";

function BadgeStatut({ m }: { m: MouvementRetenue }) {
  return (
    <span className={cn("inline-block rounded-full px-2 py-0.5 text-[11.5px] font-semibold whitespace-nowrap", COULEURS_STATUT[m.statut.code])}>
      {m.statut.libelle}
    </span>
  );
}

const montant = (valeur: string | null, unite: UniteMontant) =>
  valeur === null ? <span className="text-[#cbd5e1]">—</span> : formaterSelonUnite(valeur, unite);

/**
 * Mouvements des comptes de retenues : filtres, recherche, pagination serveur ; une ligne ouvre son
 * détail et la décision de l'écarter. Avec `fixes`, la liste est limitée à ces filtres.
 */
export function ListeMouvementsRetenues({
  contexte,
  unite,
  modifiable,
  filtresInitiaux = {},
  fixes,
}: {
  contexte: ContexteRequetesSof;
  unite: UniteMontant;
  modifiable: boolean;
  filtresInitiaux?: FiltresMouvements;
  fixes?: FiltresMouvements;
}) {
  const [filtres, setFiltres] = useState<FiltresMouvements>({ ...filtresInitiaux, page: 1, par_page: 25 });
  const [detail, setDetail] = useState<MouvementRetenue | null>(null);
  const requete = useQuery(optionsMouvementsRetenues(contexte, { ...filtres, ...fixes }));
  const changer = useCallback((f: FiltresMouvements) => setFiltres((a) => ({ ...a, ...f, page: 1 })), []);
  const rechercher = useCallback((q: string | undefined) => changer({ q }), [changer]);
  const options = requete.data?.options;

  return (
    <>
      <section className="min-w-0 overflow-hidden rounded-lg border border-[#e2e8f0] bg-white">
        <div className="flex flex-wrap items-end gap-x-3.5 gap-y-3 border-b border-[#e2e8f0] px-4 py-3">
          <Recherche valeur={filtres.q} onChange={rechercher} placeholder="Compte, pièce, libellé, montant…" />
          {fixes ? null : (
            <>
              <Liste libelle="Compte" valeur={filtres.compte} options={options?.comptes ?? []} onChange={(compte) => changer({ compte })} />
              <Liste libelle="Statut" valeur={filtres.statut} options={options?.statuts ?? []} onChange={(statut) => changer({ statut })} />
              <Liste
                libelle="Mois"
                valeur={filtres.mois ? String(filtres.mois) : undefined}
                options={MOIS.slice(0, Number(contexte.fin?.slice(5, 7) ?? 12)).map((m, i) => ({ valeur: String(i + 1), libelle: m }))}
                onChange={(mois) => changer({ mois: mois ? Number(mois) : undefined })}
              />
            </>
          )}
        </div>
        {requete.isPending ? (
          <Chargement compact />
        ) : requete.isError ? (
          <Vide>{messageErreur(requete.error)}</Vide>
        ) : (
          <>
            <div className={cn("overflow-x-auto", requete.isPlaceholderData && "opacity-60")}>
              <table className={cn(TABLE, "min-w-[900px]")}>
                <thead>
                  <tr className={ENTETE}>
                    <th className={cn(TH, "text-left")}>Date</th>
                    <th className={cn(TH, "text-left")}>Compte</th>
                    <th className={cn(TH, "text-left")}>Pièce</th>
                    <th className={cn(TH, "text-left")}>Libellé</th>
                    <th className={cn(TH, "text-right")}>Débit</th>
                    <th className={cn(TH, "text-right")}>Crédit</th>
                    <th className={cn(TH, "text-left")}>Statut</th>
                  </tr>
                </thead>
                <tbody>
                  {requete.data.lignes.length === 0 ? (
                    <tr>
                      <td colSpan={7} className={cn(TD, "py-8 text-center text-[#64748b]")}>
                        Aucun mouvement pour ces critères.
                      </td>
                    </tr>
                  ) : (
                    requete.data.lignes.map((m) => (
                      <tr
                        key={m.id}
                        role="button"
                        tabIndex={0}
                        aria-label={`Détail du mouvement ${m.piece ?? m.id} du ${dateFr(m.d_cpta)}`}
                        className={cn(LIGNE_SURVOL, "cursor-pointer")}
                        onClick={() => setDetail(m)}
                        onKeyDown={(e) => {
                          if (e.key === "Enter" || e.key === " ") {
                            e.preventDefault();
                            setDetail(m);
                          }
                        }}
                      >
                        <td className={TD} style={MONO}>
                          {dateFr(m.d_cpta)}
                        </td>
                        <td className={TD}>
                          <span style={MONO}>{m.compte}</span>
                          <span className="block text-[11.5px] text-[#64748b]">{m.libelle_ligne ?? "Hors référentiel"}</span>
                        </td>
                        <td className={TD} style={MONO}>
                          {m.piece ?? "—"}
                        </td>
                        <td className={cn(TD, "max-w-[280px]")}>
                          <span className="block truncate" title={m.libelle ?? undefined}>
                            {m.libelle ?? "—"}
                          </span>
                        </td>
                        <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                          {montant(m.debit, unite)}
                        </td>
                        <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                          {montant(m.credit, unite)}
                        </td>
                        <td className={TD}>
                          <BadgeStatut m={m} />
                          {m.motif_ecart ? <span className="block text-[11.5px] text-[#64748b]">{m.motif_ecart}</span> : null}
                        </td>
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>
            <Pagination
              page={requete.data.page}
              pages={requete.data.pages}
              total={requete.data.total}
              parPage={requete.data.par_page}
              chargement={requete.isFetching}
              libelle={<>mouvement(s) · retenu {formaterSelonUnite(requete.data.montant, unite)}</>}
              onPage={(page) => setFiltres((a) => ({ ...a, page }))}
              onParPage={(par_page) => changer({ par_page })}
            />
          </>
        )}
      </section>
      {detail ? (
        <DialogMouvement m={detail} contexte={contexte} unite={unite} modifiable={modifiable && !detail.cloture} onFermer={() => setDetail(null)} />
      ) : null}
    </>
  );
}

function DialogMouvement({
  m,
  contexte,
  unite,
  modifiable,
  onFermer,
}: {
  m: MouvementRetenue;
  contexte: ContexteRequetesSof;
  unite: UniteMontant;
  modifiable: boolean;
  onFermer: () => void;
}) {
  const decider = useDeciderRetenues(contexte);
  const [ecart, setEcart] = useState(false);
  const [motif, setMotif] = useState("");
  const [erreur, setErreur] = useState<string>();
  const ecartable = modifiable && m.statut.code !== "HORS_REFERENTIEL";

  async function lancer(decision: DecisionRetenues) {
    setErreur(undefined);
    try {
      toast.success((await decider.mutateAsync(decision)).message);
      onFermer();
    } catch (e) {
      setErreur(erreursChamps(e).motif ?? messageErreur(e));
    }
  }

  return (
    <Dialog open onOpenChange={(ouvert) => (ouvert || decider.isPending ? undefined : onFermer())}>
      <DialogContent className={DIALOG}>
        <div className={DIALOG_CORPS}>
          <DialogHeader>
            <DialogTitle>Mouvement du {dateFr(m.d_cpta)}</DialogTitle>
            <DialogDescription>
              {m.compte} · {m.libelle_ligne ?? "Compte hors référentiel"}
            </DialogDescription>
          </DialogHeader>
          <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
            <Champ libelle="Pièce">{m.piece ?? "—"}</Champ>
            <Champ libelle={m.credit !== null ? "Crédit" : "Débit"}>
              <span style={MONO}>{formaterSelonUnite(m.credit ?? m.debit ?? "0", unite)}</span>
            </Champ>
            <Champ libelle="Compté dans le mois">
              <span style={MONO}>{formaterSelonUnite(m.montant_retenu, unite)}</span>
            </Champ>
            <div className="col-span-full">
              <Champ libelle="Libellé">{m.libelle ?? "—"}</Champ>
            </div>
            <Champ libelle="Statut">
              <BadgeStatut m={m} />
            </Champ>
            <div className="col-span-2">
              <Champ libelle="Fichier">{m.origine ?? "—"}</Champ>
            </div>
          </div>
          {m.explication ? <p className="m-0 text-[12.5px] text-[#475569]">{m.explication}</p> : null}
          {m.motif_ecart ? (
            <p className="m-0 rounded-md border border-[#fde68a] bg-[#fffbeb] px-3 py-2 text-[12.5px] text-[#92400e]">
              Écarté : {m.motif_ecart}
              {m.decide_par ? ` · ${m.decide_par}` : ""}
            </p>
          ) : null}
          {ecart ? <SaisieMotif valeur={motif} onChange={setMotif} erreur={erreur} /> : null}
          {erreur && !ecart ? (
            <p role="alert" className="m-0 text-[13px] text-[#b91c1c]">
              {erreur}
            </p>
          ) : null}
          {m.cloture ? <p className="m-0 text-[12.5px] text-[#64748b]">Mois clôturé : ce mouvement ne se modifie plus.</p> : null}
        </div>
        <DialogFooter className={DIALOG_PIED}>
          <button type="button" className={BOUTON} disabled={decider.isPending} onClick={ecart ? () => setEcart(false) : onFermer}>
            {ecart ? "Retour" : "Fermer"}
          </button>
          {ecartable && m.motif_ecart ? (
            <button type="button" className={BOUTON} disabled={decider.isPending} onClick={() => void lancer({ action: "annuler", ids: [m.id] })}>
              <Undo2 size={16} />
              Annuler l’écart
            </button>
          ) : null}
          {ecartable && !m.motif_ecart && !ecart ? (
            <button type="button" className={BOUTON} onClick={() => setEcart(true)}>
              <XCircle size={16} />
              Écarter avec motif
            </button>
          ) : null}
          {ecart ? (
            <button
              type="button"
              className={BOUTON_VERT}
              disabled={decider.isPending || motif.trim() === ""}
              onClick={() => void lancer({ action: "ecarter", ids: [m.id], motif: motif.trim() })}
            >
              {decider.isPending ? <Loader2 size={16} className="animate-spin" /> : null}
              Écarter
            </button>
          ) : null}
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
