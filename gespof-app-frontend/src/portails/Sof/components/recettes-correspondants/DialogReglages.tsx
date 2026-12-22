import { useState } from "react";
import { useQuery } from "@tanstack/react-query";
import { Loader2 } from "lucide-react";
import { toast } from "sonner";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/shared/components/ui/dialog";
import {
  optionsReglagesCorrespondants,
  useEnregistrerReglagesCorrespondants,
  type SourceMontants,
} from "@/portails/Sof/api/recettes/traitement-correspondants";
import { Chargement } from "@/portails/Sof/components/traitement-recettes/elements";
import { BOUTON, BOUTON_VERT, DIALOG, DIALOG_CORPS, DIALOG_PIED, messageErreur } from "@/portails/Sof/components/traitement-recettes/styles";

/** Source des montants : Oracle, ou le fichier DSI importé. */
export function DialogReglages({ onFermer }: { onFermer: () => void }) {
  const requete = useQuery(optionsReglagesCorrespondants());
  const enregistrer = useEnregistrerReglagesCorrespondants();
  const [choix, setChoix] = useState<SourceMontants | null>(null);
  const actuelle = requete.data?.source_montants;
  const source = choix ?? actuelle;
  const erreur = requete.error ?? enregistrer.error;

  async function valider() {
    if (!source) return;
    try {
      await enregistrer.mutateAsync({ source_montants: source });
      toast.success("Réglage enregistré. Relancez l’extraction pour l’appliquer.");
      onFermer();
    } catch {
      // L'erreur s'affiche dans le dialogue.
    }
  }

  return (
    <Dialog open onOpenChange={(o) => (o || enregistrer.isPending ? undefined : onFermer())}>
      <DialogContent className={DIALOG}>
        <div className={DIALOG_CORPS}>
          <DialogHeader>
            <DialogTitle>Réglages des correspondants</DialogTitle>
            <DialogDescription>Le changement s’applique à la prochaine extraction. Les mois clôturés gardent leurs montants.</DialogDescription>
          </DialogHeader>
          {requete.isPending ? <Chargement compact /> : null}
          {requete.data ? (
            <fieldset className="m-0 flex flex-col gap-2 border-0 p-0">
              <legend className="mb-1.5 text-[13px] font-semibold text-[#334155]">Source des montants</legend>
              {requete.data.sources.map((s) => (
                <label
                  key={s.valeur}
                  className="flex cursor-pointer items-center gap-2.5 rounded-md border border-[#e2e8f0] px-3 py-2.5 text-[13px] text-[#0f172a]"
                >
                  <input
                    type="radio"
                    name="source_montants"
                    className="size-4 accent-[#1e6650]"
                    checked={source === s.valeur}
                    onChange={() => setChoix(s.valeur)}
                  />
                  {s.libelle}
                </label>
              ))}
            </fieldset>
          ) : null}
          {erreur ? (
            <p role="alert" className="m-0 text-[13px] text-[#b91c1c]">
              {messageErreur(erreur)}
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
            disabled={enregistrer.isPending || !source || source === actuelle}
            onClick={() => void valider()}
          >
            {enregistrer.isPending ? <Loader2 size={16} className="animate-spin" /> : null}
            Enregistrer
          </button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
