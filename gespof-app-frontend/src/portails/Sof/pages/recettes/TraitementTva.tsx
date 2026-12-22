import { useCallback, useState } from "react";
import { Link, useSearchParams } from "react-router-dom";
import { useQuery } from "@tanstack/react-query";
import { AlertTriangle, Calculator, CircleCheck, Info, Loader2, Lock, Play, RotateCcw } from "lucide-react";
import { toast } from "sonner";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { SofUniteSeg } from "@/portails/Sof/components/SofUniteSeg";
import { GespofLoader } from "@/shared/components/GespofLoader";
import { useContexteRequetesSof } from "@/portails/Sof/hooks/useContexteRequetesSof";
import { useExtractionAutomatique, useSuiviExtraction } from "@/portails/Sof/hooks/useExtractionMois";
import { useAuth } from "@/shared/hooks/use-auth";
import { cn } from "@/shared/lib/utils";
import { formaterSelonUnite, UNITE_MONTANT_DEFAUT, type UniteMontant } from "@/portails/Sof/lib/unite-montant";
import type { ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";
import {
  optionsReglementsTva,
  optionsSyntheseTva,
  useCloturerTva,
  useDeciderTva,
  useExtraireTva,
  type AlerteTva,
  type FiltresTva,
  type SyntheseTva,
} from "@/portails/Sof/api/recettes/traitement-tva";
import { ListeMandatsTva } from "@/portails/Sof/components/recettes-tva/MandatsTva";
import { RestesAPayerTva } from "@/portails/Sof/components/recettes-tva/RestesAPayerTva";
import { BarreOnglets, Chargement, DialogConfirmation, Pagination, Recherche, SansExtraction, Section, Vide } from "@/portails/Sof/components/traitement-recettes/elements";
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

type Onglet = "synthese" | "appariement" | "reglements" | "restes";

const ONGLETS: Array<{ id: Onglet; libelle: string }> = [
  { id: "synthese", libelle: "Synthèse" },
  { id: "appariement", libelle: "Mandats DC ↔ règlements IG" },
  { id: "reglements", libelle: "Règlements IG sans mandat" },
  { id: "restes", libelle: "Restes à payer" },
];

const MOIS = ["janvier", "février", "mars", "avril", "mai", "juin", "juillet", "août", "septembre", "octobre", "novembre", "décembre"];

type AllerVers = (onglet: Onglet, filtres?: FiltresTva) => void;

/**
 * Recettes › TVA › Traitement du mois : remboursements de TVA, du 1er janvier à la date de fin de la
 * barre du haut. Extraction Oracle, vérification des appariements, clôture mois par mois.
 */
export default function TraitementTva() {
  const contexte = useContexteRequetesSof();
  const { hasAnyRole } = useAuth();
  const estChef = hasAnyRole(["CHEF_SOF"]);
  const [parametres, setParametres] = useSearchParams();
  const onglet: Onglet = ONGLETS.find((o) => o.id === parametres.get("onglet"))?.id ?? "synthese";
  const [unite, setUnite] = useState<UniteMontant>(UNITE_MONTANT_DEFAUT);
  /** Filtres demandés par une alerte ou un statut ; la clé remonte la liste. */
  const [demande, setDemande] = useState<{ cle: number; filtres: FiltresTva }>({ cle: 0, filtres: {} });
  const suivi = useSuiviExtraction("tva", contexte);
  const [cloture, setCloture] = useState(false);

  const synthese = useQuery(optionsSyntheseTva(contexte));
  const execution = synthese.data?.execution ?? null;
  const annee = contexte.fin?.slice(0, 4) ?? "";
  const mois = Number(contexte.fin?.slice(5, 7) ?? 0);
  const clotureFaite = execution !== null && mois <= execution.mois_cloture;

  const extraire = useExtraireTva(contexte, suivi.surProgression);
  const cloturer = useCloturerTva(contexte);
  const decider = useDeciderTva(contexte);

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
        toast.success(
          extraction
            ? `${extraction.mandats.toLocaleString("fr-FR")} mandat(s) lus jusqu’au ${dateFr(extraction.date_situation)} · décisions conservées.`
            : "Extraction terminée.",
        );
      },
    );
  }

  // Rien dans PostgreSQL pour cette période : charger depuis Oracle, sans attendre un clic.
  const raisonSansExtraction = useExtractionAutomatique({
    domaine: "tva",
    contexte,
    aCharger: estChef && synthese.isSuccess && execution === null,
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
        description={`Remboursements de TVA du 01/01/${annee} au ${dateFr(contexte.fin)} : mandats DC retrouvés dans les règlements IG.`}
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
              <button type="button" className={BOUTON} disabled={!execution || clotureFaite || occupe} onClick={() => setCloture(true)}>
                <Lock size={16} />
                {clotureFaite ? "Clôturé" : "Clôturer"}
              </button>
            </div>
          ) : null
        }
        onglets={
          <BarreOnglets
            nom="Traitement des remboursements de TVA"
            onglets={ONGLETS}
            actif={onglet}
            onChange={(id) => allerVers(id)}
            fin={<SofUniteSeg value={unite} onChange={setUnite} />}
          />
        }
      />

      <Bandeau synthese={synthese.data} progression={suivi.progression} erreur={suivi.erreur} />

      <div role="tabpanel">
        {synthese.isPending ? (
          <Chargement />
        ) : synthese.isError ? (
          <Vide>{messageErreur(synthese.error)}</Vide>
        ) : !execution ? (
          <SansExtraction message={synthese.data.message} chargement={suivi.progression !== null} estChef={estChef} raison={raisonSansExtraction} />
        ) : onglet === "synthese" ? (
          <OngletSynthese synthese={synthese.data} unite={unite} allerVers={allerVers} />
        ) : onglet === "appariement" ? (
          <ListeMandatsTva key={demande.cle} contexte={contexte} unite={unite} modifiable={estChef} filtresInitiaux={demande.filtres} />
        ) : onglet === "reglements" ? (
          <OngletReglements contexte={contexte} unite={unite} />
        ) : (
          <RestesAPayerTva contexte={contexte} unite={unite} />
        )}
      </div>

      {cloture ? (
        <DialogConfirmation
          titre={`Clôturer jusqu’à ${MOIS[mois - 1]} ${annee} ?`}
          description="Les montants reportés dans la SROT pour ces mois ne changeront plus, et leurs mandats ne pourront plus être corrigés. Les mois suivants restent ouverts."
          bouton="Clôturer"
          onConfirmer={async () => {
            await cloturer.mutateAsync();
            toast.success(`Clôturé jusqu’à ${MOIS[mois - 1]} ${annee}.`);
          }}
          onFermer={() => setCloture(false)}
        />
      ) : null}
    </div>
  );
}

// ------------------------------------------------------------------ bandeau d'état

function Bandeau({ synthese, progression, erreur }: { synthese: SyntheseTva | undefined; progression: string | null; erreur: string | null }) {
  if (progression) {
    return (
      <div className="flex flex-col items-center gap-2 rounded-lg border border-[#bfdccf] bg-[#f0f7f4] px-4 py-4" aria-busy="true" aria-live="polite">
        <GespofLoader taille="sm" message={progression} />
        <p className="m-0 text-center text-[12.5px] text-[#475569]">L’extraction d’un exercice prend en général moins d’une minute.</p>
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
        Exercice {e.annee} lu jusqu’au {dateFr(e.date_situation)}
      </span>
      <span>
        Extrait le {dateHeureFr(e.extrait_le)}
        {e.extrait_par ? ` par ${e.extrait_par}` : ""}
      </span>
      <span>
        {e.mois_cloture > 0 ? (
          <>
            <Lock size={13} className="mr-1 inline" />
            Clôturé jusqu’à {MOIS[e.mois_cloture - 1]}
            {e.cloture_par ? ` par ${e.cloture_par}` : ""}
          </>
        ) : (
          "Aucun mois clôturé"
        )}
      </span>
    </div>
  );
}

// ------------------------------------------------------------------ Synthèse

function OngletSynthese({ synthese, unite, allerVers }: { synthese: SyntheseTva; unite: UniteMontant; allerVers: AllerVers }) {
  const c = synthese.conservation;
  const sansMandat = synthese.reglements_sans_mandat;
  return (
    <div className="@container">
      <div className="grid items-start gap-[18px] @min-[860px]:grid-cols-[minmax(0,1fr)_minmax(340px,1fr)]">
        <div className="flex min-w-0 flex-col gap-[18px]">
          <Section titre="Mandats DC" sousTitre="Montants DC. Seuls les mandats retenus comptent, pour leur montant IG.">
            <div className="overflow-x-auto">
              <table className={TABLE}>
                <thead>
                  <tr className={ENTETE}>
                    <th className={cn(TH, "text-left")}>Statut</th>
                    <th className={cn(TH, "text-right")}>Mandats</th>
                    <th className={cn(TH, "text-right")}>Montant</th>
                  </tr>
                </thead>
                <tbody>
                  {synthese.statuts.map((s) => (
                    <tr key={s.statut} className={LIGNE_SURVOL}>
                      <td className={TD}>
                        {s.nombre > 0 ? (
                          <button
                            type="button"
                            className="text-left font-medium text-[#1e6650] hover:underline"
                            onClick={() => allerVers("appariement", { statut: s.statut })}
                          >
                            {s.libelle}
                          </button>
                        ) : (
                          <span className="text-[#94a3b8]">{s.libelle}</span>
                        )}
                      </td>
                      <td className={cn(TD, "text-right")} style={MONO}>
                        {s.nombre.toLocaleString("fr-FR")}
                      </td>
                      <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                        {formaterSelonUnite(s.montant, unite)}
                      </td>
                    </tr>
                  ))}
                  <tr className={LIGNE_TOTAL}>
                    <td className={TD}>
                      {c.equilibre ? (
                        <span className="flex items-center gap-1.5">
                          <CircleCheck size={15} /> Total DC, équilibré
                        </span>
                      ) : (
                        <span className="flex items-center gap-1.5 text-[#be123c]">
                          <AlertTriangle size={15} /> Total DC, écart de {formaterSelonUnite(c.ecart, unite)}
                        </span>
                      )}
                    </td>
                    <td className={cn(TD, "text-right")} style={MONO}>
                      {synthese.statuts.reduce((n, s) => n + s.nombre, 0).toLocaleString("fr-FR")}
                    </td>
                    <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                      {formaterSelonUnite(c.total_dc, unite)}
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </Section>

          <Section titre="Règlements IG">
            <table className={TABLE}>
              <tbody>
                <tr className={LIGNE_SURVOL}>
                  <td className={TD}>Remboursements retenus, montant IG</td>
                  <td className={cn(TD, "text-right font-semibold whitespace-nowrap")} style={MONO}>
                    {formaterSelonUnite(synthese.retenu_ig, unite)}
                  </td>
                </tr>
                <tr className={LIGNE_SURVOL}>
                  <td className={TD}>
                    {sansMandat.nombre > 0 ? (
                      <button type="button" className="text-left font-medium text-[#1e6650] hover:underline" onClick={() => allerVers("reglements")}>
                        Règlements sans mandat ({sansMandat.nombre.toLocaleString("fr-FR")}), non comptés
                      </button>
                    ) : (
                      "Aucun règlement sans mandat"
                    )}
                  </td>
                  <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                    {formaterSelonUnite(sansMandat.montant, unite)}
                  </td>
                </tr>
              </tbody>
            </table>
          </Section>
        </div>

        <Section titre="À vérifier" sousTitre={synthese.alertes.length === 0 ? "Aucune alerte." : `${synthese.alertes.length} point(s)`}>
          {synthese.alertes.length === 0 ? (
            <p className="m-0 px-4 py-3 text-[13px] text-[#64748b]">Rien à vérifier pour cette période.</p>
          ) : (
            <ul className="m-0 list-none divide-y divide-[#eef2f4] p-0">
              {synthese.alertes.map((a) => (
                <li key={a.genre + a.titre} className="flex flex-wrap items-start justify-between gap-3 px-4 py-3">
                  <div className="flex min-w-0 flex-1 basis-[240px] items-start gap-2.5">
                    {a.information ? (
                      <Info size={16} className="mt-0.5 flex-none text-[#64748b]" />
                    ) : (
                      <AlertTriangle size={16} className={cn("mt-0.5 flex-none", a.bloquante ? "text-[#be123c]" : "text-[#b45309]")} />
                    )}
                    <div className="min-w-0">
                      <div className="text-[13.5px] font-semibold text-[#0f172a]">
                        {a.titre}
                        {a.bloquante ? (
                          <span className="ml-2 rounded bg-[#ffe4e6] px-1.5 py-0.5 text-[11px] font-semibold whitespace-nowrap text-[#be123c]">Bloque la clôture</span>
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
  );
}

function ActionAlerte({ alerte, allerVers }: { alerte: AlerteTva; allerVers: AllerVers }) {
  const mandats = (filtres: FiltresTva) => (
    <button type="button" className={PETIT_BOUTON} onClick={() => allerVers("appariement", filtres)}>
      Voir les mandats
    </button>
  );
  switch (alerte.genre) {
    case "sans_nature":
      return mandats({ alerte: "SANS_NATURE" });
    case "non_retrouve":
      return mandats({ alerte: "INTROUVABLE" });
    case "compensation":
      return mandats({ alerte: "COMPENSATION" });
    case "matricule_different":
      return mandats({ alerte: "MATRICULE_DIFFERENT" });
    case "montant_multiple":
      return mandats({ alerte: "MONTANT_MULTIPLE" });
    case "reglement_sans_mandat":
      return (
        <button type="button" className={PETIT_BOUTON} onClick={() => allerVers("reglements")}>
          Voir les règlements
        </button>
      );
    case "modes":
      return (
        <Link className={PETIT_BOUTON} to="/sof/referentiels/remboursements-tva?onglet=parametres">
          Paramètres
        </Link>
      );
    default:
      return null;
  }
}

// ------------------------------------------------------------------ Règlements IG sans mandat

function OngletReglements({ contexte, unite }: { contexte: ContexteRequetesSof; unite: UniteMontant }) {
  const [filtres, setFiltres] = useState<FiltresTva>({ tri: "montant", ordre: "desc", page: 1, par_page: 25 });
  const requete = useQuery(optionsReglementsTva(contexte, filtres));
  const rechercher = useCallback((recherche: string | undefined) => setFiltres((a) => ({ ...a, recherche, page: 1 })), []);
  return (
    <Section
      titre="Règlements IG sans mandat"
      sousTitre="Règlements du compte de remboursement qu’aucun mandat DC n’explique. Contrôle seulement : ils ne comptent pas."
      outils={<Recherche valeur={filtres.recherche} onChange={rechercher} placeholder="N° de règlement, matricule, nom, montant…" />}
    >
      {requete.isPending ? (
        <Chargement compact />
      ) : requete.isError ? (
        <Vide>{messageErreur(requete.error)}</Vide>
      ) : requete.data.lignes.length === 0 ? (
        <p className="m-0 px-4 py-8 text-center text-[13px] text-[#64748b]">
          {filtres.recherche ? "Aucun règlement pour cette recherche." : "Chaque règlement IG est expliqué par un mandat."}
        </p>
      ) : (
        <>
          <div className="overflow-x-auto">
            <table className={cn(TABLE, "min-w-[640px]")}>
              <thead>
                <tr className={ENTETE}>
                  <th className={cn(TH, "text-left")}>Date</th>
                  <th className={cn(TH, "text-left")}>Règlement</th>
                  <th className={cn(TH, "text-left")}>Poste</th>
                  <th className={cn(TH, "text-left")}>Tiers</th>
                  <th className={cn(TH, "text-right")}>Montant</th>
                </tr>
              </thead>
              <tbody>
                {requete.data.lignes.map((r) => (
                  <tr key={r.id} className={LIGNE_SURVOL}>
                    <td className={TD} style={MONO}>
                      {dateFr(r.d_cpta)}
                    </td>
                    <td className={TD} style={MONO}>
                      {r.n_regl}
                    </td>
                    <td className={TD} style={MONO}>
                      {r.poste}
                    </td>
                    <td className={TD}>
                      {r.tiers ?? "—"} <span className="text-[11.5px] text-[#64748b]">{r.matricule}</span>
                    </td>
                    <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                      {formaterSelonUnite(r.montant, unite)}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <Pagination
            page={requete.data.page}
            pages={requete.data.pages}
            total={requete.data.total}
            parPage={requete.data.par_page}
            chargement={requete.isFetching}
            libelle={<>règlement(s) · {formaterSelonUnite(requete.data.montant, unite)}</>}
            onPage={(page) => setFiltres((a) => ({ ...a, page }))}
            onParPage={(par_page) => setFiltres((a) => ({ ...a, par_page, page: 1 }))}
          />
        </>
      )}
    </Section>
  );
}
