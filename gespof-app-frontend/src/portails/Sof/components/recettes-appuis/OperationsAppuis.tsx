import { useState } from "react";
import { useQuery } from "@tanstack/react-query";
import { Loader2, Plus } from "lucide-react";
import { toast } from "sonner";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/shared/components/ui/dialog";
import { cn } from "@/shared/lib/utils";
import { formaterSelonUnite, type UniteMontant } from "@/portails/Sof/lib/unite-montant";
import type { ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";
import { apiReferentielAppuis, clesReferentielAppuis } from "@/portails/Sof/api/referentiels/referentielAppuisEmprunts";
import { optionsOperationsAppuis, useOperationAppuis, type OperationAppui, type SaisieOperation } from "@/portails/Sof/api/recettes/traitement-appuis";
import { Chargement, DialogConfirmation, Pagination, Section, Vide } from "@/portails/Sof/components/traitement-recettes/elements";
import {
  BOUTON,
  BOUTON_VERT,
  CHAMP,
  DIALOG,
  DIALOG_CORPS,
  DIALOG_PIED,
  ENTETE,
  ETIQUETTE,
  LIGNE_SURVOL,
  MONO,
  PETIT_BOUTON,
  TABLE,
  TD,
  TH,
  dateFr,
  erreursChamps,
  messageErreur,
} from "@/portails/Sof/components/traitement-recettes/styles";
import { MOIS, codeLigne } from "./commun";

/** Ligne « Saisie » proposée dans le formulaire d'une opération. */
export type LigneSaisie = { id: number; libelle_agent: string; detail_bailleur: boolean; ligne_srot: { ligne_rd: number; code: string } | null };

/**
 * Opérations saisies (emprunts, DTS, appuis par bailleur, avance BEAC) : du mois de la barre du haut, ou
 * de tout l'exercice. Avec `fixes`, seules celles d'une ligne et d'un mois (détail d'une cellule).
 */
export function ListeOperationsAppuis({
  contexte,
  unite,
  modifiable,
  lignes,
  fixes,
}: {
  contexte: ContexteRequetesSof;
  unite: UniteMontant;
  modifiable: boolean;
  lignes: LigneSaisie[];
  fixes?: { ligne: number; mois: number };
}) {
  const [toutExercice, setToutExercice] = useState(false);
  const [page, setPage] = useState(1);
  const [parPage, setParPage] = useState(25);
  const filtres = fixes ? { mois: fixes.mois, ligne: fixes.ligne, par_page: 100 } : { mois: toutExercice ? ("tous" as const) : undefined, page, par_page: parPage };
  const requete = useQuery(optionsOperationsAppuis(contexte, filtres));
  const [edition, setEdition] = useState<OperationAppui | { nouvelle: number | null } | null>(null);
  const [suppression, setSuppression] = useState<OperationAppui | null>(null);
  const action = useOperationAppuis(contexte);

  if (requete.isPending) return <Chargement compact />;
  if (requete.isError) return <Vide>{messageErreur(requete.error)}</Vide>;
  const donnees = requete.data;

  return (
    <Section
      titre={fixes ? "Opérations" : "Saisies"}
      sousTitre="Date de l'opération (elle donne le mois), montant en FCFA, bailleur pour les appuis. Une correction modifie l'opération ; l'audit garde l'ancienne valeur."
      outils={
        fixes ? null : (
          <>
            <label className="flex items-center gap-2 text-[12.5px] text-[#475569]">
              <input type="checkbox" className="size-4 accent-[#1e6650]" checked={toutExercice} onChange={(e) => {
                  setToutExercice(e.target.checked);
                  setPage(1);
                }} />
              Tout l'exercice
            </label>
            {modifiable ? (
              <button type="button" className={BOUTON_VERT} onClick={() => setEdition({ nouvelle: null })}>
                <Plus size={16} />
                Ajouter une opération
              </button>
            ) : null}
          </>
        )
      }
    >
      <div className="overflow-x-auto">
        <table className={cn(TABLE, "min-w-[900px]")}>
          <thead>
            <tr className={ENTETE}>
              <th className={cn(TH, "text-left")}>Date</th>
              <th className={cn(TH, "text-left")}>Ligne</th>
              <th className={cn(TH, "text-left")}>Bailleur</th>
              <th className={cn(TH, "text-left")}>Référence</th>
              <th className={cn(TH, "text-right")}>Montant</th>
              <th className={cn(TH, "text-left")}>Origine</th>
              <th className={cn(TH, "text-left")}>Par</th>
              {modifiable ? <th className={cn(TH, "text-left")}>Actions</th> : null}
            </tr>
          </thead>
          <tbody>
            {donnees.items.length === 0 ? (
              <tr>
                <td colSpan={modifiable ? 8 : 7} className={cn(TD, "py-8 text-center text-[#64748b]")}>
                  Aucune opération.
                </td>
              </tr>
            ) : (
              donnees.items.map((o) => (
                <tr key={o.id} className={LIGNE_SURVOL}>
                  <td className={cn(TD, "whitespace-nowrap")}>{dateFr(o.date)}</td>
                  <td className={TD}>
                    <span className="mr-1.5 text-[#1e6650]" style={MONO}>
                      {codeLigne(o.ligne.ligne_srot)}
                    </span>
                    {o.ligne.libelle_agent}
                  </td>
                  <td className={TD}>{o.bailleur ? o.bailleur.code : "—"}</td>
                  <td className={cn(TD, "max-w-[280px]")}>
                    {o.reference || "—"}
                    {o.commentaire ? <span className="block text-[11.5px] text-[#64748b]">{o.commentaire}</span> : null}
                  </td>
                  <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                    {formaterSelonUnite(o.montant, unite)}
                  </td>
                  <td className={TD}>
                    <span
                      className={cn(
                        "rounded px-1.5 py-0.5 text-[11.5px] font-semibold whitespace-nowrap",
                        o.origine.code === "REPRISE" ? "bg-[#eef2ff] text-[#3730a3]" : "bg-[#f1f5f9] text-[#475569]",
                      )}
                    >
                      {o.origine.libelle}
                    </span>
                  </td>
                  <td className={TD}>{o.auteur ?? "—"}</td>
                  {modifiable ? (
                    <td className={TD}>
                      {o.modifiable ? (
                        <span className="flex flex-wrap gap-1.5">
                          <button type="button" className={PETIT_BOUTON} onClick={() => setEdition(o)}>
                            Modifier
                          </button>
                          <button type="button" className={PETIT_BOUTON} onClick={() => setSuppression(o)}>
                            Supprimer
                          </button>
                        </span>
                      ) : (
                        <span className="text-[12px] text-[#64748b]">Mois clôturé</span>
                      )}
                    </td>
                  ) : null}
                </tr>
              ))
            )}
          </tbody>
        </table>
      </div>
      {fixes ? null : (
        <Pagination
          page={donnees.page}
          pages={donnees.pages}
          total={donnees.total}
          parPage={donnees.par_page}
          chargement={requete.isFetching}
          onPage={setPage}
          onParPage={(n) => {
            setParPage(n);
            setPage(1);
          }}
          libelle={`opération(s) · ${formaterSelonUnite(donnees.montant, unite)}`}
        />
      )}

      {edition ? (
        <DialogOperation
          operation={"id" in edition ? edition : null}
          ligneInitiale={"nouvelle" in edition ? edition.nouvelle : null}
          lignes={lignes}
          finPeriode={contexte.fin}
          enregistrer={async (id, saisie) => toast.success((await action.mutateAsync({ id, saisie })).message)}
          onFermer={() => setEdition(null)}
        />
      ) : null}
      {suppression ? (
        <DialogConfirmation
          titre="Supprimer cette opération ?"
          description={`${formaterSelonUnite(suppression.montant, unite)} du ${dateFr(suppression.date)} (${suppression.ligne.libelle_agent}) ne comptera plus. L'audit la garde.`}
          bouton="Supprimer"
          onConfirmer={async () => toast.success((await action.mutateAsync({ id: suppression.id, supprimer: true })).message)}
          onFermer={() => setSuppression(null)}
        />
      ) : null}
    </Section>
  );
}

/** Formulaire d'une nouvelle opération, ouvert depuis la liste des sources du mois (« Saisir »). */
export function DialogNouvelleOperation({
  contexte,
  lignes,
  ligne,
  onFermer,
}: {
  contexte: ContexteRequetesSof;
  lignes: LigneSaisie[];
  ligne: number;
  onFermer: () => void;
}) {
  const action = useOperationAppuis(contexte);
  return (
    <DialogOperation
      operation={null}
      ligneInitiale={ligne}
      lignes={lignes}
      finPeriode={contexte.fin}
      enregistrer={async (id, saisie) => toast.success((await action.mutateAsync({ id, saisie })).message)}
      onFermer={onFermer}
    />
  );
}

function DialogOperation({
  operation,
  ligneInitiale,
  lignes,
  finPeriode,
  enregistrer,
  onFermer,
}: {
  operation: OperationAppui | null;
  ligneInitiale: number | null;
  lignes: LigneSaisie[];
  finPeriode: string | null;
  enregistrer: (id: number | undefined, saisie: SaisieOperation) => Promise<unknown>;
  onFermer: () => void;
}) {
  const [ligne, setLigne] = useState<number>(operation?.ligne.id ?? ligneInitiale ?? 0);
  const [date, setDate] = useState(operation?.date ?? finPeriode ?? "");
  const [bailleur, setBailleur] = useState(operation?.bailleur?.code ?? "");
  const [reference, setReference] = useState(operation?.reference ?? "");
  const [montant, setMontant] = useState(operation?.montant ?? "");
  const [commentaire, setCommentaire] = useState(operation?.commentaire ?? "");
  const [erreurs, setErreurs] = useState<Record<string, string>>({});
  const [enCours, setEnCours] = useState(false);
  const choisie = lignes.find((l) => l.id === ligne);
  const bailleurs = useQuery({
    queryKey: clesReferentielAppuis.liste("bailleurs", { statut: "actifs", par_page: 100 }),
    queryFn: ({ signal }) => apiReferentielAppuis.lister("bailleurs", { statut: "actifs", par_page: 100 }, signal),
    enabled: Boolean(choisie?.detail_bailleur),
  });

  async function valider() {
    setEnCours(true);
    setErreurs({});
    try {
      await enregistrer(operation?.id, {
        ligne,
        date,
        bailleur: choisie?.detail_bailleur ? bailleur : "",
        reference: reference.trim(),
        montant: montant.trim(),
        commentaire: commentaire.trim(),
      });
      onFermer();
    } catch (e) {
      const champs = erreursChamps(e);
      setErreurs(Object.keys(champs).length > 0 ? champs : { general: messageErreur(e) });
      setEnCours(false);
    }
  }

  const erreur = (cle: string) =>
    erreurs[cle] ? (
      <span role="alert" className="text-[12px] font-normal tracking-normal text-[#be123c] normal-case">
        {erreurs[cle]}
      </span>
    ) : null;
  const champ = cn(CHAMP, "normal-case tracking-normal");

  return (
    <Dialog open onOpenChange={(o) => (o || enCours ? undefined : onFermer())}>
      <DialogContent className={DIALOG}>
        <div className={DIALOG_CORPS}>
          <DialogHeader>
            <DialogTitle>{operation ? `Opération du ${dateFr(operation.date)}` : "Ajouter une opération"}</DialogTitle>
            <DialogDescription>
              Montant en FCFA, positif. La date de tirage ou de décaissement donne le mois
              {finPeriode ? ` (${MOIS[Number(finPeriode.slice(5, 7)) - 1]?.toLowerCase()} pour la période affichée)` : ""}.
            </DialogDescription>
          </DialogHeader>
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <label className={ETIQUETTE}>
              Ligne
              <select aria-label="Ligne" className={champ} value={ligne} onChange={(e) => setLigne(Number(e.target.value))}>
                <option value={0}>Choisir…</option>
                {lignes.map((l) => (
                  <option key={l.id} value={l.id}>
                    {codeLigne(l.ligne_srot)} · {l.libelle_agent}
                  </option>
                ))}
              </select>
              {erreur("ligne")}
            </label>
            <label className={ETIQUETTE}>
              Date
              <input aria-label="Date" type="date" className={champ} value={date} onChange={(e) => setDate(e.target.value)} />
              {erreur("date")}
            </label>
            {choisie?.detail_bailleur ? (
              <label className={ETIQUETTE}>
                Bailleur (obligatoire ici)
                <select aria-label="Bailleur" className={champ} value={bailleur} onChange={(e) => setBailleur(e.target.value)}>
                  <option value="">Choisir…</option>
                  {(bailleurs.data?.items ?? []).map((b) => (
                    <option key={b.code} value={b.code}>
                      {b.code} · {b.libelle}
                    </option>
                  ))}
                </select>
                {erreur("bailleur")}
              </label>
            ) : erreurs.bailleur ? (
              <p className="m-0 text-[12px] text-[#be123c]" role="alert">
                {erreurs.bailleur}
              </p>
            ) : null}
            <label className={ETIQUETTE}>
              Montant (FCFA)
              <input
                aria-label="Montant"
                inputMode="decimal"
                className={champ}
                style={MONO}
                value={montant}
                onChange={(e) => setMontant(e.target.value)}
                placeholder="ex. 40 000 000 000"
              />
              {erreur("montant")}
            </label>
          </div>
          <label className={ETIQUETTE}>
            Référence
            <input
              aria-label="Référence"
              className={champ}
              value={reference}
              onChange={(e) => setReference(e.target.value)}
              placeholder="n° de convention, d'avis de tirage ou de décaissement"
            />
            {erreur("reference")}
          </label>
          <label className={ETIQUETTE}>
            Commentaire
            <textarea aria-label="Commentaire" className={cn(champ, "h-auto min-h-[64px] py-2")} value={commentaire} onChange={(e) => setCommentaire(e.target.value)} />
            {erreur("commentaire")}
          </label>
          {erreurs.general ? (
            <p role="alert" className="m-0 rounded-md border border-[#fecaca] bg-[#fef2f2] px-3 py-2 text-[13px] text-[#b91c1c]">
              {erreurs.general}
            </p>
          ) : null}
        </div>
        <DialogFooter className={DIALOG_PIED}>
          <button type="button" className={BOUTON} disabled={enCours} onClick={onFermer}>
            Annuler
          </button>
          <button type="button" className={BOUTON_VERT} disabled={enCours || ligne === 0 || montant.trim() === "" || date === ""} onClick={() => void valider()}>
            {enCours ? <Loader2 size={16} className="animate-spin" /> : null}
            Enregistrer
          </button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
