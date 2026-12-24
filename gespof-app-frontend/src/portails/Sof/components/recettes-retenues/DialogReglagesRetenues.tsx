import { useState } from "react";
import { Link } from "react-router-dom";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Loader2 } from "lucide-react";
import { toast } from "sonner";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/shared/components/ui/dialog";
import { apiReferentielRetenues, clesReferentielRetenues, type ParametresRetenues } from "@/portails/Sof/api/referentiels/referentielRetenues";
import { clesRetenues } from "@/portails/Sof/api/recettes/traitement-retenues";
import { Chargement } from "@/portails/Sof/components/traitement-recettes/elements";
import { BOUTON, BOUTON_VERT, CHAMP, DIALOG, DIALOG_CORPS, DIALOG_PIED, ETIQUETTE, erreursChamps, messageErreur } from "@/portails/Sof/components/traitement-recettes/styles";
import { REFERENTIEL } from "./commun";

/** Paramètres de la chaîne (référentiel Retenues pension et CNAMGS) : source et montant retenu. */
export function DialogReglagesRetenues({ onFermer }: { onFermer: () => void }) {
  const queryClient = useQueryClient();
  const options = useQuery({ queryKey: clesReferentielRetenues.options(), queryFn: ({ signal }) => apiReferentielRetenues.options(signal) });
  const parametres = useQuery({ queryKey: clesReferentielRetenues.parametres(), queryFn: ({ signal }) => apiReferentielRetenues.parametres(signal) });
  const [modifications, setModifications] = useState<Partial<ParametresRetenues>>({});
  const [erreurs, setErreurs] = useState<Record<string, string>>({});
  const enregistrer = useMutation({
    mutationFn: () => apiReferentielRetenues.enregistrerParametres(modifications),
    onSuccess: async () => {
      toast.success("Réglages enregistrés. Recalculez ou relisez la source pour les appliquer.");
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: clesReferentielRetenues.racine }),
        queryClient.invalidateQueries({ queryKey: clesRetenues.racine }),
      ]);
      onFermer();
    },
    onError: (e) => {
      const champs = erreursChamps(e);
      setErreurs(Object.keys(champs).length > 0 ? champs : { general: messageErreur(e) });
    },
  });

  const valeurs = parametres.data ? { ...parametres.data, ...modifications } : null;
  const liste = (cle: keyof ParametresRetenues, libelle: string, choix: Array<{ code: string; libelle: string; disponible?: boolean }>) => (
    <label className={ETIQUETTE}>
      {libelle}
      <select
        aria-label={libelle}
        className={`${CHAMP} normal-case tracking-normal`}
        value={valeurs?.[cle] ?? ""}
        onChange={(e) => setModifications((m) => ({ ...m, [cle]: e.target.value }))}
      >
        {choix.map((c) => (
          <option key={c.code} value={c.code}>
            {c.disponible === false ? `${c.libelle} (pas encore disponible)` : c.libelle}
          </option>
        ))}
      </select>
      {erreurs[cle] ? (
        <span role="alert" className="text-[12px] font-normal tracking-normal text-[#be123c] normal-case">
          {erreurs[cle]}
        </span>
      ) : null}
    </label>
  );

  return (
    <Dialog open onOpenChange={(o) => (o || enregistrer.isPending ? undefined : onFermer())}>
      <DialogContent className={DIALOG}>
        <div className={DIALOG_CORPS}>
          <DialogHeader>
            <DialogTitle>Réglages des retenues</DialogTitle>
            <DialogDescription>
              Paramètres du{" "}
              <Link className="font-semibold text-[#1e6650] underline" to={`${REFERENTIEL}?onglet=parametres`}>
                référentiel Retenues pension et CNAMGS
              </Link>
              . Les mois clôturés gardent leurs montants.
            </DialogDescription>
          </DialogHeader>
          {!valeurs || !options.data ? (
            <Chargement compact />
          ) : (
            <div className="flex flex-col gap-3">
              {liste("source_montants", "Source des montants", options.data.sources)}
              {liste("montant_retenu", "Montant retenu", options.data.montants)}
            </div>
          )}
          {erreurs.general ? (
            <p role="alert" className="m-0 text-[13px] text-[#b91c1c]">
              {erreurs.general}
            </p>
          ) : null}
        </div>
        <DialogFooter className={DIALOG_PIED}>
          <button type="button" className={BOUTON} disabled={enregistrer.isPending} onClick={onFermer}>
            Annuler
          </button>
          <button
            type="button"
            className={BOUTON_VERT}
            disabled={enregistrer.isPending || Object.keys(modifications).length === 0}
            onClick={() => enregistrer.mutate()}
          >
            {enregistrer.isPending ? <Loader2 size={16} className="animate-spin" /> : null}
            Enregistrer
          </button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
