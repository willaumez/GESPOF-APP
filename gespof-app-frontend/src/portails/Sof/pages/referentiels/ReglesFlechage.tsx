import { useState } from "react";
import { Link, useSearchParams } from "react-router-dom";
import { useQuery } from "@tanstack/react-query";
import { toast } from "sonner";
import {
  optionsArbreFlechage,
  optionsCouvertureFlechage,
  optionsParTypeFlechage,
  useMutationsBrouillonFlechage,
} from "@/portails/Sof/api/referentiels/queries";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { SofChargement } from "@/portails/Sof/components/SofTableChargement";
import { useContexteRequetesSof } from "@/portails/Sof/hooks/useContexteRequetesSof";
import type { RegleFlechageSimple, SensFlechage } from "@/portails/Sof/types/regles-flechage.interface";
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from "@/shared/components/ui/alert-dialog";
import { useAuth } from "@/shared/hooks/use-auth";
import { cn } from "@/shared/lib/utils";
import { groupesATraiter } from "./regles-flechage/a-traiter";
import { BandeauEtat } from "./regles-flechage/BandeauEtat";
import { BandeauImpact } from "./regles-flechage/BandeauImpact";
import { EditeurRegle, type EditeurOuvert } from "./regles-flechage/EditeurRegle";
import { ONGLETS, SENS, TEXTES, type OngletSimple } from "./regles-flechage/libelles";
import { TesteurOperation } from "./regles-flechage/TesteurOperation";
import { VerifierPublier } from "./regles-flechage/VerifierPublier";
import { VueATraiter } from "./regles-flechage/VueATraiter";
import { VueParLigne } from "./regles-flechage/VueParLigne";
import { VueParType } from "./regles-flechage/VueParType";

/**
 * Règles de fléchage, pour les agents du SOF : on part de la Nomenclature SROT et on lit, en
 * phrases, quelles opérations arrivent dans chaque ligne. Les règles sont celles des tables de
 * décision en base ; le Chef SOF les modifie par un éditeur guidé qui écrit dans un brouillon,
 * puis publie. L'éditeur technique reste dans « Référentiels paramétrables » (Vue technique).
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
  const [editeur, setEditeur] = useState<EditeurOuvert | null>(null);
  const [verifier, setVerifier] = useState(false);
  const [confirmerAnnulation, setConfirmerAnnulation] = useState(false);

  // Le Chef SOF voit son brouillon (s'il en a un) ; les agents, les règles en vigueur.
  const arbre = useQuery(optionsArbreFlechage(contexte, sens, estChef));
  const parType = useQuery(optionsParTypeFlechage(contexte, sens, estChef));
  const couverture = useQuery(optionsCouvertureFlechage(contexte));
  const mutations = useMutationsBrouillonFlechage(contexte);

  const etat = arbre.data?.etat ?? parType.data?.etat ?? null;
  const surBrouillon = estChef && (etat?.brouillon?.modifications ?? 0) > 0;
  const groupes = groupesATraiter(couverture.data?.couverture, sens);

  async function retirer(regle: RegleFlechageSimple) {
    try {
      await mutations.retirer.mutateAsync({ table: regle.table, cle: regle.cle });
      toast.success("Règle retirée du brouillon.");
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Retrait impossible.");
    }
  }

  async function changerTitre(regle: RegleFlechageSimple, titre: number) {
    try {
      await mutations.modifier.mutateAsync({ table: regle.table, cle: regle.cle, titre });
      toast.success("Titre changé dans le brouillon.");
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Modification impossible.");
    }
  }

  async function changerPrefixeAd(annee: number, prefixe: number) {
    try {
      await mutations.prefixeAd.mutateAsync({ annee, prefixe });
      toast.success(`Année des n° d'AD de l'exercice ${annee} : ${prefixe}.`);
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Enregistrement impossible.");
    }
  }

  async function toutAnnuler() {
    try {
      await mutations.annuler.mutateAsync();
      toast.success("Brouillon abandonné : les règles en vigueur sont inchangées.");
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Annulation impossible.");
    } finally {
      setConfirmerAnnulation(false);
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

      <BandeauImpact estChef={estChef} />

      {etat ? (
        <BandeauEtat
          etat={etat}
          estChef={estChef}
          onAnnuler={() => setConfirmerAnnulation(true)}
          onVerifier={() => setVerifier(true)}
          occupe={mutations.annuler.isPending}
        />
      ) : null}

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
            {o === "traiter" && groupes.length > 0 ? (
              <span className="ml-1.5 inline-block rounded-full bg-[#b4441f] px-[7px] text-[12px] text-white">{groupes.length}</span>
            ) : null}
            </button>
        ))}
      </div>

      <div role="tabpanel" aria-label={ONGLETS[onglet]}>
        {erreur ? (
          <p className="text-[14px] text-[#b4441f]">{erreur instanceof Error ? erreur.message : "Règles indisponibles."}</p>
        ) : onglet === "lignes" ? (
          arbre.data ? (
            <VueParLigne
              arbre={arbre.data}
              selection={selection[sens]}
              onSelection={(code) => setSelection({ ...selection, [sens]: code })}
              estChef={estChef}
              onEnvoyerIci={(code) => setEditeur({ mode: "ajout", saisie: { code } })}
              onChangerLigne={(regle) => setEditeur({ mode: "ligne", regle })}
              onRetirer={(regle) => void retirer(regle)}
            />
          ) : (
            <SofChargement minHeight={200} />
          )
        ) : onglet === "types" ? (
          parType.data ? (
            <VueParType
              vue={parType.data}
              estChef={estChef}
              onAjouter={(type) => setEditeur({ mode: "ajout", saisie: { type: type === "CDEL_CODE" ? undefined : type } })}
              onChangerLigne={(regle) => setEditeur({ mode: "ligne", regle })}
              onRetirer={(regle) => void retirer(regle)}
              onChangerTitre={(regle, titre) => void changerTitre(regle, titre)}
              onChangerPrefixeAd={(annee, prefixe) => void changerPrefixeAd(annee, prefixe)}
              occupe={mutations.modifier.isPending || mutations.prefixeAd.isPending}
            />
          ) : (
            <SofChargement minHeight={200} />
          )
        ) : onglet === "tester" ? (
          <TesteurOperation
            key={sens}
            sens={sens}
            contexte={contexte}
            types={parType.data?.types ?? []}
            arbre={arbre.data}
            surBrouillon={surBrouillon}
          />
        ) : (
          <VueATraiter
            groupes={groupes}
            chargement={couverture.isPending && contexte.periodeId != null}
            erreur={couverture.error instanceof Error ? couverture.error.message : null}
            estChef={estChef}
            onChoisir={(saisie) => setEditeur({ mode: "ajout", saisie })}
          />
        )}
      </div>

      {estChef ? (
        <>
          <EditeurRegle ouvert={editeur} onFermer={() => setEditeur(null)} sens={sens} arbre={arbre.data} contexte={contexte} />
          <VerifierPublier ouvert={verifier} onFermer={() => setVerifier(false)} contexte={contexte} />
          <AlertDialog open={confirmerAnnulation} onOpenChange={setConfirmerAnnulation}>
            <AlertDialogContent>
              <AlertDialogHeader>
                <AlertDialogTitle>Tout annuler ?</AlertDialogTitle>
                <AlertDialogDescription>
                  Les {etat?.brouillon?.modifications ?? 0} modifications du brouillon seront perdues. Les règles en vigueur ne
                  changent pas.
                </AlertDialogDescription>
              </AlertDialogHeader>
              <AlertDialogFooter>
                <AlertDialogCancel>Garder le brouillon</AlertDialogCancel>
                <AlertDialogAction onClick={() => void toutAnnuler()}>Tout annuler</AlertDialogAction>
              </AlertDialogFooter>
            </AlertDialogContent>
          </AlertDialog>
              </>
            ) : null}
    </div>
  );
}
