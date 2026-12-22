import { useCallback, useState, type ReactNode } from "react";
import { useQuery } from "@tanstack/react-query";
import { ArrowDown, ArrowUp, Link2, Loader2, Undo2, Unlink, XCircle } from "lucide-react";
import { toast } from "sonner";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/shared/components/ui/dialog";
import { cn } from "@/shared/lib/utils";
import { formaterSelonUnite, type UniteMontant } from "@/portails/Sof/lib/unite-montant";
import type { ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";
import { optionsMandatsTva, useDeciderTva, type DecisionTva, type FiltresTva, type MandatTva, type ReglementTva } from "@/portails/Sof/api/recettes/traitement-tva";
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
  PETIT_BOUTON,
  TABLE,
  TD,
  TH,
  dateFr,
  dateHeureFr,
  erreursChamps,
  messageErreur,
} from "@/portails/Sof/components/traitement-recettes/styles";

const OUI_NON = [
  { valeur: "oui", libelle: "Pétrole" },
  { valeur: "non", libelle: "Hors pétrole" },
];

const COULEURS_STATUT: Record<MandatTva["statut"], string> = {
  RETENU: "bg-[#ecfdf5] text-[#047857]",
  NON_RETROUVE: "bg-[#fef3c7] text-[#92400e]",
  ECARTE: "bg-[#f1f5f9] text-[#475569]",
};

function BadgeStatut({ m }: { m: MandatTva }) {
  return <span className={cn("inline-block rounded-full px-2 py-0.5 text-[11.5px] font-semibold", COULEURS_STATUT[m.statut])}>{m.statut_libelle}</span>;
}

/** Ce qui mérite un regard : motif du non-retrouvé, matricule, montant répété. */
function Remarques({ m }: { m: MandatTva }) {
  const textes = [
    m.motif_non_retrouve_libelle,
    m.matricule_different ? "Matricule différent" : null,
    m.montant_multiple ? "Montant présent plusieurs fois" : null,
    m.decision === "APPARIER" ? "Règlement choisi par l’agent" : m.decision === "DESAPPARIER" ? "Appariement défait par l’agent" : null,
  ].filter(Boolean);
  return textes.length > 0 ? <span className="block text-[11.5px] font-semibold text-[#b45309]">{textes.join(" · ")}</span> : null;
}

/**
 * Mandats DC et leur règlement IG : filtres, tri, pagination serveur, détail et décisions. Avec
 * `fixes`, la liste est limitée à ces filtres et n'en propose pas d'autres que la recherche.
 */
export function ListeMandatsTva({
  contexte,
  unite,
  modifiable,
  filtresInitiaux = {},
  fixes,
}: {
  contexte: ContexteRequetesSof;
  unite: UniteMontant;
  modifiable: boolean;
  filtresInitiaux?: FiltresTva;
  fixes?: FiltresTva;
}) {
  const [filtres, setFiltres] = useState<FiltresTva>({ ...filtresInitiaux, page: 1, par_page: 25 });
  const [detail, setDetail] = useState<MandatTva | null>(null);
  const requete = useQuery(optionsMandatsTva(contexte, { ...filtres, ...fixes }));
  const changer = useCallback((f: FiltresTva) => setFiltres((a) => ({ ...a, ...f, page: 1 })), []);
  const rechercher = useCallback((recherche: string | undefined) => changer({ recherche }), [changer]);
  const options = requete.data?.options;

  const entete = (titre: string, tri?: string, droite = false) => (
    <th
      className={cn(TH, droite ? "text-right" : "text-left")}
      aria-sort={tri && filtres.tri === tri ? (filtres.ordre === "desc" ? "descending" : "ascending") : undefined}
    >
      {tri ? (
        <button
          type="button"
          className="inline-flex items-center gap-1 uppercase hover:underline"
          onClick={() => changer({ tri, ordre: filtres.tri === tri && filtres.ordre === "desc" ? "asc" : "desc" })}
        >
          {titre}
          {filtres.tri === tri ? filtres.ordre === "desc" ? <ArrowDown size={12} /> : <ArrowUp size={12} /> : null}
        </button>
      ) : (
        titre
      )}
    </th>
  );

  return (
    <>
      <section className="min-w-0 overflow-hidden rounded-lg border border-[#e2e8f0] bg-white">
        <div className="flex flex-wrap items-end gap-x-3.5 gap-y-3 border-b border-[#e2e8f0] px-4 py-3">
          <Recherche valeur={filtres.recherche} onChange={rechercher} placeholder="N° d’émission, matricule, bénéficiaire, montant…" />
          {fixes ? null : (
            <>
              <Liste libelle="Statut" valeur={filtres.statut} options={options?.statuts ?? []} onChange={(statut) => changer({ statut })} />
              <Liste libelle="Exercice" valeur={filtres.exercice} options={options?.exercices ?? []} onChange={(exercice) => changer({ exercice })} />
              <Liste libelle="Société" valeur={filtres.petrole} options={OUI_NON} tous="Toutes" onChange={(petrole) => changer({ petrole })} />
              <Liste libelle="À vérifier" valeur={filtres.alerte} options={options?.alertes ?? []} tous="Tout" onChange={(alerte) => changer({ alerte })} />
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
              <table className={cn(TABLE, "min-w-[980px]")}>
                <thead>
                  <tr className={ENTETE}>
                    {entete("Règlement DC", "date")}
                    {entete("N° d’émission", "n_emis")}
                    {entete("Bénéficiaire", "beneficiaire")}
                    {entete("Montant DC", "montant", true)}
                    {entete("Règlement IG")}
                    {entete("Exercice · ligne")}
                    {entete("Statut")}
                  </tr>
                </thead>
                <tbody>
                  {requete.data.lignes.length === 0 ? (
                    <tr>
                      <td colSpan={7} className={cn(TD, "py-8 text-center text-[#64748b]")}>
                        Aucun mandat pour ces critères.
                      </td>
                    </tr>
                  ) : (
                    requete.data.lignes.map((m) => (
                      <tr
                        key={m.id}
                        role="button"
                        tabIndex={0}
                        aria-label={`Détail du mandat ${m.n_emis}`}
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
                          {dateFr(m.dat_regl)}
                        </td>
                        <td className={TD}>
                          <span style={MONO}>
                            {m.n_emis} / {m.n_regl}
                          </span>
                          <span className="block text-[11.5px] text-[#64748b]">émis le {dateFr(m.d_emis)}</span>
                        </td>
                        <td className={cn(TD, "max-w-[260px]")}>
                          <span className="block truncate" title={m.beneficiaire ?? undefined}>
                            {m.beneficiaire ?? "—"}
                          </span>
                          <span className="text-[11.5px] text-[#64748b]">
                            <span style={MONO}>{m.matricule ?? ""}</span> · {m.petrole ? "Pétrole" : "Hors pétrole"}
                          </span>
                        </td>
                        <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                          {formaterSelonUnite(m.montant, unite)}
                        </td>
                        <td className={TD}>
                          {m.reglement ? (
                            <>
                              <span style={MONO}>{dateFr(m.reglement.d_cpta)}</span> · <span style={MONO}>{m.reglement.n_regl}</span>
                              <span className="block text-[11.5px] text-[#64748b]" style={MONO}>
                                {formaterSelonUnite(m.reglement.montant, unite)}
                              </span>
                            </>
                          ) : (
                            <span className="text-[#94a3b8]">Aucun</span>
                          )}
                          <Remarques m={m} />
                        </td>
                        <td className={TD}>
                          {m.exercice_libelle}
                          {m.ligne_srot ? (
                            <span className="ml-1.5 font-semibold text-[#1e6650]" style={MONO}>
                              {m.ligne_srot}
                            </span>
                          ) : null}
                        </td>
                        <td className={TD}>
                          <BadgeStatut m={m} />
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
              libelle={<>mandat(s) · {formaterSelonUnite(requete.data.montant, unite)}</>}
              onPage={(page) => setFiltres((a) => ({ ...a, page }))}
              onParPage={(par_page) => changer({ par_page })}
            />
          </>
        )}
      </section>
      {detail ? (
        <DialogMandat
          m={detail}
          contexte={contexte}
          unite={unite}
          modifiable={modifiable && (detail.mois ?? Number(detail.dat_regl.slice(5, 7))) > (requete.data?.execution?.mois_cloture ?? 0)}
          onFermer={() => setDetail(null)}
        />
      ) : null}
    </>
  );
}

function DialogMandat({
  m,
  contexte,
  unite,
  modifiable,
  onFermer,
}: {
  m: MandatTva;
  contexte: ContexteRequetesSof;
  unite: UniteMontant;
  modifiable: boolean;
  onFermer: () => void;
}) {
  const decider = useDeciderTva(contexte);
  const [ecart, setEcart] = useState(false);
  const [motif, setMotif] = useState("");
  const [erreur, setErreur] = useState<string>();

  async function lancer(decision: DecisionTva) {
    setErreur(undefined);
    try {
      toast.success((await decider.mutateAsync(decision)).message);
      onFermer();
    } catch (e) {
      setErreur(erreursChamps(e).motif ?? messageErreur(e));
    }
  }

  const reglement = (r: ReglementTva, action?: ReactNode) => (
    <div key={r.id} className="flex flex-wrap items-center justify-between gap-3 rounded-md border border-[#e2e8f0] px-3 py-2 text-[13px]">
      <span>
        <span style={MONO}>{r.n_regl}</span> du {dateFr(r.d_cpta)}, poste {r.poste}
        <span className="block text-[12px] text-[#64748b]">
          {r.tiers ?? "—"} · {r.matricule ?? "sans matricule"}
          {r.nature ? "" : " · sans nature"}
        </span>
      </span>
      <span className="flex items-center gap-2.5">
        <span style={MONO}>{formaterSelonUnite(r.montant, unite)}</span>
        {action}
      </span>
    </div>
  );

  return (
    <Dialog open onOpenChange={(ouvert) => (ouvert ? undefined : onFermer())}>
      <DialogContent className={DIALOG}>
        <div className={DIALOG_CORPS}>
          <DialogHeader>
            <DialogTitle>
              Mandat {m.n_emis} / {m.n_regl}
            </DialogTitle>
            <DialogDescription>
              {m.beneficiaire ?? "Bénéficiaire inconnu"}
              {m.matricule ? ` · ${m.matricule}` : ""}
            </DialogDescription>
          </DialogHeader>
          <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
            <Champ libelle="Montant DC">
              <span style={MONO}>{formaterSelonUnite(m.montant, unite)}</span>
            </Champ>
            <Champ libelle="Réglé le">{dateFr(m.dat_regl)}</Champ>
            <Champ libelle="Émis le">{dateFr(m.d_emis)}</Champ>
            <Champ libelle="Mode de règlement">{m.mode_libelle ?? m.mode_reglement ?? "—"}</Champ>
            <Champ libelle="Société">{m.petrole ? "Pétrole" : "Hors pétrole"}</Champ>
            <Champ libelle="Statut">
              <BadgeStatut m={m} />
            </Champ>
            <div className="col-span-full">
              <Champ libelle="Objet">{m.objet ?? "—"}</Champ>
            </div>
          </div>

          <div className="flex flex-col gap-2">
            <h3 className="m-0 text-[12px] font-semibold tracking-[0.04em] text-[#64748b] uppercase">Règlement IG</h3>
            {m.reglement ? (
              reglement(
                m.reglement,
                modifiable ? (
                  <button type="button" className={PETIT_BOUTON} disabled={decider.isPending} onClick={() => void lancer({ action: "desapparier", ids: [m.id] })}>
                    <Unlink size={13} />
                    Défaire
                  </button>
                ) : null,
              )
            ) : (
              <p className="m-0 text-[13px] text-[#64748b]">Aucun règlement apparié.</p>
            )}
            <Remarques m={m} />
            {modifiable && m.statut !== "ECARTE" && m.candidats.length > 0 ? (
              <>
                <p className="m-0 text-[12.5px] text-[#475569]">Autres règlements libres de même montant :</p>
                {m.candidats.map((c) =>
                  reglement(
                    c,
                    <button
                      type="button"
                      className={PETIT_BOUTON}
                      disabled={decider.isPending}
                      onClick={() => void lancer({ action: "apparier", ids: [m.id], reglement_id: c.id })}
                    >
                      <Link2 size={13} />
                      Choisir
                    </button>,
                  ),
                )}
              </>
            ) : null}
          </div>

          {m.decision ? (
            <p className="m-0 rounded-md border border-[#fde68a] bg-[#fffbeb] px-3 py-2 text-[12.5px] text-[#92400e]">
              {m.decision === "ECARTER" ? `Écarté : ${m.motif}` : m.decision === "APPARIER" ? "Règlement choisi" : "Appariement défait"}
              {m.decide_par ? ` · ${m.decide_par}` : ""}, {dateHeureFr(m.decide_le)}
            </p>
          ) : null}
          {ecart ? <SaisieMotif valeur={motif} onChange={setMotif} erreur={erreur} /> : null}
          {erreur && !ecart ? (
            <p role="alert" className="m-0 text-[13px] text-[#b91c1c]">
              {erreur}
            </p>
          ) : null}
        </div>
        <DialogFooter className={DIALOG_PIED}>
          <button type="button" className={BOUTON} onClick={ecart ? () => setEcart(false) : onFermer}>
            {ecart ? "Retour" : "Fermer"}
          </button>
          {modifiable && m.decision ? (
            <button type="button" className={BOUTON} disabled={decider.isPending} onClick={() => void lancer({ action: "annuler", ids: [m.id] })}>
              <Undo2 size={16} />
              Revenir à l’automatique
            </button>
          ) : null}
          {modifiable && m.decision !== "ECARTER" && !ecart ? (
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
