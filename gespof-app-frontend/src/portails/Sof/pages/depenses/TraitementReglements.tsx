import { useState, type ReactNode } from "react";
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
import { apiReferentielReglements, clesReferentielReglements } from "@/portails/Sof/api/referentiels/referentielReglements";
import {
  optionsEtatSrotReglements,
  optionsLignesReglements,
  optionsSyntheseReglements,
  useCalculerReglements,
  useCloturerReglements,
  useDecisionReglement,
  type EtatSrotReglements,
  type FiltresLignesReglements,
  type LigneReglement,
  type StatutReglement,
  type SyntheseReglements,
} from "@/portails/Sof/api/depenses/traitement-reglements";
import { COULEURS_STATUT, IMPORT_XRGV, REFERENTIEL, STATUTS, afficher, nomMois } from "@/portails/Sof/components/depenses-reglements/commun";
import { TableReglements } from "@/portails/Sof/components/depenses-reglements/TableReglements";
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

type Onglet = "synthese" | "lignes" | "srot";

const TITRES = ["1", "2", "3", "4", "5", "6"].map((t) => ({ valeur: t, libelle: `Titre ${t}` }));

/**
 * Dépenses › Règlements sur ordonnances › Traitement du mois : pour le mois de la barre du haut, le lot
 * XRGV utilisé, le statut de chaque règlement (retenu, hors SROT, à classer, doublon), la conservation,
 * les décisions sur les règlements à classer, la part reportée dans la SROT et la clôture.
 */
export default function TraitementReglements() {
  const contexte = useContexteRequetesSof();
  const { hasAnyRole } = useAuth();
  const estChef = hasAnyRole(["CHEF_SOF"]);
  const [parametres, setParametres] = useSearchParams();
  const [unite, setUnite] = useState<UniteMontant>(UNITE_MONTANT_DEFAUT);
  const [cloture, setCloture] = useState(false);
  const [aDecider, setADecider] = useState<LigneReglement | null>(null);
  const [erreurCalcul, setErreurCalcul] = useState<string | null>(null);
  const [progression, setProgression] = useState<string | null>(null);

  const synthese = useQuery(optionsSyntheseReglements(contexte));
  const donnees = synthese.data;
  const calculer = useCalculerReglements(contexte, (t) => setProgression(t.etat === "EN_ATTENTE" ? "En file d’attente…" : "Classement et report SROT…"));
  const cloturer = useCloturerReglements(contexte);
  const decision = useDecisionReglement(contexte);
  const annee = contexte.fin?.slice(0, 4) ?? "";
  const mois = Number(contexte.fin?.slice(5, 7) ?? 0);
  const nbLignes = donnees?.cartes.reduce((n, c) => n + c.nb, 0) ?? 0;

  const onglets: Array<{ id: Onglet; libelle: string }> = [
    { id: "synthese", libelle: "Synthèse" },
    { id: "lignes", libelle: donnees?.calcul ? `Lignes du mois (${nbLignes.toLocaleString("fr-FR")})` : "Lignes du mois" },
    { id: "srot", libelle: "Par ligne SROT" },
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

  async function retirerDecision(ligne: LigneReglement) {
    try {
      await decision.mutateAsync({ annuler: ligne.id });
      toast.success("Décision retirée : le règlement est de nouveau à classer.");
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
        description={`Règlements sur ordonnances : ${nomMois(mois)} ${annee}. Seule la part des règlements est reportée : les autres sources des lignes SROT ne changent pas.`}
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
        onglets={<BarreOnglets nom="Traitement des règlements sur ordonnances" onglets={onglets} actif={onglet} onChange={changerOnglet} fin={<SofUniteSeg value={unite} onChange={setUnite} />} />}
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
              ? "Le lot XRGV ne couvre pas ce mois : importez le fichier ou relancez l’extraction, puis calculez."
              : estChef
                ? "Le mois n’est pas encore calculé : lancez le calcul."
                : "Le mois n’est pas encore calculé. Le chef SOF lance le calcul."}
          </Vide>
        ) : onglet === "synthese" ? (
          <OngletSynthese synthese={donnees} unite={unite} />
        ) : onglet === "lignes" ? (
          <OngletLignes unite={unite} peutDecider={estChef && !moisClos} onDecider={setADecider} onRetirer={(l) => void retirerDecision(l)} />
        ) : (
          <OngletParLigne mois={mois} unite={unite} />
        )}
      </div>

      {cloture ? (
        <DialogConfirmation
          titre={`Clôturer jusqu’à ${nomMois(mois)} ${annee} ?`}
          description="Le lot couvre le mois, aucun règlement n’est à classer et la conservation est juste. Ces mois ne se recalculeront plus et leurs décisions ne changeront plus. Les mois suivants restent ouverts."
          bouton="Clôturer"
          onConfirmer={async () => {
            await cloturer.mutateAsync();
            toast.success(`Clôturé jusqu’à ${nomMois(mois)} ${annee}.`);
          }}
          onFermer={() => setCloture(false)}
        />
      ) : null}
      {aDecider ? <DialogDecider ligne={aDecider} onDecider={(d) => decision.mutateAsync(d)} onFermer={() => setADecider(null)} /> : null}
    </div>
  );
}

// ------------------------------------------------------------------ carte du lot

function CarteLot({ synthese, progression, erreur }: { synthese: SyntheseReglements | undefined; progression: string | null; erreur: string | null }) {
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
      <span className="font-semibold text-[#0f172a]">Lot XRGV utilisé</span>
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
          <Link className="inline-flex items-center gap-1 underline" to={IMPORT_XRGV}>
            <Upload size={13} /> Imports › Extractions DC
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

function OngletSynthese({ synthese, unite }: { synthese: SyntheseReglements; unite: UniteMontant }) {
  const c = synthese.conservation;
  const ecarts = synthese.calcul?.ecarts_report ?? [];
  return (
    <div className="flex flex-col gap-[18px]">
      <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        {synthese.cartes.map((carte) => (
          <div key={carte.statut} className="rounded-lg border border-[#e2e8f0] bg-white px-4 py-3" data-testid={`carte-${carte.statut}`}>
            <span className={cn("rounded-full px-2 py-0.5 text-[11.5px] font-semibold", COULEURS_STATUT[carte.statut])}>{carte.libelle}</span>
            <div className="mt-2 text-[20px] font-bold text-[#0f172a]" style={MONO}>
              {formaterSelonUnite(carte.montant, unite)}
            </div>
            <div className="text-[12px] text-[#64748b]">{carte.nb.toLocaleString("fr-FR")} règlement(s)</div>
          </div>
        ))}
      </div>
      {c ? (
        <p
          className={cn("m-0 flex items-center gap-1.5 rounded-lg border px-4 py-2.5 text-[13px]", c.ok ? "border-[#bfe0cb] bg-[#e5f3ea] text-[#1e6650]" : "border-[#fca5a5] bg-[#fef2f2] text-[#be123c]")}
          data-testid="conservation"
        >
          {c.ok ? <CircleCheck size={15} /> : <AlertTriangle size={15} />}
          {c.ok ? "Conservation" : "Conservation fausse"} : {formaterSelonUnite(c.total_lot, unite)} = retenu {formaterSelonUnite(c.retenu, unite)} + hors SROT {formaterSelonUnite(c.hors_srot, unite)} + à classer{" "}
          {formaterSelonUnite(c.a_classer, unite)}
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
          <Section titre="Report SROT" sousTitre={ecarts.length === 0 ? "Aucune ligne SROT modifiée au dernier calcul." : "Lignes SROT modifiées au dernier calcul (part des règlements)."}>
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
  onDecider: (l: LigneReglement) => void;
  onRetirer: (l: LigneReglement) => void;
}) {
  const contexte = useContexteRequetesSof();
  const [filtres, setFiltres] = useState<FiltresLignesReglements>({ page: 1, par_page: 25 });
  const lignes = useQuery(optionsLignesReglements(contexte, filtres));
  const srot = useQuery(optionsEtatSrotReglements(contexte));
  const codes = (srot.data?.blocs ?? []).flatMap((b) => b.lignes.map((l) => ({ valeur: l.code, libelle: `${l.code} · ${l.libelle}` })));
  const maj = (champ: Partial<FiltresLignesReglements>) => setFiltres((avant) => ({ ...avant, page: 1, ...champ }));
  const d = lignes.data;

  return (
    <Section
      titre="Règlements du mois"
      sousTitre={d ? `${d.total.toLocaleString("fr-FR")} règlement(s) · ${formaterSelonUnite(d.montant, unite)}` : undefined}
      outils={
        <>
          <Liste libelle="Statut" valeur={filtres.statut} options={STATUTS} onChange={(v) => maj({ statut: v as StatutReglement | undefined })} />
          <Liste libelle="Ligne SROT" valeur={filtres.code} options={codes} onChange={(v) => maj({ code: v })} tous="Toutes" />
          <Liste libelle="Titre" valeur={filtres.titre} options={TITRES} onChange={(v) => maj({ titre: v })} />
          <Recherche valeur={filtres.q} onChange={(v) => maj({ q: v })} placeholder="Ordonnance, bénéficiaire, nature…" />
        </>
      }
    >
      {lignes.isPending ? (
        <Chargement compact />
      ) : lignes.isError || !d ? (
        <Vide>{messageErreur(lignes.error)}</Vide>
      ) : d.items.length === 0 ? (
        <p className="m-0 px-4 py-6 text-center text-[13px] text-[#64748b]">Aucun règlement ne correspond aux filtres.</p>
      ) : (
        <TableReglements
          lignes={d.items}
          unite={unite}
          actions={
            peutDecider
              ? (l) =>
                  l.statut.code === "A_CLASSER" ? (
                    <button type="button" className={PETIT_BOUTON} onClick={() => onDecider(l)}>
                      Décider
                    </button>
                  ) : l.decision ? (
                    <button type="button" className={PETIT_BOUTON} onClick={() => onRetirer(l)} title="Le règlement redevient à classer">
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

// ------------------------------------------------------------------ Par ligne SROT

function OngletParLigne({ mois, unite }: { mois: number; unite: UniteMontant }) {
  const contexte = useContexteRequetesSof();
  const srot = useQuery(optionsEtatSrotReglements(contexte));
  if (srot.isPending) return <Chargement />;
  if (srot.isError || !srot.data) return <Vide>{messageErreur(srot.error)}</Vide>;
  return <TableauMois etat={srot.data} mois={mois} unite={unite} />;
}

function TableauMois({ etat, mois, unite }: { etat: EtatSrotReglements; mois: number; unite: UniteMontant }) {
  const i = mois - 1;
  const nonNul = (m: string) => Number(m) !== 0;
  return (
    <Section titre={`Part des règlements par ligne SROT · ${nomMois(mois)} ${etat.exercice}`} sousTitre="Les lignes sans montant ce mois-ci ne sont pas montrées.">
      <table className={TABLE}>
        <thead>
          <tr className={ENTETE}>
            <th className={cn(TH, "text-left")}>Ligne SROT</th>
            <th className={cn(TH, "text-left")}>Code</th>
            <th className={cn(TH, "text-right")}>Montant du mois</th>
          </tr>
        </thead>
        <tbody>
          {etat.blocs.map((b) => (
            <BlocMois key={b.bloc} titre={b.titre} total={b.mois[i]} unite={unite}>
              {b.lignes
                .filter((l) => nonNul(l.mois[i]))
                .map((l) => (
                  <tr key={l.code} className={LIGNE_SURVOL}>
                    <td className={cn(TD, "pl-8")}>{l.libelle}</td>
                    <td className={cn(TD, "font-semibold text-[#1e6650]")} style={MONO}>
                      {l.code}
                    </td>
                    <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                      {afficher(l.mois[i], unite)}
                    </td>
                  </tr>
                ))}
            </BlocMois>
          ))}
          <tr className={LIGNE_TOTAL}>
            <td className={TD} colSpan={2}>
              Retenu en SROT
            </td>
            <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
              {afficher(etat.total.mois[i], unite)}
            </td>
          </tr>
        </tbody>
      </table>
    </Section>
  );
}

function BlocMois({ titre, total, unite, children }: { titre: string; total: string; unite: UniteMontant; children: ReactNode }) {
  return (
    <>
      <tr className="font-semibold [&>td]:bg-[#f1f5f9]">
        <td className={TD} colSpan={2}>
          {titre}
        </td>
        <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
          {afficher(total, unite)}
        </td>
      </tr>
      {children}
    </>
  );
}

// ------------------------------------------------------------------ Décider

function DialogDecider({
  ligne,
  onDecider,
  onFermer,
}: {
  ligne: LigneReglement;
  onDecider: (d: { id: number; code_srot?: string; motif_hors?: string; commentaire: string }) => Promise<unknown>;
  onFermer: () => void;
}) {
  const referentiel = useQuery({ queryKey: clesReferentielReglements.tout(), queryFn: ({ signal }) => apiReferentielReglements.obtenir(signal) });
  const [hors, setHors] = useState(false);
  const [code, setCode] = useState("");
  const [motif, setMotif] = useState("");
  const [commentaire, setCommentaire] = useState("");
  const [erreurs, setErreurs] = useState<Record<string, string>>({});
  const [erreur, setErreur] = useState<string | null>(null);
  const [enCours, setEnCours] = useState(false);

  async function enregistrer() {
    setEnCours(true);
    setErreurs({});
    setErreur(null);
    try {
      await onDecider({ id: ligne.id, ...(hors ? { motif_hors: motif } : { code_srot: code }), commentaire });
      toast.success("Décision enregistrée : elle sera gardée à la relance.");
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
            <DialogTitle>Décider · règlement à classer</DialogTitle>
            <DialogDescription>
              {dateFr(ligne.date)} · ordonnance {ligne.ordonnance ?? "—"} · n° {ligne.numero_reglement ?? "—"} · {afficher(ligne.montant, "F")}
            </DialogDescription>
          </DialogHeader>
          <p className="m-0 rounded-md border border-[#fde68a] bg-[#fffbeb] px-3 py-2 text-[13px] text-[#92400e]">{ligne.raison ?? "Aucune règle ne s’applique."}</p>
          <div className="flex gap-4 text-[13px] font-semibold text-[#334155]">
            <label className="flex items-center gap-2">
              <input type="radio" name="resultat" checked={!hors} onChange={() => setHors(false)} className="accent-[#1e6650]" /> Ligne SROT
            </label>
            <label className="flex items-center gap-2">
              <input type="radio" name="resultat" checked={hors} onChange={() => setHors(true)} className="accent-[#1e6650]" /> Hors SROT
            </label>
          </div>
          {hors ? (
            <label className={ETIQUETTE}>
              Motif
              <input aria-label="Motif hors SROT" className={champ} list="motifs-decision" value={motif} onChange={(e) => setMotif(e.target.value)} />
              <datalist id="motifs-decision">
                {(referentiel.data?.options.motifs ?? []).map((m) => (
                  <option key={m} value={m} />
                ))}
              </datalist>
              {erreurs.motif_hors ? <span className="text-[12px] font-normal tracking-normal text-[#b91c1c] normal-case">{erreurs.motif_hors}</span> : null}
            </label>
          ) : (
            <label className={ETIQUETTE}>
              Ligne SROT
              <select aria-label="Ligne SROT de la décision" className={champ} value={code} onChange={(e) => setCode(e.target.value)}>
                <option value="">Choisir…</option>
                {(referentiel.data?.options.lignes_srot ?? []).map((l) => (
                  <option key={l.code} value={l.code}>
                    {l.code} · {l.libelle}
                  </option>
                ))}
              </select>
              {erreurs.code_srot ? <span className="text-[12px] font-normal tracking-normal text-[#b91c1c] normal-case">{erreurs.code_srot}</span> : null}
            </label>
          )}
          <label className={ETIQUETTE}>
            Commentaire (obligatoire)
            <textarea aria-label="Commentaire" className={cn(champ, "h-20 py-2")} value={commentaire} onChange={(e) => setCommentaire(e.target.value)} />
            {erreurs.commentaire ? <span className="text-[12px] font-normal tracking-normal text-[#b91c1c] normal-case">{erreurs.commentaire}</span> : null}
          </label>
          {erreur ? (
            <p role="alert" className="m-0 rounded-md border border-[#fecaca] bg-[#fef2f2] px-3 py-2 text-[13px] text-[#b91c1c]">
              {erreur}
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
