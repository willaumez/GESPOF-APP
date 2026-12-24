import { useState } from "react";
import { Link, useSearchParams } from "react-router-dom";
import { useQuery } from "@tanstack/react-query";
import { AlertTriangle, CircleCheck, Info, Loader2, Lock, Play, RotateCcw, Settings2, Undo2, Upload } from "lucide-react";
import { toast } from "sonner";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { SofUniteSeg } from "@/portails/Sof/components/SofUniteSeg";
import { useContexteRequetesSof } from "@/portails/Sof/hooks/useContexteRequetesSof";
import { useAuth } from "@/shared/hooks/use-auth";
import { cn } from "@/shared/lib/utils";
import { formaterSelonUnite, UNITE_MONTANT_DEFAUT, type UniteMontant } from "@/portails/Sof/lib/unite-montant";
import {
  optionsEtatSrotCreditsDelegues,
  optionsLignesCreditsDelegues,
  optionsSyntheseCreditsDelegues,
  useAnnulerDecisionCreditsDelegues,
  useCalculerCreditsDelegues,
  useCloturerCreditsDelegues,
  useDeciderCreditsDelegues,
  type DecisionCreditsDelegues,
  type EtatSrotCreditsDelegues,
  type ExerciceCreditDelegue,
  type FiltresLignesCreditsDelegues,
  type ReglementCreditDelegue,
  type StatutCreditDelegue,
  type SyntheseCreditsDelegues,
} from "@/portails/Sof/api/depenses/traitement-credits-delegues";
import { COULEURS_STATUT, DISPONIBILITES, EXERCICES, IMPORT_IG, REFERENTIEL, STATUTS, TITRES, afficher, nomMois } from "@/portails/Sof/components/depenses-credits-delegues/commun";
import { TableCreditsDelegues } from "@/portails/Sof/components/depenses-credits-delegues/TableCreditsDelegues";
import { BarreOnglets, Chargement, DialogConfirmation, Liste, Pagination, Recherche, Section, Vide } from "@/portails/Sof/components/traitement-recettes/elements";
import {
  BOUTON,
  BOUTON_VERT,
  CHAMP,
  DIALOG,
  DIALOG_CORPS,
  DIALOG_PIED,
  ENTETE,
  ETIQUETTE,
  LIGNE_SURVOL,
  LIGNE_TOTAL,
  MONO,
  PETIT_BOUTON,
  TABLE,
  TD,
  TH,
  dateFr,
  dateHeureFr,
  erreursChamps,
  messageErreur,
} from "@/portails/Sof/components/traitement-recettes/styles";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/shared/components/ui/dialog";

type Onglet = "synthese" | "lignes" | "titres";
type ADecider = { lignes: ReglementCreditDelegue[]; exercice: ExerciceCreditDelegue };

const autre = (e: ExerciceCreditDelegue): ExerciceCreditDelegue => (e === "COURANT" ? "ARRIERE" : "COURANT");
const libelleExercice = (e: ExerciceCreditDelegue) => EXERCICES.find((x) => x.valeur === e)?.libelle ?? e;

/**
 * Dépenses › Crédits délégués › Traitement du mois : pour le mois de la barre du haut, le lot IG 4742
 * utilisé, le statut de chaque règlement (retenu, hors SROT, à confirmer), la conservation, les
 * décisions sur les n° d'AD non conformes, les montants par titre et la clôture.
 */
export default function TraitementCreditsDelegues() {
  const contexte = useContexteRequetesSof();
  const { hasAnyRole } = useAuth();
  const estChef = hasAnyRole(["CHEF_SOF"]);
  const [parametres, setParametres] = useSearchParams();
  const [unite, setUnite] = useState<UniteMontant>(UNITE_MONTANT_DEFAUT);
  const [cloture, setCloture] = useState(false);
  const [aDecider, setADecider] = useState<ADecider | null>(null);
  const [erreurCalcul, setErreurCalcul] = useState<string | null>(null);
  const [progression, setProgression] = useState<string | null>(null);

  const synthese = useQuery(optionsSyntheseCreditsDelegues(contexte));
  const donnees = synthese.data;
  const srot = useQuery({ ...optionsEtatSrotCreditsDelegues(contexte), enabled: Boolean(donnees?.calcul) });
  const calculer = useCalculerCreditsDelegues(contexte, (t) => setProgression(t.etat === "EN_ATTENTE" ? "En file d’attente…" : "Classement et report SROT…"));
  const cloturer = useCloturerCreditsDelegues(contexte);
  const decider = useDeciderCreditsDelegues(contexte);
  const annuler = useAnnulerDecisionCreditsDelegues(contexte);
  const annee = contexte.fin?.slice(0, 4) ?? "";
  const mois = Number(contexte.fin?.slice(5, 7) ?? 0);
  const nbLignes = donnees?.cartes.reduce((n, c) => n + c.nb, 0) ?? 0;

  const onglets: Array<{ id: Onglet; libelle: string }> = [
    { id: "synthese", libelle: "Synthèse" },
    { id: "lignes", libelle: donnees?.calcul ? `Lignes du mois (${nbLignes.toLocaleString("fr-FR")})` : "Lignes du mois" },
    { id: "titres", libelle: "Par titre" },
  ];
  const onglet: Onglet = onglets.find((o) => o.id === parametres.get("onglet"))?.id ?? "synthese";
  const changerOnglet = (id: Onglet) => {
    const p = new URLSearchParams(parametres);
    p.set("onglet", id);
    setParametres(p, { replace: true });
  };

  async function lancerCalcul() {
    setErreurCalcul(null);
    setProgression("Envoi du calcul…");
    try {
      const r = await calculer.mutateAsync();
      toast.success(`Calcul fait : ${r.lignes.toLocaleString("fr-FR")} règlement(s) classé(s), ${r.ecarts_report.length} ligne(s) SROT modifiée(s).`);
    } catch (e) {
      setErreurCalcul(messageErreur(e));
    } finally {
      setProgression(null);
    }
  }

  async function retirerDecision(ligne: ReglementCreditDelegue) {
    try {
      await annuler.mutateAsync(ligne.id);
      toast.success("Décision retirée : le règlement est de nouveau à confirmer.");
    } catch (e) {
      toast.error(messageErreur(e));
    }
  }

  const moisClos = donnees?.mois_clos ?? false;
  const refus = donnees?.refus_cloture ?? [];

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        title="Traitement du mois"
        description={`Crédits délégués : ${nomMois(mois)} ${annee}. Seule la part des crédits délégués est reportée sur les lignes SROT : les autres sources ne changent pas.`}
        actions={
          estChef ? (
            <div className="flex flex-wrap gap-2">
              <button type="button" className={BOUTON_VERT} disabled={calculer.isPending || moisClos || !contexte.fin} onClick={() => void lancerCalcul()}>
                {calculer.isPending ? <Loader2 size={16} className="animate-spin" /> : donnees?.calcul ? <RotateCcw size={16} /> : <Play size={16} />}
                {donnees?.calcul ? "Relancer" : "Calculer"}
              </button>
              <button
                type="button"
                className={BOUTON}
                disabled={!donnees?.cloture_possible || calculer.isPending}
                title={refus.length > 0 ? `Clôture impossible : ${refus.join(" ")}` : undefined}
                onClick={() => setCloture(true)}
              >
                <Lock size={16} />
                {moisClos ? "Clôturé" : "Clôturer"}
              </button>
              <Link className={BOUTON} to={REFERENTIEL}>
                <Settings2 size={16} />
                Réglages
              </Link>
            </div>
          ) : null
        }
        onglets={<BarreOnglets nom="Traitement des crédits délégués" onglets={onglets} actif={onglet} onChange={changerOnglet} fin={<SofUniteSeg value={unite} onChange={setUnite} />} />}
      />

      <CarteLot synthese={donnees} progression={calculer.isPending ? progression : null} erreur={erreurCalcul} />

      <div role="tabpanel">
        {synthese.isPending ? (
          <Chargement />
        ) : synthese.isError || !donnees ? (
          <Vide>{messageErreur(synthese.error)}</Vide>
        ) : !donnees.calcul ? (
          <Vide>
            {donnees.source_manquante
              ? "Le lot IG 4742 ne couvre pas ce mois : importez le fichier ou relancez l’extraction, puis calculez."
              : estChef
                ? "Le mois n’est pas encore calculé : lancez le calcul."
                : "Le mois n’est pas encore calculé. Le chef SOF lance le calcul."}
          </Vide>
        ) : onglet === "synthese" ? (
          <OngletSynthese synthese={donnees} srot={srot.data} mois={mois} unite={unite} />
        ) : onglet === "lignes" ? (
          <OngletLignes unite={unite} peutDecider={estChef && !moisClos} onDecider={setADecider} onRetirer={(l) => void retirerDecision(l)} />
        ) : (
          <OngletTitres synthese={donnees} unite={unite} />
        )}
      </div>

      {cloture ? (
        <DialogConfirmation
          titre={`Clôturer jusqu’à ${nomMois(mois)} ${annee} ?`}
          description="Le lot IG couvre le mois, les n° d’AD non conformes sont confirmés et la conservation est juste. Ces mois ne se recalculeront plus et leurs décisions ne changeront plus. Les mois suivants restent ouverts."
          bouton="Clôturer"
          onConfirmer={async () => {
            await cloturer.mutateAsync();
            toast.success(`Clôturé jusqu’à ${nomMois(mois)} ${annee}.`);
          }}
          onFermer={() => setCloture(false)}
        />
      ) : null}
      {aDecider ? (
        <DialogDecision
          demande={aDecider}
          codes={codesParExercice(srot.data)}
          onDecider={(d) => decider.mutateAsync(d)}
          onFermer={() => setADecider(null)}
        />
      ) : null}
    </div>
  );
}

/** Ligne SROT de chaque exercice (AI, D1), lue dans l'état SROT. */
function codesParExercice(etat: EtatSrotCreditsDelegues | undefined): Partial<Record<ExerciceCreditDelegue, string>> {
  const codes: Partial<Record<ExerciceCreditDelegue, string>> = {};
  for (const l of etat?.lignes ?? []) if (l.exercice) codes[l.exercice.code] ??= l.code;
  return codes;
}

// ------------------------------------------------------------------ carte du lot

function CarteLot({ synthese, progression, erreur }: { synthese: SyntheseCreditsDelegues | undefined; progression: string | null; erreur: string | null }) {
  if (erreur) {
    return (
      <div role="alert" className="rounded-lg border border-[#fca5a5] bg-[#fef2f2] px-4 py-3">
        <p className="m-0 text-[13.5px] font-semibold text-[#991b1b]">Calcul impossible</p>
        <p className="m-0 mt-1 text-[12.5px] leading-relaxed text-[#b91c1c]">{erreur}</p>
      </div>
    );
  }
  if (!synthese) return null;
  const lot = synthese.lot;
  const calcul = synthese.calcul;
  return (
    <div className={cn("flex flex-wrap items-center gap-x-4 gap-y-1 rounded-lg border bg-white px-4 py-2.5 text-[12.5px] text-[#475569]", synthese.source_manquante ? "border-[#fca5a5]" : "border-[#e2e8f0]")}>
      <span className="font-semibold text-[#0f172a]">Lot IG 4742 utilisé</span>
      {lot ? (
        <span data-testid="lot">
          {lot.origine} · au {dateFr(lot.date_fin)} · {lot.nb_lignes.toLocaleString("fr-FR")} lignes · importé le {dateHeureFr(lot.importe_le)}
        </span>
      ) : (
        <span>Aucun lot pour l’exercice</span>
      )}
      {synthese.source_manquante ? (
        <span className="flex items-center gap-1.5 font-semibold text-[#be123c]">
          <AlertTriangle size={13} /> Source manquante
          <Link className="inline-flex items-center gap-1 underline" to={IMPORT_IG}>
            <Upload size={13} /> Imports › Extractions IG
          </Link>
        </span>
      ) : null}
      {progression ? (
        <span className="flex items-center gap-1.5 font-semibold text-[#1e6650]" aria-live="polite">
          <Loader2 size={13} className="animate-spin" /> {progression}
        </span>
      ) : calcul ? (
        <span>
          Calculé le {dateHeureFr(calcul.calcule_le)}
          {calcul.calcule_par ? ` par ${calcul.calcule_par}` : ""}
        </span>
      ) : null}
      {synthese.execution.mois_cloture > 0 ? (
        <span>
          <Lock size={13} className="mr-1 inline" />
          Clôturé jusqu’à {nomMois(synthese.execution.mois_cloture)}
        </span>
      ) : null}
      {synthese.a_recalculer ? <span className="font-semibold text-[#b45309]">Un lot plus récent a été importé : relancez le calcul.</span> : null}
    </div>
  );
}

// ------------------------------------------------------------------ Synthèse

function OngletSynthese({ synthese, srot, mois, unite }: { synthese: SyntheseCreditsDelegues; srot: EtatSrotCreditsDelegues | undefined; mois: number; unite: UniteMontant }) {
  const c = synthese.conservation;
  const ecarts = synthese.calcul?.ecarts_report ?? [];
  const parCode = (srot?.lignes ?? []).filter((l) => Number(l.mois[mois - 1] ?? 0) !== 0);
  return (
    <div className="flex flex-col gap-[18px]">
      <div className="grid gap-3 sm:grid-cols-3">
        {synthese.cartes.map((carte) => (
          <div key={carte.statut} className="rounded-lg border border-[#e2e8f0] bg-white px-4 py-3" data-testid={`carte-${carte.statut}`}>
            <span className={cn("rounded-full px-2 py-0.5 text-[11.5px] font-semibold", COULEURS_STATUT[carte.statut])}>{carte.libelle}</span>
            <div className="mt-2 text-[20px] font-bold text-[#0f172a]" style={MONO}>
              {formaterSelonUnite(carte.montant, unite)}
            </div>
            <div className="text-[12px] text-[#64748b]">
              {carte.nb.toLocaleString("fr-FR")} règlement(s)
              {carte.statut === "RETENU" && parCode.length > 0 ? ` · ${parCode.map((l) => `${l.code} ${formaterSelonUnite(l.mois[mois - 1], unite)}`).join(" · ")}` : ""}
            </div>
          </div>
        ))}
      </div>
      {c ? (
        <p
          className={cn("m-0 flex items-center gap-1.5 rounded-lg border px-4 py-2.5 text-[13px]", c.ok ? "border-[#bfe0cb] bg-[#e5f3ea] text-[#1e6650]" : "border-[#fca5a5] bg-[#fef2f2] text-[#be123c]")}
          data-testid="conservation"
        >
          {c.ok ? <CircleCheck size={15} /> : <AlertTriangle size={15} />}
          {c.ok ? "Conservation" : "Conservation fausse"} : {formaterSelonUnite(c.total_lot, unite)} = retenu {formaterSelonUnite(c.retenu, unite)} + hors SROT {formaterSelonUnite(c.hors_srot, unite)} + à confirmer{" "}
          {formaterSelonUnite(c.a_confirmer, unite)}
          {c.ok ? "." : ` (écart ${formaterSelonUnite(c.ecart, unite)}).`}
        </p>
      ) : null}
      <div className="@container">
        <div className="grid items-start gap-[18px] @min-[860px]:grid-cols-2">
          <Section titre="À vérifier" sousTitre={synthese.alertes.length === 0 ? "Aucune alerte." : `${synthese.alertes.length} point(s)`}>
            {synthese.alertes.length === 0 ? (
              <p className="m-0 px-4 py-3 text-[13px] text-[#64748b]">Rien à vérifier pour ce mois.</p>
            ) : (
              <ul className="m-0 list-none divide-y divide-[#eef2f4] p-0">
                {synthese.alertes.map((a) => (
                  <li key={a.code} className="flex items-start gap-2.5 px-4 py-3 text-[13px]">
                    {a.niveau === "BLOQUANT" ? <AlertTriangle size={16} className="mt-0.5 flex-none text-[#be123c]" /> : <Info size={16} className="mt-0.5 flex-none text-[#b45309]" />}
                    <span>
                      {a.message}
                      {a.niveau === "BLOQUANT" ? <span className="ml-2 rounded bg-[#ffe4e6] px-1.5 py-0.5 text-[11px] font-semibold whitespace-nowrap text-[#be123c]">Bloque la clôture</span> : null}
                    </span>
                  </li>
                ))}
              </ul>
            )}
          </Section>
          <Section titre="Report SROT" sousTitre={ecarts.length === 0 ? "Aucune ligne SROT modifiée au dernier calcul." : "Lignes SROT modifiées au dernier calcul (part des crédits délégués)."}>
            {ecarts.length === 0 ? null : (
              <table className={TABLE}>
                <thead>
                  <tr className={ENTETE}>
                    <th className={cn(TH, "text-left")}>Ligne SROT</th>
                    <th className={cn(TH, "text-right")}>Avant</th>
                    <th className={cn(TH, "text-right")}>Après</th>
                    <th className={cn(TH, "text-right")}>Écart</th>
                  </tr>
                </thead>
                <tbody>
                  {ecarts.map((e) => (
                    <tr key={e.code} className={LIGNE_SURVOL}>
                      <td className={cn(TD, "font-semibold text-[#1e6650]")} style={MONO}>
                        {e.code}
                      </td>
                      {[e.avant, e.apres, e.ecart].map((m, i) => (
                        <td key={i} className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                          {afficher(m, unite)}
                        </td>
                      ))}
                    </tr>
                  ))}
                </tbody>
              </table>
            )}
          </Section>
        </div>
      </div>
    </div>
  );
}

// ------------------------------------------------------------------ Lignes du mois

function OngletLignes({
  unite,
  peutDecider,
  onDecider,
  onRetirer,
}: {
  unite: UniteMontant;
  peutDecider: boolean;
  onDecider: (d: ADecider) => void;
  onRetirer: (l: ReglementCreditDelegue) => void;
}) {
  const contexte = useContexteRequetesSof();
  const [filtres, setFiltres] = useState<FiltresLignesCreditsDelegues>({ page: 1, par_page: 25 });
  const [choisies, setChoisies] = useState<ReadonlySet<number>>(new Set());
  const lignes = useQuery(optionsLignesCreditsDelegues(contexte, filtres));
  const maj = (champ: Partial<FiltresLignesCreditsDelegues>) => setFiltres((avant) => ({ ...avant, page: 1, ...champ }));
  const d = lignes.data;
  const aConfirmer = (l: ReglementCreditDelegue) => l.statut.code === "A_CONFIRMER";
  const selection = (d?.items ?? []).filter((l) => choisies.has(l.id));
  const basculer = (id: number) =>
    setChoisies((avant) => {
      const apres = new Set(avant);
      if (apres.has(id)) apres.delete(id);
      else apres.add(id);
      return apres;
    });
  const decider = (lignesChoisies: ReglementCreditDelegue[], exercice: ExerciceCreditDelegue) => {
    onDecider({ lignes: lignesChoisies, exercice });
    setChoisies(new Set());
  };

  return (
    <Section
      titre="Règlements du mois"
      sousTitre={d ? `${d.total.toLocaleString("fr-FR")} règlement(s) · ${formaterSelonUnite(d.montant, unite)}` : undefined}
      outils={
        <>
          <Liste libelle="Statut" valeur={filtres.statut} options={STATUTS} onChange={(v) => maj({ statut: v as StatutCreditDelegue | undefined })} />
          <Liste libelle="Exercice" valeur={filtres.exercice} options={EXERCICES} onChange={(v) => maj({ exercice: v as ExerciceCreditDelegue | undefined })} />
          <Liste libelle="Disponibilité" valeur={filtres.disponibilite} options={DISPONIBILITES} onChange={(v) => maj({ disponibilite: v })} tous="Toutes" />
          <Liste libelle="Titre" valeur={filtres.titre} options={TITRES} onChange={(v) => maj({ titre: v })} />
          <Recherche valeur={filtres.q} onChange={(v) => maj({ q: v })} placeholder="AD, bénéficiaire, n° de règlement…" />
        </>
      }
    >
      {peutDecider && selection.length > 0 ? (
        <div className="flex flex-wrap items-center gap-2 border-b border-[#e2e8f0] bg-[#fffbeb] px-4 py-2 text-[13px] text-[#92400e]" data-testid="barre-selection">
          <span className="font-semibold">{selection.length} ligne(s) à confirmer choisie(s)</span>
          <button type="button" className={PETIT_BOUTON} onClick={() => decider(selection, selection[0].exercice.code)}>
            Confirmer la sélection
          </button>
          <button type="button" className={PETIT_BOUTON} onClick={() => decider(selection, autre(selection[0].exercice.code))}>
            Changer la sélection
          </button>
        </div>
      ) : null}
      {lignes.isPending ? (
        <Chargement compact />
      ) : lignes.isError || !d ? (
        <Vide>{messageErreur(lignes.error)}</Vide>
      ) : d.items.length === 0 ? (
        <p className="m-0 px-4 py-6 text-center text-[13px] text-[#64748b]">Aucun règlement ne correspond aux filtres.</p>
      ) : (
        <TableCreditsDelegues
          lignes={d.items}
          unite={unite}
          selection={peutDecider ? { choisies, selectionnable: aConfirmer, onBasculer: basculer } : undefined}
          actions={
            peutDecider
              ? (l) =>
                  aConfirmer(l) ? (
                    <span className="flex gap-1.5">
                      <button type="button" className={PETIT_BOUTON} onClick={() => decider([l], l.exercice.code)}>
                        Confirmer
                      </button>
                      <button type="button" className={PETIT_BOUTON} onClick={() => decider([l], autre(l.exercice.code))}>
                        Changer
                      </button>
                    </span>
                  ) : l.decision ? (
                    <button type="button" className={PETIT_BOUTON} onClick={() => onRetirer(l)} title="Le règlement redevient à confirmer">
                      <Undo2 size={13} /> Retirer la décision
                    </button>
                  ) : null
              : undefined
          }
        />
      )}
      {d ? (
        <Pagination
          page={d.page}
          pages={d.pages}
          total={d.total}
          parPage={d.par_page}
          chargement={lignes.isFetching}
          onPage={(page) => setFiltres((avant) => ({ ...avant, page }))}
          onParPage={(par_page) => maj({ par_page })}
          libelle="règlement(s)"
        />
      ) : null}
    </Section>
  );
}

// ------------------------------------------------------------------ Par titre

function OngletTitres({ synthese, unite }: { synthese: SyntheseCreditsDelegues; unite: UniteMontant }) {
  const total = synthese.par_titre.reduce((t, l) => t + Number(l.montant), 0);
  return (
    <Section
      titre={`Par titre · ${nomMois(synthese.mois)} ${synthese.exercice}`}
      sousTitre="Règlements retenus et à confirmer (à leur proposition). Ce bloc alimente l’exécution budgétaire (crédits délégués par titre)."
    >
      {synthese.par_titre.length === 0 ? (
        <p className="m-0 px-4 py-3 text-[13px] text-[#64748b]">Aucun règlement ce mois-ci.</p>
      ) : (
        <table className={TABLE}>
          <thead>
            <tr className={ENTETE}>
              <th className={cn(TH, "text-left")}>Exercice</th>
              <th className={cn(TH, "text-left")}>Titre</th>
              <th className={cn(TH, "text-right")}>Règlements</th>
              <th className={cn(TH, "text-right")}>Montant</th>
            </tr>
          </thead>
          <tbody>
            {synthese.par_titre.map((l) => (
              <tr key={`${l.exercice.code}-${l.titre}`} className={LIGNE_SURVOL}>
                <td className={TD}>{l.exercice.libelle}</td>
                <td className={TD}>{l.titre === 0 ? "Titre inconnu (nature illisible)" : `${l.titre} · ${l.libelle_titre}`}</td>
                <td className={cn(TD, "text-right")} style={MONO}>
                  {l.nb.toLocaleString("fr-FR")}
                </td>
                <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                  {afficher(l.montant, unite)}
                </td>
              </tr>
            ))}
            <tr className={LIGNE_TOTAL}>
              <td className={TD} colSpan={3}>
                Total
              </td>
              <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO} data-testid="total-titres">
                {afficher(total.toFixed(2), unite)}
              </td>
            </tr>
          </tbody>
        </table>
      )}
    </Section>
  );
}

// ------------------------------------------------------------------ Décision

function DialogDecision({
  demande,
  codes,
  onDecider,
  onFermer,
}: {
  demande: ADecider;
  codes: Partial<Record<ExerciceCreditDelegue, string>>;
  onDecider: (d: DecisionCreditsDelegues) => Promise<{ message: string }>;
  onFermer: () => void;
}) {
  const propose = demande.lignes[0].exercice.code;
  const [exercice, setExercice] = useState<ExerciceCreditDelegue>(demande.exercice);
  const [commentaire, setCommentaire] = useState("");
  const [erreurs, setErreurs] = useState<Record<string, string>>({});
  const [erreur, setErreur] = useState<string | null>(null);
  const [enCours, setEnCours] = useState(false);
  const total = demande.lignes.reduce((t, l) => t + Number(l.montant), 0);
  const une = demande.lignes.length === 1 ? demande.lignes[0] : null;
  const avecCode = (e: ExerciceCreditDelegue) => `${libelleExercice(e).toLowerCase()}${codes[e] ? ` (${codes[e]})` : ""}`;

  async function enregistrer() {
    setEnCours(true);
    setErreurs({});
    setErreur(null);
    try {
      const r = await onDecider({ ids: demande.lignes.map((l) => l.id), exercice, commentaire });
      toast.success(r.message);
      onFermer();
    } catch (e) {
      const parChamp = erreursChamps(e);
      setErreurs(parChamp);
      if (Object.keys(parChamp).length === 0) setErreur(messageErreur(e));
      setEnCours(false);
    }
  }

  const champ = cn(CHAMP, "w-full normal-case tracking-normal");
  return (
    <Dialog open onOpenChange={(o) => (o || enCours ? undefined : onFermer())}>
      <DialogContent className={DIALOG}>
        <div className={DIALOG_CORPS}>
          <DialogHeader>
            <DialogTitle>{une ? "N° d’AD non conforme" : `${demande.lignes.length} règlements à confirmer`}</DialogTitle>
            <DialogDescription>
              {une
                ? `${dateFr(une.date)} · ${une.beneficiaire ?? "—"} · ${afficher(une.montant, "F")}`
                : `${demande.lignes.length} règlements · ${afficher(total.toFixed(2), "F")}`}
            </DialogDescription>
          </DialogHeader>
          <p className="m-0 rounded-md border border-[#fde68a] bg-[#fffbeb] px-3 py-2 text-[13px] text-[#92400e]">
            {une ? `N° d’AD ${une.numero_ad ?? "—"} : il n’a pas le format attendu. ` : "Leurs n° d’AD n’ont pas le format attendu. "}
            Proposition : {avecCode(propose)}.
          </p>
          <fieldset className="m-0 flex flex-col gap-2 border-0 p-0 text-[13px] font-semibold text-[#334155]">
            <legend className="mb-1 text-[12px] text-[#64748b]">Décision</legend>
            <label className="flex items-center gap-2">
              <input type="radio" name="exercice" checked={exercice === propose} onChange={() => setExercice(propose)} className="accent-[#1e6650]" /> Confirmer : {avecCode(propose)}
            </label>
            <label className="flex items-center gap-2">
              <input type="radio" name="exercice" checked={exercice !== propose} onChange={() => setExercice(autre(propose))} className="accent-[#1e6650]" /> Changer : {avecCode(autre(propose))}
            </label>
            {erreurs.exercice ? <span className="text-[12px] font-normal text-[#b91c1c]">{erreurs.exercice}</span> : null}
          </fieldset>
          <label className={ETIQUETTE}>
            Commentaire (facultatif)
            <textarea aria-label="Commentaire" className={cn(champ, "h-20 py-2")} value={commentaire} onChange={(e) => setCommentaire(e.target.value)} />
            {erreurs.commentaire ? <span className="text-[12px] font-normal tracking-normal text-[#b91c1c] normal-case">{erreurs.commentaire}</span> : null}
          </label>
          {erreur || erreurs.ids ? (
            <p role="alert" className="m-0 rounded-md border border-[#fecaca] bg-[#fef2f2] px-3 py-2 text-[13px] text-[#b91c1c]">
              {erreur ?? erreurs.ids}
            </p>
          ) : null}
        </div>
        <DialogFooter className={DIALOG_PIED}>
          <button type="button" className={BOUTON} disabled={enCours} onClick={onFermer}>
            Annuler
          </button>
          <button type="button" className={BOUTON_VERT} disabled={enCours} onClick={() => void enregistrer()}>
            {enCours ? <Loader2 size={16} className="animate-spin" /> : null}
            Enregistrer
          </button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
