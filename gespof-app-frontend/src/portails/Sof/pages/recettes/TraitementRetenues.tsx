import { useState, type ReactNode } from "react";
import { Link, useSearchParams } from "react-router-dom";
import { useQuery } from "@tanstack/react-query";
import { AlertTriangle, Calculator, CircleCheck, FileSpreadsheet, Loader2, Lock, Play, RotateCcw, Settings2 } from "lucide-react";
import { toast } from "sonner";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { SofUniteSeg } from "@/portails/Sof/components/SofUniteSeg";
import { useContexteRequetesSof } from "@/portails/Sof/hooks/useContexteRequetesSof";
import { useExtractionAutomatique } from "@/portails/Sof/hooks/useExtractionMois";
import { useAuth } from "@/shared/hooks/use-auth";
import { cn } from "@/shared/lib/utils";
import { formaterSelonUnite, UNITE_MONTANT_DEFAUT, type UniteMontant } from "@/portails/Sof/lib/unite-montant";
import {
  optionsSyntheseRetenues,
  useCloturerRetenues,
  useDeciderRetenues,
  useExtraireRetenues,
  type AlerteRetenues,
  type FiltresMouvements,
  type SyntheseRetenues,
} from "@/portails/Sof/api/recettes/traitement-retenues";
import { ListeAjustementsRetenues } from "@/portails/Sof/components/recettes-retenues/AjustementsRetenues";
import { DialogReglagesRetenues } from "@/portails/Sof/components/recettes-retenues/DialogReglagesRetenues";
import { ListeMouvementsRetenues } from "@/portails/Sof/components/recettes-retenues/MouvementsRetenues";
import { FICHES_COMPTES, REFERENTIEL, nomMois } from "@/portails/Sof/components/recettes-retenues/commun";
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

type Onglet = "synthese" | "mouvements" | "ajustements";

const ONGLETS: Array<{ id: Onglet; libelle: string }> = [
  { id: "synthese", libelle: "Synthèse" },
  { id: "mouvements", libelle: "Mouvements" },
  { id: "ajustements", libelle: "Ajustements" },
];

type AllerVers = (onglet: Onglet, filtres?: FiltresMouvements) => void;

/**
 * Recettes › Retenues pension et CNAMGS › Traitement du mois : mouvements des comptes de retenues lus
 * dans les fiches de comptes, du 1er janvier à la date de fin de la barre du haut ; ajustements ;
 * clôture. Remplace la grille de saisie des dépenses manuelles.
 */
export default function TraitementRetenues() {
  const contexte = useContexteRequetesSof();
  const { hasAnyRole } = useAuth();
  const estChef = hasAnyRole(["CHEF_SOF"]);
  const [parametres, setParametres] = useSearchParams();
  const onglet: Onglet = ONGLETS.find((o) => o.id === parametres.get("onglet"))?.id ?? "synthese";
  const [unite, setUnite] = useState<UniteMontant>(UNITE_MONTANT_DEFAUT);
  /** Filtres demandés par une alerte ou un statut ; la clé remonte la liste. */
  const [demande, setDemande] = useState<{ cle: number; filtres: FiltresMouvements }>({ cle: 0, filtres: {} });
  const [dialogue, setDialogue] = useState<"cloture" | "reglages" | null>(null);
  const [erreurLecture, setErreurLecture] = useState<string | null>(null);

  const synthese = useQuery(optionsSyntheseRetenues(contexte));
  const execution = synthese.data?.execution ?? null;
  const annee = contexte.fin?.slice(0, 4) ?? "";
  const mois = Number(contexte.fin?.slice(5, 7) ?? 0);
  const clotureFaite = execution !== null && mois <= execution.mois_cloture;
  const sourceDisponible = synthese.data?.source.disponible ?? false;

  const extraire = useExtraireRetenues(contexte);
  const cloturer = useCloturerRetenues(contexte);
  const decider = useDeciderRetenues(contexte);

  const allerVers: AllerVers = (id, filtres = {}) => {
    setDemande((d) => ({ cle: d.cle + 1, filtres }));
    const p = new URLSearchParams(parametres);
    p.set("onglet", id);
    setParametres(p, { replace: true });
  };

  async function lireSource() {
    setErreurLecture(null);
    try {
      const { extraction } = await extraire.mutateAsync();
      const reprise = extraction?.reprise?.ajustements ? ` · ${extraction.reprise.ajustements} montant(s) repris de la saisie` : "";
      toast.success(extraction ? `${extraction.mouvements.toLocaleString("fr-FR")} mouvement(s) lus${reprise}.` : "Source lue.");
      if ((extraction?.ignorees ?? 0) > 0) toast.warning(`${extraction?.ignorees} ligne(s) de fiche illisibles (date ou montant), non comptées.`);
    } catch (e) {
      setErreurLecture(messageErreur(e));
    }
  }

  // Période pas lue jusqu'au bout : lire les fiches sans attendre un clic (quelques secondes, sans Oracle).
  const raisonSansLecture = useExtractionAutomatique({
    domaine: "retenues",
    contexte,
    aCharger: estChef && sourceDisponible && synthese.isSuccess && (execution === null || (!execution.periode_lue && !clotureFaite)),
    lancer: () => void lireSource(),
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
        description={`Retenues pension (410) et assurance maladie (420), du 01/01/${annee} au ${dateFr(contexte.fin)}.`}
        actions={
          estChef ? (
            <div className="flex flex-wrap gap-2">
              {synthese.data?.a_recalculer ? (
                <button type="button" className={BOUTON} disabled={occupe} onClick={() => void recalculer()}>
                  {decider.isPending ? <Loader2 size={16} className="animate-spin" /> : <Calculator size={16} />}
                  Recalculer
                </button>
              ) : null}
              <button type="button" className={BOUTON_VERT} disabled={occupe || !contexte.fin || !sourceDisponible} onClick={() => void lireSource()}>
                {extraire.isPending ? <Loader2 size={16} className="animate-spin" /> : execution ? <RotateCcw size={16} /> : <Play size={16} />}
                {execution ? "Relancer" : "Lire la source"}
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
            nom="Traitement des retenues"
            onglets={ONGLETS}
            actif={onglet}
            onChange={(id) => allerVers(id)}
            fin={<SofUniteSeg value={unite} onChange={setUnite} />}
          />
        }
      />

      <Bandeau synthese={synthese.data} lecture={extraire.isPending} erreur={erreurLecture} mois={mois} raison={raisonSansLecture} />

      <div role="tabpanel">
        {synthese.isPending ? (
          <Chargement />
        ) : synthese.isError ? (
          <Vide>{messageErreur(synthese.error)}</Vide>
        ) : onglet === "ajustements" ? (
          <ListeAjustementsRetenues contexte={contexte} unite={unite} modifiable={estChef} />
        ) : !execution ? (
          <SansExtraction message={synthese.data.message} chargement={extraire.isPending} estChef={estChef} raison={raisonSansLecture} />
        ) : onglet === "synthese" ? (
          <OngletSynthese synthese={synthese.data} unite={unite} allerVers={allerVers} />
        ) : (
          <ListeMouvementsRetenues key={demande.cle} contexte={contexte} unite={unite} modifiable={estChef} filtresInitiaux={demande.filtres} />
        )}
      </div>

      {dialogue === "cloture" ? (
        <DialogConfirmation
          titre={`Clôturer jusqu’à ${nomMois(mois)} ${annee} ?`}
          description="Les montants 410 et 420 de ces mois ne changeront plus : la source n’y est plus relue, et ni les mouvements ni les ajustements ne s’y modifient. Les mois suivants restent ouverts."
          bouton="Clôturer"
          onConfirmer={async () => {
            await cloturer.mutateAsync();
            toast.success(`Clôturé jusqu’à ${nomMois(mois)} ${annee}.`);
          }}
          onFermer={() => setDialogue(null)}
        />
      ) : null}
      {dialogue === "reglages" ? <DialogReglagesRetenues onFermer={() => setDialogue(null)} /> : null}
    </div>
  );
}

// ------------------------------------------------------------------ bandeau d'état

function Bandeau({
  synthese,
  lecture,
  erreur,
  mois,
  raison,
}: {
  synthese: SyntheseRetenues | undefined;
  lecture: boolean;
  erreur: string | null;
  mois: number;
  raison: string | null;
}) {
  if (erreur) {
    return (
      <div role="alert" className="rounded-lg border border-[#fca5a5] bg-[#fef2f2] px-4 py-3">
        <p className="m-0 text-[13.5px] font-semibold text-[#991b1b]">Lecture impossible</p>
        <p className="m-0 mt-1 text-[12.5px] leading-relaxed text-[#b91c1c]">{erreur}</p>
      </div>
    );
  }
  if (!synthese) return null;
  const e = synthese.execution;
  return (
    <div className="flex flex-wrap items-center gap-x-4 gap-y-1 rounded-lg border border-[#e2e8f0] bg-white px-4 py-2.5 text-[12.5px] text-[#475569]">
      <span className="font-semibold text-[#0f172a]">Source : {synthese.source.libelle}</span>
      {!synthese.source.disponible ? (
        <span className="font-semibold text-[#be123c]">
          pas encore disponible · changez-la dans les{" "}
          <Link className="underline" to={`${REFERENTIEL}?onglet=parametres`}>
            paramètres
          </Link>
        </span>
      ) : null}
      <Link className="inline-flex items-center gap-1 font-semibold text-[#1e6650] underline" to={FICHES_COMPTES}>
        <FileSpreadsheet size={13} />
        Imports › Fiches de comptes
      </Link>
      <span>Montant retenu : {synthese.montant_retenu.libelle.toLowerCase()}</span>
      {lecture ? (
        <span className="flex items-center gap-1.5 font-semibold text-[#1e6650]" aria-live="polite">
          <Loader2 size={13} className="animate-spin" /> Lecture des fiches de comptes…
        </span>
      ) : e ? (
        <>
          <span>
            Lu jusqu’au {dateFr(e.lu_jusquau)}, le {dateHeureFr(e.extrait_le)}
            {e.extrait_par ? ` par ${e.extrait_par}` : ""}
          </span>
          <span>
            {e.mois_cloture > 0 ? (
              <>
                <Lock size={13} className="mr-1 inline" />
                Clôturé jusqu’à {nomMois(e.mois_cloture)}
              </>
            ) : (
              "Aucun mois clôturé"
            )}
          </span>
          {!e.periode_lue && mois > e.mois_cloture ? (
            <span className="font-semibold text-[#b45309]">
              La période n’est pas lue jusqu’au bout. {raison}
            </span>
          ) : null}
        </>
      ) : null}
    </div>
  );
}

// ------------------------------------------------------------------ Synthèse

function OngletSynthese({ synthese, unite, allerVers }: { synthese: SyntheseRetenues; unite: UniteMontant; allerVers: AllerVers }) {
  const c = synthese.conservation;
  const f = (m: string) => (nul(m) ? <span className="text-[#cbd5e1]">-</span> : formaterSelonUnite(m, unite));
  return (
    <div className="flex flex-col gap-[18px]">
      <Section titre="Par compte" sousTitre="Montant du mois = mouvements retenus + ajustement. Les comptes inactifs ne comptent pas.">
        <div className="overflow-x-auto">
          <table className={cn(TABLE, "min-w-[980px]")}>
            <thead>
              <tr className={ENTETE}>
                <th className={cn(TH, "text-left")}>Compte</th>
                <th className={cn(TH, "text-right")}>Crédits</th>
                <th className={cn(TH, "text-right")}>Débits</th>
                <th className={cn(TH, "text-right")}>Retenu</th>
                <th className={cn(TH, "text-right")}>Ajustement</th>
                <th className={cn(TH, "text-right")}>Montant du mois</th>
                <th className={cn(TH, "text-right")}>Cumul de l’exercice</th>
              </tr>
            </thead>
            <tbody>
              {synthese.lignes.map((l) => (
                <LignesSynthese key={l.code} ligne={l} comptes={synthese.comptes.filter((x) => x.ligne_srot.code === l.code)} f={f} allerVers={allerVers} />
              ))}
            </tbody>
          </table>
        </div>
      </Section>

      <div className="@container">
        <div className="grid items-start gap-[18px] @min-[860px]:grid-cols-2">
          <Section titre="Mouvements lus" sousTitre="Aucune ligne n’est supprimée : son statut dit si elle compte.">
            <table className={TABLE}>
              <tbody>
                {synthese.statuts.map((s) => (
                  <tr key={s.statut} className={LIGNE_SURVOL}>
                    <td className={TD}>
                      {s.nombre > 0 ? (
                        <button type="button" className="text-left font-medium text-[#1e6650] hover:underline" onClick={() => allerVers("mouvements", { statut: s.statut })}>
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
                  <td className={TD} colSpan={2}>
                    {c.equilibre ? (
                      <span className="flex items-center gap-1.5">
                        <CircleCheck size={15} /> Total lu, équilibré
                      </span>
                    ) : (
                      <span className="flex items-center gap-1.5 text-[#be123c]">
                        <AlertTriangle size={15} /> Total lu, écart de {formaterSelonUnite(c.ecart, unite)}
                      </span>
                    )}
                  </td>
                  <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                    {formaterSelonUnite(c.lu, unite)}
                  </td>
                </tr>
              </tbody>
            </table>
          </Section>
          <Alertes alertes={synthese.alertes} unite={unite} allerVers={allerVers} />
        </div>
      </div>
    </div>
  );
}

function LignesSynthese({
  ligne,
  comptes,
  f,
  allerVers,
}: {
  ligne: SyntheseRetenues["lignes"][number];
  comptes: SyntheseRetenues["comptes"];
  f: (m: string) => ReactNode;
  allerVers: AllerVers;
}) {
  return (
    <>
      <tr className="font-semibold [&>td]:bg-[#f1f5f9]">
        <td className={TD} colSpan={5}>
          <span className="mr-2 text-[#1e6650]" style={MONO}>
            {ligne.code}
          </span>
          {ligne.libelle}
        </td>
        <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
          {f(ligne.mois)}
        </td>
        <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
          {f(ligne.cumul)}
        </td>
      </tr>
      {comptes.map((c) => (
        <tr key={c.compte} className={cn(LIGNE_SURVOL, !c.actif && "text-[#94a3b8]")}>
          <td className={cn(TD, "pl-6")}>
            <button type="button" className="text-left hover:underline" onClick={() => allerVers("mouvements", { compte: c.compte })}>
              <span style={MONO}>{c.compte}</span> · {c.libelle_ligne}
            </button>
            {!c.actif ? <span className="ml-2 text-[11.5px]">(inactif)</span> : null}
          </td>
          {(["credits", "debits", "retenu", "ajustement", "montant"] as const).map((cle) => (
            <td key={cle} className={cn(TD, "text-right whitespace-nowrap", cle === "montant" && "font-semibold")} style={MONO}>
              {f(c.mois[cle])}
            </td>
          ))}
          <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
            {f(c.cumul.montant)}
          </td>
        </tr>
      ))}
    </>
  );
}

function Alertes({ alertes, unite, allerVers }: { alertes: AlerteRetenues[]; unite: UniteMontant; allerVers: AllerVers }) {
  return (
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
                      <span className="ml-2 rounded bg-[#ffe4e6] px-1.5 py-0.5 text-[11px] font-semibold whitespace-nowrap text-[#be123c]">Bloque la clôture</span>
                    ) : null}
                  </div>
                  <div className="text-[12.5px] text-[#64748b]">
                    {nul(a.montant) ? "" : `${formaterSelonUnite(a.montant, unite)} · `}
                    {a.detail}
                  </div>
                </div>
              </div>
              {a.genre === "hors_referentiel" ? (
                <span className="flex flex-wrap gap-2">
                  <button type="button" className={PETIT_BOUTON} onClick={() => allerVers("mouvements", { statut: "HORS_REFERENTIEL" })}>
                    Voir les mouvements
                  </button>
                  <Link className={PETIT_BOUTON} to={REFERENTIEL}>
                    Référentiel
                  </Link>
                </span>
              ) : null}
            </li>
          ))}
        </ul>
      )}
    </Section>
  );
}
