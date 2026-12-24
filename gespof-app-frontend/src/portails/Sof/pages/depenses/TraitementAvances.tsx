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
import { apiReferentielAvancesBudget, clesReferentielAvancesBudget } from "@/portails/Sof/api/referentiels/referentielAvancesBudget";
import {
  optionsControlesAvances,
  optionsEtatSrotAvances,
  optionsLignesAvances,
  optionsSyntheseAvances,
  useAnnulerDecisionAvances,
  useCalculerAvances,
  useCloturerAvances,
  useDeciderAvances,
  type DecisionAvances,
  type EtatSrotAvances,
  type ExerciceAvanceBudget,
  type FiltresLignesAvances,
  type LotAvances,
  type ReglementAvance,
  type StatutAvance,
  type SyntheseAvances,
} from "@/portails/Sof/api/depenses/traitement-avances";
import { COULEURS_STATUT, EXERCICES, IMPORT_IG, REFERENTIEL, STATUTS, afficher, nomMois } from "@/portails/Sof/components/depenses-avances/commun";
import { TableAvances } from "@/portails/Sof/components/depenses-avances/TableAvances";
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

/** Pourquoi une ligne est à décider, quand l'état SROT n'a pas d'explication pour son motif. */
const POURQUOI_A_CLASSER = "Nature à 2 chiffres absente du référentiel : aucune ligne SROT ne s’applique.";

/**
 * Dépenses › Avances au budget › Traitement du mois : pour le mois de la barre du haut, les deux lots
 * IG utilisés (4701-5 et 4706-1), le statut de chaque règlement (retenu, hors SROT, à classer), la
 * conservation, les décisions sur les lignes à classer ou sans nature, la part du mois par ligne SROT
 * et la clôture.
 */
export default function TraitementAvances() {
  const contexte = useContexteRequetesSof();
  const { hasAnyRole } = useAuth();
  const estChef = hasAnyRole(["CHEF_SOF"]);
  const [parametres, setParametres] = useSearchParams();
  const [unite, setUnite] = useState<UniteMontant>(UNITE_MONTANT_DEFAUT);
  const [cloture, setCloture] = useState(false);
  const [aDecider, setADecider] = useState<ReglementAvance | null>(null);
  const [erreurCalcul, setErreurCalcul] = useState<string | null>(null);
  const [progression, setProgression] = useState<string | null>(null);

  const synthese = useQuery(optionsSyntheseAvances(contexte));
  const donnees = synthese.data;
  const srot = useQuery({ ...optionsEtatSrotAvances(contexte), enabled: Boolean(donnees?.calcul) });
  const calculer = useCalculerAvances(contexte, (t) => setProgression(t.etat === "EN_ATTENTE" ? "En file d’attente…" : "Classement et report SROT…"));
  const cloturer = useCloturerAvances(contexte);
  const decider = useDeciderAvances(contexte);
  const annuler = useAnnulerDecisionAvances(contexte);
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

  async function retirerDecision(ligne: ReglementAvance) {
    try {
      await annuler.mutateAsync(ligne.id);
      toast.success("Décision retirée : le règlement suit de nouveau le référentiel.");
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
        description={`Avances au budget : ${nomMois(mois)} ${annee}. Seule la part des avances est reportée sur les lignes SROT : les autres sources ne changent pas.`}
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
        onglets={<BarreOnglets nom="Traitement des avances au budget" onglets={onglets} actif={onglet} onChange={changerOnglet} fin={<SofUniteSeg value={unite} onChange={setUnite} />} />}
      />

      <CartesLots synthese={donnees} progression={calculer.isPending ? progression : null} erreur={erreurCalcul} />

      <div role="tabpanel">
        {synthese.isPending ? (
          <Chargement />
        ) : synthese.isError || !donnees ? (
          <Vide>{messageErreur(synthese.error)}</Vide>
        ) : !donnees.calcul ? (
          <Vide>
            {donnees.source_manquante
              ? "Un des deux lots IG ne couvre pas ce mois : importez le fichier ou relancez l’extraction (un fichier sans ligne suffit pour un compte sans opération), puis calculez."
              : estChef
                ? "Le mois n’est pas encore calculé : lancez le calcul."
                : "Le mois n’est pas encore calculé. Le chef SOF lance le calcul."}
          </Vide>
        ) : onglet === "synthese" ? (
          <OngletSynthese synthese={donnees} srot={srot.data} mois={mois} unite={unite} />
        ) : onglet === "lignes" ? (
          <OngletLignes srot={srot.data} unite={unite} peutDecider={estChef && !moisClos} onDecider={setADecider} onRetirer={(l) => void retirerDecision(l)} />
        ) : (
          <OngletSrot srot={srot.data} chargement={srot.isPending} mois={mois} annee={annee} unite={unite} />
        )}
      </div>

      {cloture ? (
        <DialogConfirmation
          titre={`Clôturer jusqu’à ${nomMois(mois)} ${annee} ?`}
          description="Les deux lots couvrent le mois, aucune ligne n’est à classer et la conservation est juste. Ces mois ne se recalculeront plus et leurs décisions ne changeront plus. Les mois suivants restent ouverts."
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
          ligne={aDecider}
          annee={Number(annee) || null}
          pourquoi={(aDecider.motif ? srot.data?.hors_srot.find((h) => h.motif === aDecider.motif)?.explication : null) ?? (aDecider.statut.code === "A_CLASSER" ? POURQUOI_A_CLASSER : aDecider.motif)}
          motifs={(srot.data?.hors_srot ?? []).map((h) => h.motif).filter(Boolean)}
          onDecider={(d) => decider.mutateAsync(d)}
          onFermer={() => setADecider(null)}
        />
      ) : null}
    </div>
  );
}

// ------------------------------------------------------------------ cartes des lots

function CartesLots({ synthese, progression, erreur }: { synthese: SyntheseAvances | undefined; progression: string | null; erreur: string | null }) {
  if (erreur) {
    return (
      <div role="alert" className="rounded-lg border border-[#fca5a5] bg-[#fef2f2] px-4 py-3">
        <p className="m-0 text-[13.5px] font-semibold text-[#991b1b]">Calcul impossible</p>
        <p className="m-0 mt-1 text-[12.5px] leading-relaxed text-[#b91c1c]">{erreur}</p>
      </div>
    );
  }
  if (!synthese) return null;
  const calcul = synthese.calcul;
  return (
    <div className="flex flex-col gap-2">
      {synthese.lots.map((l) => (
        <CarteLot key={l.source} lot={l} />
      ))}
      <div className="flex flex-wrap items-center gap-x-4 gap-y-1 px-1 text-[12.5px] text-[#475569]">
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
    </div>
  );
}

function CarteLot({ lot: l }: { lot: LotAvances }) {
  const lot = l.lot;
  return (
    <div
      className={cn("flex flex-wrap items-center gap-x-4 gap-y-1 rounded-lg border bg-white px-4 py-2.5 text-[12.5px] text-[#475569]", l.couvre_le_mois ? "border-[#e2e8f0]" : "border-[#fca5a5]")}
      data-testid={`lot-${l.prefixe}`}
    >
      <span className="font-semibold text-[#0f172a]">Lot IG {l.prefixe}</span>
      {lot ? (
        <span>
          {lot.origine} · au {dateFr(lot.date_fin)} · {lot.nb_lignes.toLocaleString("fr-FR")} ligne{lot.nb_lignes > 1 ? "s" : ""} · importé le {dateHeureFr(lot.importe_le)}
        </span>
      ) : (
        <span>Aucun lot pour l’exercice</span>
      )}
      {lot?.lot_vide ? <span className="text-[#64748b]">{lot.lot_vide}</span> : null}
      {lot && !l.couvre_le_mois ? <span className="font-semibold text-[#be123c]">Ne couvre pas le mois</span> : null}
    </div>
  );
}

// ------------------------------------------------------------------ Synthèse

function OngletSynthese({ synthese, srot, mois, unite }: { synthese: SyntheseAvances; srot: EtatSrotAvances | undefined; mois: number; unite: UniteMontant }) {
  const c = synthese.conservation;
  const ecarts = synthese.calcul?.ecarts_report ?? [];
  const horsDuMois = (srot?.hors_srot ?? []).filter((h) => Number(h.mois[mois - 1] ?? 0) !== 0);
  const detail = (statut: StatutAvance): string => {
    if (statut === "RETENU") return synthese.par_ligne.map((l) => `${l.code} ${formaterSelonUnite(l.montant, unite)}`).join(" · ");
    if (statut === "HORS_SROT") return horsDuMois.map((h) => `${h.motif.toLowerCase()} ${formaterSelonUnite(h.mois[mois - 1], unite)}`).join(" · ");
    return "";
  };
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
              {detail(carte.statut) ? ` · ${detail(carte.statut)}` : ""}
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
          <Section titre="Report SROT" sousTitre={ecarts.length === 0 ? "Aucune ligne SROT modifiée au dernier calcul." : "Lignes SROT modifiées au dernier calcul (part des avances)."}>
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
  srot,
  unite,
  peutDecider,
  onDecider,
  onRetirer,
}: {
  srot: EtatSrotAvances | undefined;
  unite: UniteMontant;
  peutDecider: boolean;
  onDecider: (l: ReglementAvance) => void;
  onRetirer: (l: ReglementAvance) => void;
}) {
  const contexte = useContexteRequetesSof();
  const [filtres, setFiltres] = useState<FiltresLignesAvances>({ page: 1, par_page: 25 });
  const lignes = useQuery(optionsLignesAvances(contexte, filtres));
  const controles = useQuery(optionsControlesAvances(contexte));
  const maj = (champ: Partial<FiltresLignesAvances>) => setFiltres((avant) => ({ ...avant, page: 1, ...champ }));
  const d = lignes.data;
  const motifs = (srot?.hors_srot ?? []).filter((h) => h.motif !== "").map((h) => ({ valeur: h.motif, libelle: h.motif }));
  const codes = (srot?.blocs ?? []).flatMap((b) => b.lignes).map((l) => ({ valeur: l.code, libelle: `${l.code} · ${l.libelle}` }));
  const comptes = [...new Set((controles.data?.par_compte ?? []).map((c) => c.compte).filter((c): c is string => c !== null))].map((c) => ({ valeur: c, libelle: c }));

  return (
    <Section
      titre="Règlements du mois"
      sousTitre={d ? `${d.total.toLocaleString("fr-FR")} règlement(s) · ${formaterSelonUnite(d.montant, unite)}` : undefined}
      outils={
        <>
          <Liste libelle="Statut" valeur={filtres.statut} options={STATUTS} onChange={(v) => maj({ statut: v as StatutAvance | undefined })} />
          <Liste libelle="Motif" valeur={filtres.motif} options={motifs} onChange={(v) => maj({ motif: v })} />
          <Liste libelle="Compte" valeur={filtres.compte} options={comptes} onChange={(v) => maj({ compte: v })} />
          <Liste libelle="Exercice" valeur={filtres.exercice} options={EXERCICES} onChange={(v) => maj({ exercice: v as ExerciceAvanceBudget | undefined })} />
          <Liste libelle="Ligne SROT" valeur={filtres.code} options={codes} onChange={(v) => maj({ code: v })} tous="Toutes" />
          <Recherche valeur={filtres.q} onChange={(v) => maj({ q: v })} placeholder="Bénéficiaire, n° de règlement…" />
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
        <TableAvances
          lignes={d.items}
          unite={unite}
          actions={
            peutDecider
              ? (l) =>
                  l.decision ? (
                    <button type="button" className={PETIT_BOUTON} onClick={() => onRetirer(l)} title="Le règlement suit de nouveau le référentiel">
                      <Undo2 size={13} /> Retirer la décision
                    </button>
                  ) : l.decidable ? (
                    <button type="button" className={PETIT_BOUTON} onClick={() => onDecider(l)}>
                      Décider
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

function OngletSrot({ srot, chargement, mois, annee, unite }: { srot: EtatSrotAvances | undefined; chargement: boolean; mois: number; annee: string; unite: UniteMontant }) {
  if (chargement) return <Chargement compact />;
  if (!srot) return <Vide>État SROT indisponible.</Vide>;
  return (
    <Section titre={`Par ligne SROT · ${nomMois(mois)} ${annee}`} sousTitre="Part des avances du mois, en deux blocs : avances antérieures, puis de l’exercice.">
      <table className={TABLE} data-testid="par-ligne-srot">
        <thead>
          <tr className={ENTETE}>
            <th className={cn(TH, "text-left")}>Ligne SROT</th>
            <th className={cn(TH, "text-left")}>Code</th>
            <th className={cn(TH, "text-right")}>
              {nomMois(mois)} {annee}
            </th>
          </tr>
        </thead>
        <tbody>
          {srot.blocs.map((b) => {
            const lignes = b.lignes.filter((l) => Number(l.mois[mois - 1] ?? 0) !== 0);
            return [
              <tr key={b.exercice.code} className="font-semibold [&>td]:bg-[#eef2f6]">
                <td className={TD} colSpan={2}>
                  {b.titre}
                </td>
                <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                  {afficher(b.mois[mois - 1] ?? "0", unite)}
                </td>
              </tr>,
              ...(lignes.length === 0
                ? [
                    <tr key={`${b.exercice.code}-vide`}>
                      <td className={cn(TD, "pl-8 text-[#94a3b8] italic")} colSpan={3}>
                        Aucune ligne ce mois-ci.
                      </td>
                    </tr>,
                  ]
                : lignes.map((l) => (
                    <tr key={`${b.exercice.code}-${l.code}`} className={LIGNE_SURVOL}>
                      <td className={cn(TD, "pl-8")}>{l.libelle}</td>
                      <td className={cn(TD, "text-[#1e6650]")} style={MONO}>
                        {l.code}
                      </td>
                      <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                        {afficher(l.mois[mois - 1], unite)}
                      </td>
                    </tr>
                  ))),
            ];
          })}
          <tr className={LIGNE_TOTAL}>
            <td className={TD} colSpan={2}>
              Retenu en SROT
            </td>
            <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO} data-testid="retenu-du-mois">
              {afficher(srot.total.mois[mois - 1] ?? "0", unite)}
            </td>
          </tr>
        </tbody>
      </table>
    </Section>
  );
}

// ------------------------------------------------------------------ Décision

function DialogDecision({
  ligne,
  annee,
  pourquoi,
  motifs,
  onDecider,
  onFermer,
}: {
  ligne: ReglementAvance;
  annee: number | null;
  pourquoi: string | null;
  motifs: string[];
  onDecider: (d: DecisionAvances) => Promise<unknown>;
  onFermer: () => void;
}) {
  const referentiel = useQuery({ queryKey: clesReferentielAvancesBudget.tout(annee), queryFn: ({ signal }) => apiReferentielAvancesBudget.obtenir(annee, signal) });
  const [hors, setHors] = useState(ligne.statut.code === "HORS_SROT");
  const [code, setCode] = useState("");
  const [motif, setMotif] = useState(ligne.motif ?? "");
  const [commentaire, setCommentaire] = useState("");
  const [erreurs, setErreurs] = useState<Record<string, string>>({});
  const [erreur, setErreur] = useState<string | null>(null);
  const [enCours, setEnCours] = useState(false);
  const titre = ligne.statut.code === "A_CLASSER" ? "à classer" : (ligne.motif ?? "hors SROT").toLowerCase();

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
  const erreurChamp = (cle: string) => (erreurs[cle] ? <span className="text-[12px] font-normal tracking-normal text-[#b91c1c] normal-case">{erreurs[cle]}</span> : null);
  return (
    <Dialog open onOpenChange={(o) => (o || enCours ? undefined : onFermer())}>
      <DialogContent className={DIALOG}>
        <div className={DIALOG_CORPS}>
          <DialogHeader>
            <DialogTitle>Décider · {titre}</DialogTitle>
            <DialogDescription>
              {dateFr(ligne.date)} · {ligne.beneficiaire ?? "—"} · {afficher(ligne.montant, "F")}
            </DialogDescription>
          </DialogHeader>
          <p className="m-0 rounded-md border border-[#fde68a] bg-[#fffbeb] px-3 py-2 text-[13px] text-[#92400e]">
            {ligne.compte ?? "—"} · {ligne.exercice.libelle.toLowerCase()} · nature {ligne.nature ?? "vide"}. {pourquoi ?? "Aucune règle ne s’applique."}
          </p>
          <div className="flex gap-4 text-[13px] font-semibold text-[#334155]">
            <label className="flex items-center gap-2">
              <input type="radio" name="resultat" checked={hors} onChange={() => setHors(true)} className="accent-[#1e6650]" /> {ligne.statut.code === "HORS_SROT" ? "Garder hors SROT" : "Hors SROT"}
            </label>
            <label className="flex items-center gap-2">
              <input type="radio" name="resultat" checked={!hors} onChange={() => setHors(false)} className="accent-[#1e6650]" /> Ligne SROT
            </label>
          </div>
          {hors ? (
            <label className={ETIQUETTE}>
              Motif
              <input aria-label="Motif hors SROT" className={champ} list="motifs-decision-avances" value={motif} onChange={(e) => setMotif(e.target.value)} />
              <datalist id="motifs-decision-avances">
                {motifs.map((m) => (
                  <option key={m} value={m} />
                ))}
              </datalist>
              {erreurChamp("motif_hors")}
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
              {erreurChamp("code_srot")}
            </label>
          )}
          <label className={ETIQUETTE}>
            Commentaire (obligatoire)
            <textarea aria-label="Commentaire" className={cn(champ, "h-20 py-2")} value={commentaire} onChange={(e) => setCommentaire(e.target.value)} />
            {erreurChamp("commentaire")}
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
