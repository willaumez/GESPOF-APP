import { useState } from "react";
import { Link, useSearchParams } from "react-router-dom";
import { useQuery } from "@tanstack/react-query";
import { AlertTriangle, Calculator, CircleCheck, Loader2, Lock, Play, RotateCcw, Settings2 } from "lucide-react";
import { toast } from "sonner";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { SofUniteSeg } from "@/portails/Sof/components/SofUniteSeg";
import { GespofLoader } from "@/shared/components/GespofLoader";
import { useContexteRequetesSof } from "@/portails/Sof/hooks/useContexteRequetesSof";
import { useExtractionAutomatique, useSuiviExtraction } from "@/portails/Sof/hooks/useExtractionMois";
import { useAuth } from "@/shared/hooks/use-auth";
import { cn } from "@/shared/lib/utils";
import { formaterSelonUnite, UNITE_MONTANT_DEFAUT, type UniteMontant } from "@/portails/Sof/lib/unite-montant";
import {
  optionsSyntheseCorrespondants,
  useCloturerCorrespondants,
  useDeciderCorrespondants,
  useExtraireCorrespondants,
  type AlerteCorrespondants,
  type FiltresMontants,
  type SyntheseCorrespondants,
  type SyntheseSens,
} from "@/portails/Sof/api/recettes/traitement-correspondants";
import { AvisSource } from "@/portails/Sof/components/recettes-correspondants/AvisSource";
import { ListeComptesAClasser } from "@/portails/Sof/components/recettes-correspondants/ComptesAClasser";
import { DialogReglages } from "@/portails/Sof/components/recettes-correspondants/DialogReglages";
import { ListeMontantsCorrespondants } from "@/portails/Sof/components/recettes-correspondants/MontantsCorrespondants";
import { nomMois } from "@/portails/Sof/components/recettes-correspondants/commun";
import { BarreOnglets, Chargement, DialogConfirmation, SansExtraction, Section, Vide } from "@/portails/Sof/components/traitement-recettes/elements";
import {
  BOUTON,
  BOUTON_VERT,
  ENTETE,
  LIGNE_SURVOL,
  LIGNE_TOTAL,
  MONO,
  PETIT_BOUTON,
  TABLE,
  TD,
  TH,
  dateFr,
  dateHeureFr,
  messageErreur,
  nul,
} from "@/portails/Sof/components/traitement-recettes/styles";

type Onglet = "synthese" | "montants" | "a-classer";

const ONGLETS: Array<{ id: Onglet; libelle: string }> = [
  { id: "synthese", libelle: "Synthèse" },
  { id: "montants", libelle: "Montants" },
  { id: "a-classer", libelle: "Comptes à classer" },
];

type AllerVers = (onglet: Onglet, filtres?: FiltresMontants) => void;

/**
 * Recettes › Correspondants › Traitement du mois : recettes et dépenses des correspondants, du 1er
 * janvier à la date de fin de la barre du haut. Extraction, classement des comptes, clôture.
 */
export default function TraitementCorrespondants() {
  const contexte = useContexteRequetesSof();
  const { hasAnyRole } = useAuth();
  const estChef = hasAnyRole(["CHEF_SOF"]);
  const [parametres, setParametres] = useSearchParams();
  const onglet: Onglet = ONGLETS.find((o) => o.id === parametres.get("onglet"))?.id ?? "synthese";
  const [unite, setUnite] = useState<UniteMontant>(UNITE_MONTANT_DEFAUT);
  /** Filtres demandés par une alerte ou un statut ; la clé remonte la liste. */
  const [demande, setDemande] = useState<{ cle: number; filtres: FiltresMontants }>({ cle: 0, filtres: {} });
  const suivi = useSuiviExtraction("correspondants", contexte);
  const [dialogue, setDialogue] = useState<"cloture" | "reglages" | null>(null);

  const synthese = useQuery(optionsSyntheseCorrespondants(contexte));
  const execution = synthese.data?.execution ?? null;
  const annee = contexte.fin?.slice(0, 4) ?? "";
  const mois = Number(contexte.fin?.slice(5, 7) ?? 0);
  const clotureFaite = execution !== null && mois <= execution.mois_cloture;
  const doubles = synthese.data?.alertes.filter((a) => a.genre === "double_suivi") ?? [];
  const aClasser = synthese.data?.alertes.find((a) => a.genre === "a_classer")?.nombre ?? 0;

  const extraire = useExtraireCorrespondants(contexte, suivi.surProgression);
  const cloturer = useCloturerCorrespondants(contexte);
  const decider = useDeciderCorrespondants(contexte);

  const allerVers: AllerVers = (id, filtres = {}) => {
    setDemande((d) => ({ cle: d.cle + 1, filtres }));
    const p = new URLSearchParams(parametres);
    p.set("onglet", id);
    setParametres(p, { replace: true });
  };

  function lancerExtraction() {
    return suivi.executer(
      () => extraire.mutateAsync(),
      ({ extraction }) => {
        const lus = extraction?.mois_lus.map(nomMois).join(", ");
        toast.success(
          extraction && lus
            ? `Lu : ${lus} · ${extraction.operations.toLocaleString("fr-FR")} opération(s). Décisions conservées.`
            : "Extraction terminée.",
        );
        const modifies = extraction?.ecarts_srot.length ?? 0;
        if (modifies > 0) toast.info(`${modifies} montant(s) de la SROT ont changé.`);
      },
    );
  }

  // Mois affiché absent de PostgreSQL : le charger depuis Oracle, sans attendre un clic.
  const raisonSansExtraction = useExtractionAutomatique({
    domaine: "correspondants",
    contexte,
    aCharger: estChef && synthese.isSuccess && (execution === null || (!execution.mois_affiche_lu && !clotureFaite)),
    lancer: () => void lancerExtraction(),
  });

  async function recalculer() {
    try {
      toast.success((await decider.mutateAsync({ action: "recalculer" })).message);
    } catch (e) {
      toast.error(messageErreur(e));
    }
  }

  const occupe = extraire.isPending || decider.isPending;

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        title="Traitement du mois"
        description={`Correspondants, recettes et dépenses, du 01/01/${annee} au ${dateFr(contexte.fin)}.`}
        actions={
          estChef ? (
            <div className="flex flex-wrap gap-2">
              {synthese.data?.a_recalculer ? (
                <button type="button" className={BOUTON} disabled={occupe} onClick={() => void recalculer()}>
                  {decider.isPending ? <Loader2 size={16} className="animate-spin" /> : <Calculator size={16} />}
                  Recalculer
                </button>
              ) : null}
              <button type="button" className={BOUTON_VERT} disabled={occupe || !contexte.fin} onClick={() => void lancerExtraction()}>
                {extraire.isPending ? <Loader2 size={16} className="animate-spin" /> : execution ? <RotateCcw size={16} /> : <Play size={16} />}
                {execution ? "Relancer" : "Extraire"}
              </button>
              <button type="button" className={BOUTON} disabled={!execution || clotureFaite || occupe} onClick={() => setDialogue("cloture")}>
                <Lock size={16} />
                {clotureFaite ? "Clôturé" : "Clôturer"}
              </button>
              <button type="button" className={BOUTON} onClick={() => setDialogue("reglages")}>
                <Settings2 size={16} />
                Réglages
              </button>
            </div>
          ) : null
        }
        onglets={
          <BarreOnglets
            nom="Traitement des correspondants"
            onglets={ONGLETS.map((o) => (o.id === "a-classer" && aClasser > 0 ? { ...o, libelle: `${o.libelle} (${aClasser})` } : o))}
            actif={onglet}
            onChange={(id) => allerVers(id)}
            fin={<SofUniteSeg value={unite} onChange={setUnite} />}
          />
        }
      />

      <Bandeau synthese={synthese.data} progression={suivi.progression} erreur={suivi.erreur} mois={mois} raison={raisonSansExtraction} />
      <AvisSource execution={execution} />

      <div role="tabpanel">
        {synthese.isPending ? (
          <Chargement />
        ) : synthese.isError ? (
          <Vide>{messageErreur(synthese.error)}</Vide>
        ) : !execution ? (
          <SansExtraction message={synthese.data.message} chargement={suivi.progression !== null} estChef={estChef} raison={raisonSansExtraction} />
        ) : onglet === "synthese" ? (
          <OngletSynthese synthese={synthese.data} unite={unite} allerVers={allerVers} />
        ) : onglet === "montants" ? (
          <ListeMontantsCorrespondants key={demande.cle} contexte={contexte} unite={unite} modifiable={estChef} filtresInitiaux={demande.filtres} />
        ) : (
          <ListeComptesAClasser contexte={contexte} unite={unite} modifiable={estChef} />
        )}
      </div>

      {dialogue === "cloture" ? (
        <DialogConfirmation
          titre={`Clôturer jusqu’à ${nomMois(mois)} ${annee} ?`}
          description={
            <>
              Les montants reportés dans la SROT pour ces mois ne changeront plus, et ne pourront plus être écartés. Les mois suivants restent
              ouverts.
              {doubles.length > 0 ? ` À vérifier avant : ${doubles.map((d) => d.titre).join(" ; ")}.` : ""}
            </>
          }
          bouton="Clôturer"
          engagement={doubles.length > 0 ? "J’ai vérifié qu’il n’y a pas de double comptage" : undefined}
          onConfirmer={async () => {
            await cloturer.mutateAsync({ double_comptage_verifie: doubles.length > 0 });
            toast.success(`Clôturé jusqu’à ${nomMois(mois)} ${annee}.`);
          }}
          onFermer={() => setDialogue(null)}
        />
      ) : null}
      {dialogue === "reglages" ? <DialogReglages onFermer={() => setDialogue(null)} /> : null}
    </div>
  );
}

// ------------------------------------------------------------------ bandeau d'état

function Bandeau({
  synthese,
  progression,
  erreur,
  mois,
  raison,
}: {
  synthese: SyntheseCorrespondants | undefined;
  progression: string | null;
  erreur: string | null;
  mois: number;
  raison: string | null;
}) {
  if (progression) {
    return (
      <div className="flex flex-col items-center gap-2 rounded-lg border border-[#bfdccf] bg-[#f0f7f4] px-4 py-4" aria-busy="true" aria-live="polite">
        <GespofLoader taille="sm" message={progression} />
        <p className="m-0 text-center text-[12.5px] text-[#475569]">
          Comptez environ quatre minutes par mois à lire. Vous pouvez quitter la page : chaque mois lu est enregistré.
        </p>
      </div>
    );
  }
  if (erreur) {
    return (
      <div role="alert" className="rounded-lg border border-[#fca5a5] bg-[#fef2f2] px-4 py-3">
        <p className="m-0 text-[13.5px] font-semibold text-[#991b1b]">Extraction impossible</p>
        <p className="m-0 mt-1 text-[12.5px] leading-relaxed text-[#b91c1c]">{erreur}</p>
      </div>
    );
  }
  const e = synthese?.execution;
  if (!e) return null;
  return (
    <div className="flex flex-wrap items-center gap-x-4 gap-y-1 rounded-lg border border-[#e2e8f0] bg-white px-4 py-2.5 text-[12.5px] text-[#475569]">
      <span className="font-semibold text-[#0f172a]">
        Exercice {e.annee}, {e.mois_lus.length} mois lu(s)
      </span>
      <span>Source : {e.source_libelle}</span>
      <span>
        Extrait le {dateHeureFr(e.extrait_le)}
        {e.extrait_par ? ` par ${e.extrait_par}` : ""}
      </span>
      <span>
        {e.mois_cloture > 0 ? (
          <>
            <Lock size={13} className="mr-1 inline" />
            Clôturé jusqu’à {nomMois(e.mois_cloture)}
            {e.cloture_par ? ` par ${e.cloture_par}` : ""}
          </>
        ) : (
          "Aucun mois clôturé"
        )}
      </span>
      {!e.mois_affiche_lu && mois > e.mois_cloture ? (
        <span className="font-semibold text-[#b45309]">
          Le mois de {nomMois(mois)} n’est pas encore lu en entier. {raison}
        </span>
      ) : null}
    </div>
  );
}

// ------------------------------------------------------------------ Synthèse

function OngletSynthese({ synthese, unite, allerVers }: { synthese: SyntheseCorrespondants; unite: UniteMontant; allerVers: AllerVers }) {
  // « Montants non encore confirmés » est déjà dit par le bandeau de la page.
  const alertes = synthese.alertes.filter((a) => a.genre !== "source_non_confirmee");
  return (
    <div className="@container">
      <div className="grid items-start gap-[18px] @min-[860px]:grid-cols-2">
        {synthese.sens.map((s) => (
          <TableauSens key={s.sens} s={s} unite={unite} allerVers={allerVers} />
        ))}
        <div className="col-span-full">
          <Section titre="À vérifier" sousTitre={alertes.length === 0 ? "Aucune alerte." : `${alertes.length} point(s)`}>
            {alertes.length === 0 ? (
              <p className="m-0 px-4 py-3 text-[13px] text-[#64748b]">Rien à vérifier pour cette période.</p>
            ) : (
              <ul className="m-0 list-none divide-y divide-[#eef2f4] p-0">
                {alertes.map((a) => (
                  <li key={a.genre + a.titre} className="flex flex-wrap items-start justify-between gap-3 px-4 py-3">
                    <div className="flex min-w-0 flex-1 basis-[240px] items-start gap-2.5">
                      <AlertTriangle size={16} className={cn("mt-0.5 flex-none", a.bloquante ? "text-[#be123c]" : "text-[#b45309]")} />
                      <div className="min-w-0">
                        <div className="text-[13.5px] font-semibold text-[#0f172a]">
                          {a.titre}
                          {a.bloquante ? (
                            <span className="ml-2 rounded bg-[#ffe4e6] px-1.5 py-0.5 text-[11px] font-semibold whitespace-nowrap text-[#be123c]">
                              Bloque la clôture
                            </span>
                          ) : null}
                        </div>
                        <div className="text-[12.5px] text-[#64748b]">
                          {nul(a.montant) ? "" : `${formaterSelonUnite(a.montant, unite)} · `}
                          {a.detail}
                        </div>
                      </div>
                    </div>
                    <ActionAlerte alerte={a} allerVers={allerVers} />
                  </li>
                ))}
              </ul>
            )}
          </Section>
        </div>
      </div>
    </div>
  );
}

function TableauSens({ s, unite, allerVers }: { s: SyntheseSens; unite: UniteMontant; allerVers: AllerVers }) {
  const c = s.conservation;
  return (
    <Section titre={s.libelle} sousTitre="Seuls les montants retenus vont dans la SROT.">
      <div className="overflow-x-auto">
        <table className={TABLE} aria-label={s.libelle}>
          <thead>
            <tr className={ENTETE}>
              <th className={cn(TH, "text-left")}>Statut</th>
              <th className={cn(TH, "text-right")}>Comptes</th>
              <th className={cn(TH, "text-right")}>Montant</th>
            </tr>
          </thead>
          <tbody>
            {s.statuts.map((x) => (
              <tr key={x.statut} className={LIGNE_SURVOL}>
                <td className={TD}>
                  {x.nombre > 0 ? (
                    <button
                      type="button"
                      className="text-left font-medium text-[#1e6650] hover:underline"
                      onClick={() => allerVers("montants", { sens: s.sens, statut: x.statut })}
                    >
                      {x.libelle}
                    </button>
                  ) : (
                    <span className="text-[#94a3b8]">{x.libelle}</span>
                  )}
                </td>
                <td className={cn(TD, "text-right")} style={MONO}>
                  {x.comptes.toLocaleString("fr-FR")}
                </td>
                <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                  {formaterSelonUnite(x.montant, unite)}
                </td>
              </tr>
            ))}
            <tr className={LIGNE_TOTAL}>
              <td className={TD} colSpan={2}>
                {c.equilibre ? (
                  <span className="flex items-center gap-1.5">
                    <CircleCheck size={15} /> Total extrait, équilibré
                  </span>
                ) : (
                  <span className="flex items-center gap-1.5 text-[#be123c]">
                    <AlertTriangle size={15} /> Total extrait, écart de {formaterSelonUnite(c.ecart, unite)}
                  </span>
                )}
              </td>
              <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                {formaterSelonUnite(s.extrait, unite)}
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </Section>
  );
}

function ActionAlerte({ alerte, allerVers }: { alerte: AlerteCorrespondants; allerVers: AllerVers }) {
  switch (alerte.genre) {
    case "a_classer":
      return (
        <button type="button" className={PETIT_BOUTON} onClick={() => allerVers("a-classer")}>
          Classer les comptes
        </button>
      );
    case "double_suivi":
      return (
        <span className="flex flex-wrap gap-2">
          {/* Le titre commence par le compte : « 4663-218 est aussi suivi dans … ». */}
          <button type="button" className={PETIT_BOUTON} onClick={() => allerVers("montants", { q: alerte.titre.split(" ")[0], statut: "RETENU" })}>
            Voir les montants
          </button>
          <Link className={PETIT_BOUTON} to="/sof/referentiels/correspondants?onglet=comptes">
            Référentiel
          </Link>
        </span>
      );
    default:
      return null;
  }
}
