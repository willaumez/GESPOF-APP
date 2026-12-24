import { useState } from "react";
import { useQuery } from "@tanstack/react-query";
import { Loader2, Plus } from "lucide-react";
import { toast } from "sonner";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/shared/components/ui/dialog";
import { cn } from "@/shared/lib/utils";
import { formaterSelonUnite, type UniteMontant } from "@/portails/Sof/lib/unite-montant";
import type { ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";
import { optionsAjustementsRetenues, useAjustementRetenues, type AjustementRetenue } from "@/portails/Sof/api/recettes/traitement-retenues";
import { Chargement, DialogConfirmation, SaisieMotif, Section, Vide } from "@/portails/Sof/components/traitement-recettes/elements";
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
  dateHeureFr,
  erreursChamps,
  messageErreur,
} from "@/portails/Sof/components/traitement-recettes/styles";
import { MOIS } from "./commun";

/**
 * Ajustements des comptes de retenues : montant signé ajouté aux mouvements d'un mois, avec un motif
 * (mois sans fiche, reprise de la saisie « Dépenses manuelles »). Avec `fixes`, seuls ceux de ce compte
 * et de ce mois.
 */
export function ListeAjustementsRetenues({
  contexte,
  unite,
  modifiable,
  fixes,
}: {
  contexte: ContexteRequetesSof;
  unite: UniteMontant;
  modifiable: boolean;
  fixes?: { compte: string; mois: number };
}) {
  const requete = useQuery(optionsAjustementsRetenues(contexte));
  const [edition, setEdition] = useState<AjustementRetenue | "nouveau" | null>(null);
  const [suppression, setSuppression] = useState<AjustementRetenue | null>(null);
  const action = useAjustementRetenues(contexte);

  if (requete.isPending) return <Chargement compact />;
  if (requete.isError) return <Vide>{messageErreur(requete.error)}</Vide>;
  const lignes = requete.data.lignes.filter((a) => !fixes || (a.compte === fixes.compte && a.mois === fixes.mois));

  return (
    <Section
      titre="Ajustements"
      sousTitre="Montant ajouté aux mouvements retenus du mois (négatif pour retirer). Motif obligatoire, trace dans l’audit."
      outils={
        modifiable && !fixes ? (
          <button type="button" className={BOUTON_VERT} onClick={() => setEdition("nouveau")}>
            <Plus size={16} />
            Ajouter un ajustement
          </button>
        ) : null
      }
    >
      <div className="overflow-x-auto">
        <table className={cn(TABLE, "min-w-[860px]")}>
          <thead>
            <tr className={ENTETE}>
              <th className={cn(TH, "text-left")}>Compte</th>
              <th className={cn(TH, "text-left")}>Mois</th>
              <th className={cn(TH, "text-right")}>Montant</th>
              <th className={cn(TH, "text-left")}>Motif</th>
              <th className={cn(TH, "text-left")}>Origine</th>
              <th className={cn(TH, "text-left")}>Auteur</th>
              {modifiable ? <th className={cn(TH, "text-left")}>Actions</th> : null}
            </tr>
          </thead>
          <tbody>
            {lignes.length === 0 ? (
              <tr>
                <td colSpan={modifiable ? 7 : 6} className={cn(TD, "py-8 text-center text-[#64748b]")}>
                  Aucun ajustement.
                </td>
              </tr>
            ) : (
              lignes.map((a) => (
                <tr key={a.id} className={LIGNE_SURVOL}>
                  <td className={TD}>
                    <span style={MONO}>{a.compte}</span>
                    <span className="block text-[11.5px] text-[#64748b]">{a.libelle_ligne}</span>
                  </td>
                  <td className={TD}>{MOIS[a.mois - 1]}</td>
                  <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                    {formaterSelonUnite(a.montant, unite)}
                  </td>
                  <td className={cn(TD, "max-w-[320px]")}>{a.motif}</td>
                  <td className={TD}>
                    <span
                      className={cn(
                        "rounded px-1.5 py-0.5 text-[11.5px] font-semibold whitespace-nowrap",
                        a.origine.code === "REPRISE" ? "bg-[#eef2ff] text-[#3730a3]" : "bg-[#f1f5f9] text-[#475569]",
                      )}
                    >
                      {a.origine.code === "REPRISE" ? "Reprise" : "Saisie"}
                    </span>
                  </td>
                  <td className={TD}>
                    {a.auteur ?? "—"}
                    <span className="block text-[11.5px] text-[#64748b]">{dateHeureFr(a.modifie_le)}</span>
                  </td>
                  {modifiable ? (
                    <td className={TD}>
                      {a.cloture ? (
                        <span className="text-[12px] text-[#64748b]">Mois clôturé</span>
                      ) : (
                        <span className="flex flex-wrap gap-1.5">
                          <button type="button" className={PETIT_BOUTON} onClick={() => setEdition(a)}>
                            Modifier
                          </button>
                          <button type="button" className={PETIT_BOUTON} onClick={() => setSuppression(a)}>
                            {a.origine.code === "REPRISE" ? "Lever la reprise" : "Supprimer"}
                          </button>
                        </span>
                      )}
                    </td>
                  ) : null}
                </tr>
              ))
            )}
          </tbody>
        </table>
      </div>

      {edition ? (
        <DialogAjustement
          ajustement={edition === "nouveau" ? null : edition}
          comptes={requete.data.comptes}
          moisMax={Number(contexte.fin?.slice(5, 7) ?? 12)}
          moisCloture={requete.data.execution?.mois_cloture ?? 0}
          enregistrer={async (id, saisie) => toast.success((await action.mutateAsync({ id, saisie })).message)}
          onFermer={() => setEdition(null)}
        />
      ) : null}
      {suppression ? (
        <DialogConfirmation
          titre={suppression.origine.code === "REPRISE" ? `Lever la reprise de ${suppression.compte} en ${MOIS[suppression.mois - 1].toLowerCase()} ?` : "Supprimer cet ajustement ?"}
          description={
            suppression.origine.code === "REPRISE"
              ? "Le mois ne comptera plus que les mouvements de la fiche de compte. À faire quand la fiche de ce mois est importée et lue."
              : `${formaterSelonUnite(suppression.montant, unite)} ne sera plus ajouté au mois.`
          }
          bouton={suppression.origine.code === "REPRISE" ? "Lever la reprise" : "Supprimer"}
          onConfirmer={async () => toast.success((await action.mutateAsync({ id: suppression.id, supprimer: true })).message)}
          onFermer={() => setSuppression(null)}
        />
      ) : null}
    </Section>
  );
}

function DialogAjustement({
  ajustement,
  comptes,
  moisMax,
  moisCloture,
  enregistrer,
  onFermer,
}: {
  ajustement: AjustementRetenue | null;
  comptes: Array<{ valeur: string; libelle: string }>;
  moisMax: number;
  moisCloture: number;
  enregistrer: (id: number | undefined, saisie: { compte: string; mois: number; montant: string; motif: string }) => Promise<unknown>;
  onFermer: () => void;
}) {
  const [compte, setCompte] = useState(ajustement?.compte ?? "");
  const [mois, setMois] = useState(ajustement?.mois ?? moisMax);
  const [montant, setMontant] = useState(ajustement?.montant ?? "");
  const [motif, setMotif] = useState(ajustement?.origine.code === "REPRISE" ? "" : (ajustement?.motif ?? ""));
  const [erreurs, setErreurs] = useState<Record<string, string>>({});
  const [enCours, setEnCours] = useState(false);

  async function valider() {
    setEnCours(true);
    setErreurs({});
    try {
      await enregistrer(ajustement?.id, { compte, mois, montant: montant.trim(), motif: motif.trim() });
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

  return (
    <Dialog open onOpenChange={(o) => (o || enCours ? undefined : onFermer())}>
      <DialogContent className={DIALOG}>
        <div className={DIALOG_CORPS}>
          <DialogHeader>
            <DialogTitle>{ajustement ? `Ajustement de ${ajustement.compte} · ${MOIS[ajustement.mois - 1].toLowerCase()}` : "Nouvel ajustement"}</DialogTitle>
            <DialogDescription>
              Montant en FCFA ajouté aux mouvements retenus du mois ; négatif pour retirer.
              {ajustement?.origine.code === "REPRISE" ? " Le modifier en fait une saisie : donnez son motif." : ""}
            </DialogDescription>
          </DialogHeader>
          {ajustement ? null : (
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
              <label className={ETIQUETTE}>
                Compte
                <select aria-label="Compte" className={cn(CHAMP, "normal-case tracking-normal")} value={compte} onChange={(e) => setCompte(e.target.value)}>
                  <option value="">Choisir…</option>
                  {comptes.map((c) => (
                    <option key={c.valeur} value={c.valeur}>
                      {c.libelle}
                    </option>
                  ))}
                </select>
                {erreur("compte")}
              </label>
              <label className={ETIQUETTE}>
                Mois
                <select aria-label="Mois" className={cn(CHAMP, "normal-case tracking-normal")} value={mois} onChange={(e) => setMois(Number(e.target.value))}>
                  {MOIS.slice(0, moisMax).map((m, i) =>
                    i + 1 > moisCloture ? (
                      <option key={m} value={i + 1}>
                        {m}
                      </option>
                    ) : null,
                  )}
                </select>
                {erreur("mois")}
              </label>
            </div>
          )}
          <label className={ETIQUETTE}>
            Montant (FCFA)
            <input
              aria-label="Montant"
              inputMode="decimal"
              className={cn(CHAMP, "normal-case tracking-normal")}
              style={MONO}
              value={montant}
              onChange={(e) => setMontant(e.target.value)}
              placeholder="ex. 2 543 094 866,87"
            />
            {erreur("montant")}
          </label>
          <SaisieMotif valeur={motif} onChange={setMotif} erreur={erreurs.motif} />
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
          <button type="button" className={BOUTON_VERT} disabled={enCours || motif.trim() === "" || montant.trim() === ""} onClick={() => void valider()}>
            {enCours ? <Loader2 size={16} className="animate-spin" /> : null}
            Enregistrer
          </button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
