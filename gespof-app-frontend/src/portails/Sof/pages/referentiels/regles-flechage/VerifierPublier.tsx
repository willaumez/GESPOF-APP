import { useState } from "react";
import { useQuery } from "@tanstack/react-query";
import { Loader2 } from "lucide-react";
import { toast } from "sonner";
import type { ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";
import { optionsBrouillonFlechage, useMutationsBrouillonFlechage } from "@/portails/Sof/api/referentiels/queries";
import { simulerBrouillon } from "@/portails/Sof/api/referentiels/regles-flechage";
import { GespofLoader } from "@/shared/components/GespofLoader";
import { Dialog, DialogContent, DialogHeader, DialogTitle } from "@/shared/components/ui/dialog";
import { EffetModification } from "./EffetModification";
import { dateFrancaise } from "./libelles";
import { BOUTON, BOUTON_PRINCIPAL, CHAMP } from "./styles";

/**
 * « Vérifier et publier » (Chef SOF) : les modifications en phrases, leur effet par type
 * d'opération, puis la date d'effet (1er jour du mois suivant par défaut) et le motif.
 */
export function VerifierPublier({
  ouvert,
  onFermer,
  contexte,
}: {
  ouvert: boolean;
  onFermer: () => void;
  contexte: ContexteRequetesSof;
}) {
  return (
    <Dialog open={ouvert} onOpenChange={(o) => (o ? null : onFermer())}>
      <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-[760px]">
        {ouvert ? <Contenu onFermer={onFermer} contexte={contexte} /> : null}
      </DialogContent>
    </Dialog>
  );
}

function Contenu({ onFermer, contexte }: { onFermer: () => void; contexte: ContexteRequetesSof }) {
  const brouillon = useQuery(optionsBrouillonFlechage(contexte, true));
  const ref = { periodeId: contexte.periodeId, date: contexte.fin };
  const effet = useQuery({
    queryKey: ["sof", "referentiels", "flechage", contexte, "effet-brouillon"],
    queryFn: ({ signal }) => simulerBrouillon({ effet: true }, ref, { signal }),
    retry: false,
  });
  const mutations = useMutationsBrouillonFlechage(contexte);
  const proposee = brouillon.data?.brouillon?.date_effet_proposee ?? "";
  const [dateEffet, setDateEffet] = useState<string | null>(null);
  const [motif, setMotif] = useState("");
  const date = dateEffet ?? proposee;

  async function publier() {
    try {
      const res = await mutations.publier.mutateAsync({ date_effet: date, motif: motif.trim() });
      toast.success(`Règles publiées : en vigueur à partir du ${dateFrancaise(res.date_effet)}.`);
      onFermer();
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Publication impossible.");
    }
  }

  const modifications = brouillon.data?.brouillon?.modifications ?? [];

  return (
    <>
      <DialogHeader>
        <DialogTitle>Vérifier et publier</DialogTitle>
      </DialogHeader>

      {brouillon.isPending ? (
        <GespofLoader taille="sm" message="Lecture du brouillon…" />
      ) : (
        <div>
          <p className="mb-1.5 font-semibold">Modifications du brouillon :</p>
          {modifications.length === 0 ? (
            <p className="text-[14px] text-[#64748b]">Aucune modification.</p>
          ) : (
            <ul className="list-disc pl-5 text-[14.5px]">
              {modifications.map((m, i) => (
                <li key={`${m.table}-${m.cle ?? i}`}>{m.phrase}</li>
              ))}
            </ul>
          )}
        </div>
      )}

      <div>
        <p className="mb-1.5 font-semibold">Effet :</p>
        {effet.isPending ? (
          <GespofLoader taille="sm" message="Calcul de l'effet sur les cas de test et les opérations réelles…" />
        ) : effet.data?.effet ? (
          <EffetModification effet={effet.data.effet} />
        ) : (
          <p className="text-[14px] text-[#b4441f]">{effet.error instanceof Error ? effet.error.message : "Effet indisponible."}</p>
        )}
      </div>

      <div className="grid gap-3 sm:grid-cols-[220px_minmax(0,1fr)]">
        <label className="block">
          <span className="mb-1 block font-semibold">À partir de quelle date ?</span>
          <input type="date" className={CHAMP} value={date} onChange={(e) => setDateEffet(e.target.value)} />
          <span className="mt-1 block text-[13px] text-[#64748b]">Les opérations datées d'avant gardent les règles actuelles.</span>
        </label>
        <label className="block">
          <span className="mb-1 block font-semibold">Motif de la modification</span>
          <input
            className={CHAMP}
            value={motif}
            placeholder="ex. Nouvelle catégorie Fonds de Garantie (note SOF n° …)"
            onChange={(e) => setMotif(e.target.value)}
          />
        </label>
      </div>

      <div className="flex flex-wrap gap-2">
        <button
          type="button"
          className={BOUTON_PRINCIPAL}
          onClick={() => void publier()}
          disabled={mutations.publier.isPending || !date || motif.trim() === "" || modifications.length === 0}
        >
          {mutations.publier.isPending ? <Loader2 size={15} className="animate-spin" /> : null}
          Publier
        </button>
        <button type="button" className={BOUTON} onClick={onFermer}>
          Revenir
        </button>
      </div>
    </>
  );
}
