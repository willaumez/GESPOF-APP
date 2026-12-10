import { useCallback, useMemo } from "react";
import { useQueryClient } from "@tanstack/react-query";
import { FraicheurSources } from "@/portails/Sof/components/FraicheurSources";
import { SofEtatTablePage } from "@/portails/Sof/components/SofEtatTablePage";
import { clesSrot } from "@/portails/Sof/api/srot/keys";
import { useSituationSrotQuery } from "@/portails/Sof/api/srot/queries";
import { useToastErreurRequete } from "@/shared/hooks/useToastErreurRequete";

export default function Page() {
  const queryClient = useQueryClient();
  const requete = useSituationSrotQuery();
  useToastErreurRequete(requete.error, "Chargement impossible.");

  const lignes = useMemo(
    () =>
      (requete.data?.lignes ?? []).map((l) => ({
        code: l.id,
        libelle: l.libelle,
        cumul_precedent: Number(l.cumul_precedent) || 0,
        mois: Number(l.mois) || 0,
        cumul: Number(l.cumul) || 0,
        _niveau: l.niveau,
        _fw: l.niveau === 0 || l.section ? 1 : 0,
      })),
    [requete.data],
  );

  const p = requete.data?.periode;
  const sousTitre = p
    ? `Exercice ${p.exercice_annee} · mois ${p.mois} · FCFA · ${requete.data?.lignes.length ?? 0} lignes`
    : undefined;

  // Sources mises à jour (synchronisation Oracle) : toute la situation SROT est à relire.
  const apresMiseAJour = useCallback(() => {
    void queryClient.invalidateQueries({ queryKey: clesSrot.racine });
  }, [queryClient]);

  return (
    <div className="flex flex-col gap-4">
      <FraicheurSources onApresMiseAJour={apresMiseAJour} />
      <SofEtatTablePage
        config={{
          // Chargement initial seulement : un rafraîchissement garde le tableau affiché.
          chargement: requete.isLoading,
          titre: "Situation résumée",
          description:
            "De la balance d'entrée à l'équilibre de trésorerie (SPEC §8.2).",
          remplace: "RD Synthèse Analyse · SROT · srot-situation",
          colonnes: [
            { key: "code", label: "Code", mono: true, width: "80px" },
            { key: "libelle", label: "Rubrique" },
            {
              key: "cumul_precedent",
              label: "Cumul fin mois préc.",
              align: "r",
              montant: true,
            },
            { key: "mois", label: "Mois", align: "r", montant: true },
            { key: "cumul", label: "Cumul à date", align: "r", montant: true },
          ],
          lignes,
          sousTitre,
        }}
      />
    </div>
  );
}
