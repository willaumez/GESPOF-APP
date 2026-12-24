import { useState } from "react";
import { Link, useSearchParams } from "react-router-dom";
import { useQuery } from "@tanstack/react-query";
import { toast } from "sonner";
import {
  optionsArbreFlechage,
  optionsParTypeFlechage,
  useEnregistrerPrefixeAd,
} from "@/portails/Sof/api/referentiels/queries";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { SofChargement } from "@/portails/Sof/components/SofTableChargement";
import { useContexteRequetesSof } from "@/portails/Sof/hooks/useContexteRequetesSof";
import type { SensFlechage } from "@/portails/Sof/types/regles-flechage.interface";
import { useAuth } from "@/shared/hooks/use-auth";
import { cn } from "@/shared/lib/utils";
import { BandeauEtat } from "./regles-flechage/BandeauEtat";
import { ONGLETS, SENS, TEXTES, type OngletSimple } from "./regles-flechage/libelles";
import { TesteurOperation } from "./regles-flechage/TesteurOperation";
import { VueParLigne } from "./regles-flechage/VueParLigne";
import { VueParType } from "./regles-flechage/VueParType";

/**
 * Règles de fléchage, en consultation : on part de la Nomenclature SROT et on lit, en phrases,
 * quelles opérations arrivent dans chaque ligne. Chaque table se modifie dans son référentiel
 * (Règlements sur ordonnances, Crédits délégués, Avances au budget, Correspondants).
 */
export default function ReglesFlechage() {
  const { hasAnyRole, hasRole } = useAuth();
  const estChef = hasAnyRole(["CHEF_SOF"]);
  const estAdministrateur = hasRole("ADMINISTRATEUR");
  const contexte = useContexteRequetesSof();

  const [sens, setSens] = useState<SensFlechage>("D");
  const [parametres] = useSearchParams();
  const ongletDemande = parametres.get("onglet");
  const [onglet, setOnglet] = useState<OngletSimple>(() =>
    ongletDemande && ongletDemande in ONGLETS ? (ongletDemande as OngletSimple) : "lignes",
  );
  const [selection, setSelection] = useState<Record<SensFlechage, string | null>>({ D: null, R: null });

  // Règles en vigueur, pour tous : plus aucune table ne se modifie ici.
  const arbre = useQuery(optionsArbreFlechage(contexte, sens, false));
  const parType = useQuery(optionsParTypeFlechage(contexte, sens, false));
  const prefixeAd = useEnregistrerPrefixeAd();

  const etat = arbre.data?.etat ?? parType.data?.etat ?? null;

  async function changerPrefixeAd(annee: number, prefixe: number) {
    try {
      await prefixeAd.mutateAsync({ annee, prefixe });
      toast.success(`Année des n° d'AD de l'exercice ${annee} : ${prefixe}.`);
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Enregistrement impossible.");
    }
  }

  const erreur = arbre.error ?? parType.error;

  return (
    <div className="flex flex-col gap-4">
      <SofPageHeader
        title="Règles de fléchage"
        description={TEXTES.description}
        actions={
          <div className="flex flex-wrap items-center gap-3">
            <div role="group" aria-label="Sens" className="inline-flex overflow-hidden rounded-[10px] border border-[#e2e8f0]">
              {(Object.keys(SENS) as SensFlechage[]).map((s) => (
            <button
                  key={s}
              type="button"
                  aria-pressed={sens === s}
                  onClick={() => setSens(s)}
              className={cn(
                    "min-h-[40px] px-3.5 text-[14px] font-semibold",
                    sens === s ? "bg-[#2a7f62] text-white" : "bg-white text-[#0f172a]",
                  )}
                >
                  {SENS[s]}
            </button>
              ))}
            </div>
            {estAdministrateur ? (
              <Link
                to="/sof/referentiels/parametrables?nature=TABLE_DECISION"
                className="text-[12.5px] text-[#64748b] underline hover:text-[#1e6650]"
              >
                {TEXTES.vueTechnique}
              </Link>
            ) : null}
          </div>
        }
      />

      {etat ? <BandeauEtat etat={etat} /> : null}

      <div role="tablist" aria-label="Vues des règles" className="flex gap-0.5 overflow-x-auto border-b border-[#e2e8f0] px-2.5">
        {(Object.keys(ONGLETS) as OngletSimple[]).map((o) => (
            <button
            key={o}
              type="button"
            role="tab"
            aria-selected={onglet === o}
            onClick={() => setOnglet(o)}
            className={cn(
              "min-h-[46px] flex-none border-b-[3px] border-transparent px-3 text-[15px] font-medium text-[#64748b]",
              onglet === o && "border-b-[#2a7f62] font-semibold text-[#1e6650]",
            )}
          >
            {ONGLETS[o]}
            </button>
        ))}
      </div>

      <div role="tabpanel" aria-label={ONGLETS[onglet]}>
        {erreur ? (
          <p className="text-[14px] text-[#b4441f]">{erreur instanceof Error ? erreur.message : "Règles indisponibles."}</p>
        ) : onglet === "lignes" ? (
          arbre.data ? (
            <VueParLigne arbre={arbre.data} selection={selection[sens]} onSelection={(code) => setSelection({ ...selection, [sens]: code })} />
          ) : (
            <SofChargement minHeight={200} />
          )
        ) : onglet === "types" ? (
          parType.data ? (
            <VueParType
              vue={parType.data}
              estChef={estChef}
              onChangerPrefixeAd={(annee, prefixe) => void changerPrefixeAd(annee, prefixe)}
              occupe={prefixeAd.isPending}
            />
          ) : (
            <SofChargement minHeight={200} />
          )
        ) : (
          <TesteurOperation key={sens} sens={sens} contexte={contexte} types={parType.data?.types ?? []} arbre={arbre.data} />
        )}
      </div>
    </div>
  );
}
