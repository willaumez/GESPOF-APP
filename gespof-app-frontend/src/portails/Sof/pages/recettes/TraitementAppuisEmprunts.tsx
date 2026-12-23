import { useState } from "react";
import { Link, useSearchParams } from "react-router-dom";
import { useQuery } from "@tanstack/react-query";
import { AlertTriangle, CircleCheck, FileSpreadsheet, ListChecks, Loader2, Lock, MoreHorizontal, PencilLine, Play, RotateCcw, Settings2, Undo2, Upload, type LucideIcon } from "lucide-react";
import { toast } from "sonner";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { SofUniteSeg } from "@/portails/Sof/components/SofUniteSeg";
import { useContexteRequetesSof } from "@/portails/Sof/hooks/useContexteRequetesSof";
import { useExtractionAutomatique } from "@/portails/Sof/hooks/useExtractionMois";
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from "@/shared/components/ui/dropdown-menu";
import { useAuth } from "@/shared/hooks/use-auth";
import { cn } from "@/shared/lib/utils";
import { formaterSelonUnite, UNITE_MONTANT_DEFAUT, type UniteMontant } from "@/portails/Sof/lib/unite-montant";
import {
  optionsSyntheseAppuis,
  useCalculerAppuis,
  useCloturerAppuis,
  useConfirmationAppuis,
  type AlerteAppuis,
  type SourceDuMois,
  type SyntheseAppuis,
} from "@/portails/Sof/api/recettes/traitement-appuis";
import { DialogNouvelleOperation, ListeOperationsAppuis, type LigneSaisie } from "@/portails/Sof/components/recettes-appuis/OperationsAppuis";
import { COULEURS_STATUT, REFERENTIEL, afficher, codeLigne, nomMois } from "@/portails/Sof/components/recettes-appuis/commun";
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
} from "@/portails/Sof/components/traitement-recettes/styles";

type Onglet = "sources" | "saisies" | "synthese";

const ONGLETS: Array<{ id: Onglet; libelle: string }> = [
  { id: "sources", libelle: "Sources du mois" },
  { id: "saisies", libelle: "Saisies" },
  { id: "synthese", libelle: "Synthèse" },
];

/** Lignes « Saisie » de la checklist, proposées dans le formulaire d'une opération. */
const lignesSaisies = (synthese: SyntheseAppuis | undefined): LigneSaisie[] =>
  (synthese?.sources ?? [])
    .filter((s) => s.ligne.alimentation.code === "SAISIE")
    .map((s) => ({ id: s.ligne.id, libelle_agent: s.ligne.libelle_agent, detail_bailleur: s.ligne.detail_bailleur, ligne_srot: s.ligne.ligne_srot }));

/**
 * Recettes › Appuis, avances et emprunts › Traitement du mois : pour le mois de la barre du haut, la
 * source de chaque ligne (état du service, saisie, ou « néant » confirmé), les opérations saisies, les
 * montants reportés dans la SROT (lignes 83 à 89) et la clôture.
 */
export default function TraitementAppuisEmprunts() {
  const contexte = useContexteRequetesSof();
  const { hasAnyRole } = useAuth();
  const estChef = hasAnyRole(["CHEF_SOF"]);
  const [parametres, setParametres] = useSearchParams();
  const onglet: Onglet = ONGLETS.find((o) => o.id === parametres.get("onglet"))?.id ?? "sources";
  const [unite, setUnite] = useState<UniteMontant>(UNITE_MONTANT_DEFAUT);
  const [dialogue, setDialogue] = useState<"cloture" | null>(null);
  const [saisie, setSaisie] = useState<number | null>(null);
  const [erreurCalcul, setErreurCalcul] = useState<string | null>(null);

  const synthese = useQuery(optionsSyntheseAppuis(contexte));
  const donnees = synthese.data;
  const execution = donnees?.execution ?? null;
  const annee = contexte.fin?.slice(0, 4) ?? "";
  const mois = Number(contexte.fin?.slice(5, 7) ?? 0);
  const calculer = useCalculerAppuis(contexte);
  const cloturer = useCloturerAppuis(contexte);
  const confirmation = useConfirmationAppuis(contexte);

  const changerOnglet = (id: Onglet) => {
    const p = new URLSearchParams(parametres);
    p.set("onglet", id);
    setParametres(p, { replace: true });
  };

  async function lancerCalcul() {
    setErreurCalcul(null);
    try {
      const { calcul } = await calculer.mutateAsync();
      const reprise = calcul?.reprise?.operations ? ` · ${calcul.reprise.operations} opération(s) reprise(s) de la saisie Dépenses manuelles` : "";
      toast.success(`Calcul fait : ${calcul?.lignes_flechees ?? 0} montant(s) reporté(s) dans la SROT${reprise}.`);
    } catch (e) {
      setErreurCalcul(messageErreur(e));
    }
  }

  // Exercice jamais calculé : calculer sans attendre un clic (quelques secondes, sans Oracle).
  const raisonSansCalcul = useExtractionAutomatique({
    domaine: "appuis-emprunts",
    contexte,
    aCharger: estChef && synthese.isSuccess && execution === null,
    lancer: () => void lancerCalcul(),
  });

  async function confirmer(source: SourceDuMois, annuler: boolean) {
    try {
      const r = await confirmation.mutateAsync(annuler && source.confirmation ? { annuler: source.confirmation.id } : { ligne: source.ligne.id });
      toast.success(r.message);
    } catch (e) {
      toast.error(messageErreur(e));
    }
  }

  const moisClos = donnees?.mois_clos ?? false;
  const motifs = donnees?.cloture.motifs ?? [];

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        title="Traitement du mois"
        description={`Appuis, avances et emprunts (lignes SROT 83 à 89) : ${nomMois(mois)} ${annee}.`}
        actions={
          estChef ? (
            <div className="flex flex-wrap gap-2">
              <button type="button" className={BOUTON_VERT} disabled={calculer.isPending || !contexte.fin} onClick={() => void lancerCalcul()}>
                {calculer.isPending ? <Loader2 size={16} className="animate-spin" /> : execution ? <RotateCcw size={16} /> : <Play size={16} />}
                {execution ? "Relancer" : "Calculer"}
              </button>
              <button
                type="button"
                className={BOUTON}
                disabled={!donnees?.cloture.possible || calculer.isPending}
                title={motifs.length > 0 ? `Clôture impossible : ${motifs.join(" ; ")}` : undefined}
                onClick={() => setDialogue("cloture")}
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
        onglets={<BarreOnglets nom="Traitement des appuis, avances et emprunts" onglets={ONGLETS} actif={onglet} onChange={changerOnglet} fin={<SofUniteSeg value={unite} onChange={setUnite} />} />}
      />

      <Bandeau synthese={donnees} calcul={calculer.isPending} erreur={erreurCalcul} />

      <div role="tabpanel">
        {synthese.isPending ? (
          <Chargement />
        ) : synthese.isError ? (
          <Vide>{messageErreur(synthese.error)}</Vide>
        ) : onglet === "saisies" ? (
          <ListeOperationsAppuis contexte={contexte} unite={unite} modifiable={estChef} lignes={lignesSaisies(donnees)} />
        ) : !execution ? (
          <SansExtraction message="L’exercice n’a pas encore été calculé." chargement={calculer.isPending} estChef={estChef} raison={raisonSansCalcul} />
        ) : onglet === "sources" ? (
          <OngletSources
            synthese={synthese.data}
            unite={unite}
            estChef={estChef}
            occupe={confirmation.isPending}
            onConfirmer={(s, annuler) => void confirmer(s, annuler)}
            onSaisir={(ligne) => setSaisie(ligne)}
            onVoirOperations={() => changerOnglet("saisies")}
          />
        ) : (
          <OngletSynthese synthese={synthese.data} unite={unite} />
        )}
      </div>

      {dialogue === "cloture" ? (
        <DialogConfirmation
          titre={`Clôturer jusqu’à ${nomMois(mois)} ${annee} ?`}
          description="Chaque ligne est « Reçu » ou « Néant confirmé » et la conservation est juste. Les opérations et les confirmations de ces mois ne changeront plus, et leurs montants SROT restent figés. Les mois suivants restent ouverts."
          bouton="Clôturer"
          onConfirmer={async () => {
            await cloturer.mutateAsync();
            toast.success(`Clôturé jusqu’à ${nomMois(mois)} ${annee}.`);
          }}
          onFermer={() => setDialogue(null)}
        />
      ) : null}
      {saisie !== null ? <DialogNouvelleOperation contexte={contexte} lignes={lignesSaisies(donnees)} ligne={saisie} onFermer={() => setSaisie(null)} /> : null}
    </div>
  );
}

// ------------------------------------------------------------------ bandeau d'état

function Bandeau({ synthese, calcul, erreur }: { synthese: SyntheseAppuis | undefined; calcul: boolean; erreur: string | null }) {
  if (erreur) {
    return (
      <div role="alert" className="rounded-lg border border-[#fca5a5] bg-[#fef2f2] px-4 py-3">
        <p className="m-0 text-[13.5px] font-semibold text-[#991b1b]">Calcul impossible</p>
        <p className="m-0 mt-1 text-[12.5px] leading-relaxed text-[#b91c1c]">{erreur}</p>
      </div>
    );
  }
  if (!synthese) return null;
  const e = synthese.execution;
  const c = synthese.compteurs;
  return (
    <div className="flex flex-wrap items-center gap-x-4 gap-y-1 rounded-lg border border-[#e2e8f0] bg-white px-4 py-2.5 text-[12.5px] text-[#475569]">
      <span className="font-semibold text-[#0f172a]">
        {c.RECU} reçu(s) · {c.NEANT} néant · {c.MANQUANT} manquant(s)
      </span>
      {calcul ? (
        <span className="flex items-center gap-1.5 font-semibold text-[#1e6650]" aria-live="polite">
          <Loader2 size={13} className="animate-spin" /> Calcul et report SROT…
        </span>
      ) : e ? (
        <>
          <span>
            Calculé le {dateHeureFr(e.calcule_le)}
            {e.calcule_par ? ` par ${e.calcule_par}` : ""}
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
          {synthese.a_calculer ? <span className="font-semibold text-[#b45309]">Les sources ont changé depuis le dernier calcul : relancez.</span> : null}
        </>
      ) : null}
    </div>
  );
}

// ------------------------------------------------------------------ Sources du mois

function OngletSources({
  synthese,
  unite,
  estChef,
  occupe,
  onConfirmer,
  onSaisir,
  onVoirOperations,
}: {
  synthese: SyntheseAppuis;
  unite: UniteMontant;
  estChef: boolean;
  occupe: boolean;
  onConfirmer: (source: SourceDuMois, annuler: boolean) => void;
  onSaisir: (ligne: number) => void;
  onVoirOperations: () => void;
}) {
  const modifiable = estChef && !synthese.mois_clos;
  return (
    <div className="flex flex-col gap-[18px]">
      <Section titre={`Sources de ${nomMois(synthese.mois)}`} sousTitre="Chaque ligne doit être « Reçu » ou « Néant confirmé » avant la clôture.">
        <div className="overflow-x-auto">
          <table className={cn(TABLE, "min-w-[980px]")}>
            <thead>
              <tr className={ENTETE}>
                <th className={cn(TH, "text-left")}>Ligne</th>
                <th className={cn(TH, "text-left")}>Service</th>
                <th className={cn(TH, "text-left")}>Statut</th>
                <th className={cn(TH, "text-left")}>Source</th>
                <th className={cn(TH, "text-right")}>Montant du mois</th>
                <th className={cn(TH, "w-[250px] text-left")}>Actions</th>
              </tr>
            </thead>
            <tbody>
              {synthese.sources.map((s) => {
                return (
                  <tr key={s.ligne.id} className={cn(LIGNE_SURVOL, !s.ligne.ligne_srot && "italic [&>td]:text-[#64748b]")}>
                    <td className={TD}>
                      <span className="mr-1.5 font-semibold text-[#1e6650] not-italic" style={MONO}>
                        {codeLigne(s.ligne.ligne_srot)}
                      </span>
                      {s.ligne.libelle_agent}
                    </td>
                    <td className={TD}>{s.ligne.service || "—"}</td>
                    <td className={TD}>
                      <span className={cn("rounded px-1.5 py-0.5 text-[11.5px] font-semibold whitespace-nowrap not-italic", COULEURS_STATUT[s.statut])}>{s.libelle_statut}</span>
                    </td>
                    <td className={TD}>
                      {s.origine ? (
                        <>
                          {s.origine.libelle}
                          {s.origine.date ? <span className="block text-[11.5px] text-[#64748b]">{dateFr(s.origine.date)}</span> : null}
                        </>
                      ) : (
                        "—"
                      )}
                    </td>
                    <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                      {afficher(s.montant, unite)}
                    </td>
                    <td className={TD}>
                      <ActionsSource
                        actions={actionsSource(s, estChef, modifiable, { confirmer: (annuler) => onConfirmer(s, annuler), saisir: () => onSaisir(s.ligne.id), voirOperations: onVoirOperations })}
                        libelle={s.ligne.libelle_agent}
                        occupe={occupe}
                      />
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      </Section>
      {synthese.cloture.possible || synthese.mois_clos ? null : (
        <p role="status" className="m-0 flex items-start gap-2 rounded-lg border border-[#fde68a] bg-[#fffbeb] px-4 py-2.5 text-[12.5px] text-[#92400e]">
          <AlertTriangle size={15} className="mt-0.5 flex-none" />
          <span>
            <b>Clôture impossible</b> : {synthese.cloture.motifs.join(" ; ")}.
          </span>
        </p>
      )}
    </div>
  );
}

// ------------------------------------------------------------------ actions d'une source

type ActionSource = { id: string; libelle: string; icone: LucideIcon; lien?: string; executer?: () => void; ecriture?: boolean };

/**
 * Actions d'une ligne de la liste des sources, la plus utile d'abord : déposer l'état ou saisir quand la
 * source manque ; voir d'où vient le montant quand elle est reçue ; annuler le « néant » confirmé. Les
 * autres vont dans le menu « ⋯ ». Agent, ou mois clôturé : consultation seulement.
 */
function actionsSource(
  s: SourceDuMois,
  estChef: boolean,
  modifiable: boolean,
  faire: { confirmer: (annuler: boolean) => void; saisir: () => void; voirOperations: () => void },
): ActionSource[] {
  const calculee = s.ligne.alimentation.code === "CALCULEE";
  const grille = s.ligne.import?.grille ?? null;
  const etat = s.ligne.import?.page ?? null;
  const actions: ActionSource[] = [];
  if (calculee && etat) actions.push({ id: "etat", libelle: estChef && modifiable ? "Déposer l’état" : "Voir l’état déposé", icone: Upload, lien: etat });
  if (calculee && grille) actions.push({ id: "grille", libelle: "Ouvrir la grille", icone: FileSpreadsheet, lien: grille.page });
  if (!calculee && modifiable) actions.push({ id: "saisir", libelle: "Saisir une opération", icone: PencilLine, executer: faire.saisir, ecriture: true });
  if (!calculee) actions.push({ id: "operations", libelle: "Voir les opérations", icone: ListChecks, executer: faire.voirOperations });
  if (modifiable && s.statut === "MANQUANT") actions.push({ id: "neant", libelle: "Confirmer néant", icone: CircleCheck, executer: () => faire.confirmer(false), ecriture: true });
  if (modifiable && s.statut === "NEANT" && s.confirmation) actions.push({ id: "annuler", libelle: "Annuler néant", icone: Undo2, executer: () => faire.confirmer(true), ecriture: true });

  const principale =
    s.statut === "NEANT"
      ? ["annuler"]
      : s.statut === "RECU"
        ? calculee
          ? [s.origine?.genre === "IMPORT" ? "etat" : "grille", "etat"]
          : ["operations"]
        : calculee
          ? ["etat", "grille"]
          : ["saisir", "operations"];
  const premiere = principale.map((id) => actions.find((a) => a.id === id)).find((a) => a !== undefined) ?? actions[0];
  return premiere ? [premiere, ...actions.filter((a) => a !== premiere)] : [];
}

function ActionsSource({ actions, libelle, occupe }: { actions: ActionSource[]; libelle: string; occupe: boolean }) {
  const [principale, ...autres] = actions;
  if (!principale) return <span className="text-[#94a3b8]">—</span>;
  const Icone = principale.icone;
  const classePrincipale = cn(PETIT_BOUTON, "min-w-0 flex-1 justify-center", principale.ecriture && "border-[#1e6650] text-[#1e6650]");
  return (
    <span className="flex items-center gap-1.5 not-italic">
      {principale.lien ? (
        <Link className={classePrincipale} to={principale.lien}>
          <Icone size={13} />
          {principale.libelle}
        </Link>
      ) : (
        <button type="button" className={classePrincipale} disabled={occupe && principale.ecriture} onClick={principale.executer}>
          <Icone size={13} />
          {principale.libelle}
        </button>
      )}
      {autres.length > 0 ? (
        <DropdownMenu>
          <DropdownMenuTrigger asChild>
            <button type="button" className={cn(PETIT_BOUTON, "w-7 justify-center px-0")} aria-label={`Autres actions · ${libelle}`} title="Autres actions">
              <MoreHorizontal size={15} />
            </button>
          </DropdownMenuTrigger>
          <DropdownMenuContent align="end" className="w-auto min-w-[200px]">
            {autres.map((a) => {
              const IconeAutre = a.icone;
              return a.lien ? (
                <DropdownMenuItem key={a.id} asChild>
                  <Link to={a.lien} className="text-[13px]">
                    <IconeAutre size={14} />
                    {a.libelle}
                  </Link>
                </DropdownMenuItem>
              ) : (
                <DropdownMenuItem key={a.id} className="text-[13px]" disabled={occupe && a.ecriture} onSelect={a.executer}>
                  <IconeAutre size={14} />
                  {a.libelle}
                </DropdownMenuItem>
              );
            })}
          </DropdownMenuContent>
        </DropdownMenu>
      ) : (
        <span className="w-7 flex-none" aria-hidden />
      )}
    </span>
  );
}

// ------------------------------------------------------------------ Synthèse

function OngletSynthese({ synthese, unite }: { synthese: SyntheseAppuis; unite: UniteMontant }) {
  const c = synthese.conservation;
  return (
    <div className="@container">
      <div className="grid items-start gap-[18px] @min-[860px]:grid-cols-2">
        <Section titre={`Montants de ${nomMois(synthese.mois)}`} sousTitre="Reportés dans la SROT, bloc « Emprunts ».">
          <table className={TABLE}>
            <thead>
              <tr className={ENTETE}>
                <th className={cn(TH, "text-left")}>Ligne SROT</th>
                <th className={cn(TH, "text-left")}>Alimentation</th>
                <th className={cn(TH, "text-right")}>Montant du mois</th>
              </tr>
            </thead>
            <tbody>
              {synthese.lignes_srot.map((l) => (
                <tr key={l.ligne_rd} className={LIGNE_SURVOL}>
                  <td className={TD}>
                    <span className="mr-1.5 font-semibold text-[#1e6650]" style={MONO}>
                      {l.ligne_rd} · {l.code}
                    </span>
                    {l.libelle_agent}
                  </td>
                  <td className={TD}>{l.alimentation.code === "CALCULEE" ? "Calculée" : "Saisie"}</td>
                  <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                    {afficher(l.montant, unite)}
                  </td>
                </tr>
              ))}
              <tr className={LIGNE_TOTAL}>
                <td className={TD} colSpan={2}>
                  82 · Emprunts
                </td>
                <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                  {formaterSelonUnite(synthese.total, unite)}
                </td>
              </tr>
            </tbody>
          </table>
          <p className={cn("m-0 flex items-center gap-1.5 border-t border-[#e2e8f0] px-4 py-2 text-[12.5px]", c.ok ? "text-[#1e6650]" : "text-[#be123c]")}>
            {c.ok ? <CircleCheck size={15} /> : <AlertTriangle size={15} />}
            {c.ok
              ? "Conservation : lignes 83 à 89 = composantes (CodeM et opérations)."
              : `Conservation fausse : écart de ${formaterSelonUnite(c.mois?.ecart ?? "0", unite)} entre la SROT et les composantes.`}
          </p>
        </Section>
        <Alertes alertes={synthese.alertes} />
      </div>
    </div>
  );
}

function Alertes({ alertes }: { alertes: AlerteAppuis[] }) {
  return (
    <Section titre="À vérifier" sousTitre={alertes.length === 0 ? "Aucune alerte." : `${alertes.length} point(s)`}>
      {alertes.length === 0 ? (
        <p className="m-0 px-4 py-3 text-[13px] text-[#64748b]">Rien à vérifier pour ce mois.</p>
      ) : (
        <ul className="m-0 list-none divide-y divide-[#eef2f4] p-0">
          {alertes.map((a) => (
            <li key={a.genre + a.titre} className="flex items-start gap-2.5 px-4 py-3">
              <AlertTriangle size={16} className={cn("mt-0.5 flex-none", a.bloquante ? "text-[#be123c]" : "text-[#b45309]")} />
              <div className="min-w-0">
                <div className="text-[13.5px] font-semibold text-[#0f172a]">
                  {a.titre}
                  {a.bloquante ? <span className="ml-2 rounded bg-[#ffe4e6] px-1.5 py-0.5 text-[11px] font-semibold whitespace-nowrap text-[#be123c]">Bloque la clôture</span> : null}
                </div>
                <div className="text-[12.5px] text-[#64748b]">{a.detail}</div>
              </div>
            </li>
          ))}
        </ul>
      )}
    </Section>
  );
}
