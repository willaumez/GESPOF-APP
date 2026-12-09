import { useState } from "react";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { AlertTriangle, Loader2, Trash2 } from "lucide-react";
import { toast } from "sonner";
import {
  apercuSuppressionExercice,
  apercuSuppressionPeriode,
  supprimerExercice,
  supprimerPeriode,
  type ResultatSuppression,
} from "@/portails/Sof/api/referentiels/referentiel";
import { CLE_RACINE_SOF } from "@/portails/Sof/api/commun/contexte-requetes";
import { clesReferentiels } from "@/portails/Sof/api/referentiels/keys";
import { Button } from "@/shared/components/ui/button";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/shared/components/ui/dialog";

/** Nombre de lignes, à la française (« 6 019 »). */
function nombre(n: number): string {
  return n.toLocaleString("fr-FR");
}

/** Exercice entier, ou un mois (période). */
export type CibleSuppression =
  | { type: "exercice"; annee: number }
  | { type: "mois"; periodeId: number; annee: number; mois: number };

/**
 * Suppression définitive d'un exercice ou d'un mois avec toutes ses données (administrateur).
 * Affiche d'abord ce qui sera supprimé (aperçu serveur, rien n'est touché), puis exige de
 * retaper l'année (« 2024 ») ou le mois (« 2024-03 ») : le serveur refait la vérification.
 */
export function DialogSuppressionExercice({
  cible,
  onClose,
  onSupprime,
}: {
  cible: CibleSuppression | null;
  onClose: () => void;
  onSupprime: (cible: CibleSuppression, resultat: ResultatSuppression) => void;
}) {
  const queryClient = useQueryClient();
  const [saisie, setSaisie] = useState("");
  const ouvert = cible !== null;

  const apercu = useQuery({
    queryKey: [...clesReferentiels.racine, "suppression", cible?.type, cible?.type === "mois" ? cible.periodeId : cible?.annee],
    queryFn: () =>
      cible!.type === "exercice" ? apercuSuppressionExercice(cible!.annee) : apercuSuppressionPeriode(cible!.periodeId),
    enabled: ouvert,
    staleTime: 0,
    gcTime: 0,
  });

  const suppression = useMutation({
    mutationFn: () =>
      cible!.type === "exercice"
        ? supprimerExercice(cible!.annee, saisie.trim())
        : supprimerPeriode(cible!.periodeId, saisie.trim()),
    onSuccess: (resultat) => {
      toast.success(`${resultat.cible} supprimé (${nombre(resultat.total)} ligne(s) au total).`);
      // Toutes les données SOF peuvent avoir changé : tout est relu à la prochaine lecture.
      void queryClient.invalidateQueries({ queryKey: CLE_RACINE_SOF });
      onSupprime(cible!, resultat);
      fermer();
    },
    onError: (e) => toast.error(e instanceof Error ? e.message : "Suppression impossible."),
  });

  function fermer() {
    setSaisie("");
    onClose();
  }

  const attendue = apercu.data?.confirmation_attendue ?? null;
  const confirmee = attendue !== null && saisie.trim() === attendue;
  const lignes = (apercu.data?.impact ?? []).filter((l) => l.nombre > 0);
  const titre =
    cible?.type === "mois"
      ? `Supprimer le mois ${String(cible.mois).padStart(2, "0")}/${cible.annee}`
      : `Supprimer l'exercice ${cible?.annee ?? ""}`;

  return (
    <Dialog open={ouvert} onOpenChange={(v) => (!v ? fermer() : undefined)}>
      <DialogContent className="gap-0 overflow-hidden p-0 sm:max-w-[460px]">
        <DialogHeader className="border-b border-[#fecaca] bg-[#fef2f2] px-4 py-3.5 text-left">
          <DialogTitle className="flex items-center gap-2 text-[16px] font-semibold text-[#991b1b]">
            <AlertTriangle className="size-4" />
            {titre}
          </DialogTitle>
          <DialogDescription className="text-[12.5px] leading-relaxed text-[#7f1d1d]">
            Suppression définitive : {cible?.type === "mois" ? "le mois" : "l'exercice, ses mois"} et toutes les
            données rattachées seront effacés. Elles ne pourront pas être récupérées.
          </DialogDescription>
        </DialogHeader>

        <div className="flex flex-col gap-3 px-4 py-4">
          {apercu.isPending ? (
            <p className="flex items-center gap-2 text-[12.5px] text-muted-foreground">
              <Loader2 className="size-3.5 animate-spin" />
              Calcul de ce qui sera supprimé…
            </p>
          ) : apercu.isError ? (
            <p className="text-[12.5px] text-[#991b1b]">
              {apercu.error instanceof Error ? apercu.error.message : "Aperçu impossible."}
            </p>
          ) : (
            <>
              <div className="max-h-56 overflow-y-auto rounded-md border border-[#e2e8f0]">
                <table className="w-full text-[12.5px]">
                  <tbody>
                    {lignes.map((l) => (
                      <tr key={l.table} className="border-b border-[#f1f5f9] last:border-0">
                        <td className="px-3 py-1.5 text-[#334155]">{l.libelle}</td>
                        <td className="px-3 py-1.5 text-right font-semibold tabular-nums text-[#0f172a]">
                          {nombre(l.nombre)}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
              <p className="text-[12px] text-[#64748b]">
                Total : <span className="font-semibold tabular-nums text-[#0f172a]">{nombre(apercu.data?.total ?? 0)}</span>{" "}
                ligne(s), sans compter les lignes des lots importés.
              </p>
              <label className="flex flex-col gap-1.5">
                <span className="text-[12.5px] font-semibold text-[#334155]">
                  Tapez « <span className="font-mono">{attendue}</span> » pour confirmer
                </span>
                <input
                  value={saisie}
                  onChange={(e) => setSaisie(e.target.value)}
                  aria-label="Confirmation de la suppression"
                  autoComplete="off"
                  className="h-9 rounded-md border border-[#fca5a5] bg-white px-2.5 font-mono text-[13px] outline-none focus:border-[#dc2626] focus:ring-2 focus:ring-[rgba(220,38,38,.12)]"
                />
              </label>
            </>
          )}
        </div>

        <DialogFooter className="border-t border-[#e2e8f0] bg-[#f8fafc] px-4 py-3 sm:justify-end">
          <Button type="button" variant="outline" onClick={fermer} className="h-9">
            Annuler
          </Button>
          <Button
            type="button"
            disabled={!confirmee || suppression.isPending}
            onClick={() => suppression.mutate()}
            className="h-9 gap-1.5 bg-[#dc2626] text-white hover:bg-[#b91c1c]"
          >
            {suppression.isPending ? <Loader2 className="size-3.5 animate-spin" /> : <Trash2 className="size-3.5" />}
            Supprimer définitivement
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
