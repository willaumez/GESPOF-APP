import { useCallback, useState, type ReactNode } from "react";
import { Link, useSearchParams } from "react-router-dom";
import { useQuery } from "@tanstack/react-query";
import { AlertTriangle, ArrowDown, ArrowUp, Calculator, CircleCheck, Link2, Loader2, Lock, Play, RotateCcw, Undo2, Unlink, XCircle } from "lucide-react";
import { toast } from "sonner";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { ExportExcel } from "@/portails/Sof/components/export/ExportExcel";
import {
  feuilleLignesSrot,
  feuilleNaturesAVerifier,
  feuilleStatuts,
  feuilleTransfertsFiscaux,
  nomFichier,
  toutesLesLignes,
} from "@/portails/Sof/lib/export-recettes";
import { SofUniteSeg } from "@/portails/Sof/components/SofUniteSeg";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/shared/components/ui/dialog";
import { GespofLoader } from "@/shared/components/GespofLoader";
import { useContexteRequetesSof } from "@/portails/Sof/hooks/useContexteRequetesSof";
import { useExtractionAutomatique, useSuiviExtraction } from "@/portails/Sof/hooks/useExtractionMois";
import { useAuth } from "@/shared/hooks/use-auth";
import { cn } from "@/shared/lib/utils";
import { formaterSelonUnite, UNITE_MONTANT_DEFAUT, type UniteMontant } from "@/portails/Sof/lib/unite-montant";
import type { ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";
import {
  clesFiscales,
  lireAppariements,
  optionsAppariements,
  optionsOperationsFiscales,
  optionsSyntheseFiscale,
  useCloturerFiscal,
  useDeciderFiscal,
  useExtraireFiscal,
  type AlerteFiscale,
  type DecisionFiscale,
  type FiltresOperationsFiscales,
  type NatureAVerifier,
  type OperationFiscale,
  type PriseEnCharge,
  type SyntheseFiscale,
  type VueAppariements,
} from "@/portails/Sof/api/recettes/traitement-fiscal";
import {
  BarreOnglets,
  Champ,
  Chargement,
  DialogConfirmation,
  Liste,
  Pagination,
  Recherche,
  SaisieMotif,
  SansExtraction,
  Section,
  Vide,
} from "@/portails/Sof/components/traitement-recettes/elements";
import {
  BOUTON,
  BOUTON_VERT,
  DIALOG,
  DIALOG_CORPS,
  DIALOG_PIED,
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
  erreursChamps,
  messageErreur,
} from "@/portails/Sof/components/traitement-recettes/styles";

type Onglet = "synthese" | "operations" | "appariement" | "natures";

const ONGLETS: Array<{ id: Onglet; libelle: string }> = [
  { id: "synthese", libelle: "Synthèse" },
  { id: "operations", libelle: "Opérations" },
  { id: "appariement", libelle: "Transferts ↔ prises en charge" },
  { id: "natures", libelle: "Natures à vérifier" },
];

const REFERENTIEL = "/sof/referentiels/recettes-fiscales";

type AllerVers = (onglet: Onglet, filtres?: FiltresOperationsFiscales) => void;

/**
 * Recettes fiscales › Traitement du mois. Période = plage de la barre du haut : extraction Oracle
 * des comptes du référentiel, vérification (opérations, appariements, natures), clôture.
 */
export default function TraitementFiscal() {
  const contexte = useContexteRequetesSof();
  const { hasAnyRole } = useAuth();
  const estChef = hasAnyRole(["CHEF_SOF"]);
  const [parametres, setParametres] = useSearchParams();
  const onglet: Onglet = ONGLETS.find((o) => o.id === parametres.get("onglet"))?.id ?? "synthese";
  const [unite, setUnite] = useState<UniteMontant>(UNITE_MONTANT_DEFAUT);
  /** Filtres demandés par une alerte ou une ligne de synthèse ; la clé remonte l'onglet. */
  const [demande, setDemande] = useState<{ cle: number; filtres: FiltresOperationsFiscales }>({ cle: 0, filtres: {} });
  const suivi = useSuiviExtraction("fiscal", contexte);
  const [cloture, setCloture] = useState(false);

  const synthese = useQuery(optionsSyntheseFiscale(contexte));
  const execution = synthese.data?.execution ?? null;
  const modifiable = estChef && execution?.statut === "OUVERTE";

  const extraire = useExtraireFiscal(contexte, suivi.surProgression);
  const cloturer = useCloturerFiscal(contexte);
  const decider = useDeciderFiscal(contexte);

  const allerVers: AllerVers = (id, filtres = {}) => {
    setDemande((d) => ({ cle: d.cle + 1, filtres }));
    const p = new URLSearchParams(parametres);
    p.set("onglet", id);
    setParametres(p, { replace: true });
  };

  function lancerExtraction() {
    return suivi.executer(
      () => extraire.mutateAsync(),
      (res) => {
        toast.success(
          res.extraction ? `${(res.extraction.operations ?? 0).toLocaleString("fr-FR")} opération(s) extraites · décisions conservées.` : "Extraction terminée.",
        );
      },
    );
  }

  // Rien dans PostgreSQL pour cette période : charger depuis Oracle, sans attendre un clic.
  const raisonSansExtraction = useExtractionAutomatique({
    domaine: "fiscal",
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

  const boutonExport = (
    <ExportExcel
      titre="Traitement des recettes fiscales"
      fichier={nomFichier("Traitement-Fiscal", contexte)}
      disabled={!execution || occupe}
      note="Montants en FCFA. La liste détaillée des opérations n’est pas exportée : elle compte des dizaines de milliers de lignes par mois."
      feuilles={
        synthese.data
          ? [
              { id: "synthese", libelle: "Synthèse", lignes: () => feuilleStatuts(synthese.data) },
              { id: "lignes", libelle: "Par ligne SROT", lignes: () => feuilleLignesSrot(synthese.data) },
              {
                id: "transferts",
                libelle: "Sans prise en charge",
                cle: clesFiscales.synthese(contexte),
                charger: async (max, signal) =>
                  feuilleTransfertsFiscaux(
                    await toutesLesLignes(
                      (page, par_page) => lireAppariements(contexte, { vue: "sans_pec", page, par_page }, { signal }),
                      max,
                    ),
                  ),
              },
              { id: "natures", libelle: "Natures à vérifier", lignes: () => feuilleNaturesAVerifier(synthese.data.natures_a_verifier) },
            ]
          : []
      }
    />
  );

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        title="Traitement du mois"
        description={`Du ${dateFr(contexte.debut)} au ${dateFr(contexte.fin)} : recettes des impôts, hors pétrole et douanes.`}
        actions={
          estChef ? (
            <div className="flex flex-wrap gap-2">
              {boutonExport}
              {synthese.data?.a_recalculer && modifiable ? (
                <button type="button" className={BOUTON} disabled={occupe} onClick={() => void recalculer()}>
                  {decider.isPending ? <Loader2 size={16} className="animate-spin" /> : <Calculator size={16} />}
                  Recalculer
                </button>
              ) : null}
              <button
                type="button"
                className={BOUTON_VERT}
                disabled={occupe || execution?.statut === "CLOTUREE" || !contexte.debut}
                onClick={() => void lancerExtraction()}
              >
                {extraire.isPending ? <Loader2 size={16} className="animate-spin" /> : execution ? <RotateCcw size={16} /> : <Play size={16} />}
                {execution ? "Relancer" : "Extraire"}
              </button>
              <button type="button" className={BOUTON} disabled={!modifiable || occupe} onClick={() => setCloture(true)}>
                <Lock size={16} />
                Clôturer
              </button>
            </div>
          ) : (
            boutonExport
          )
        }
        onglets={
          <BarreOnglets
            nom="Traitement des recettes fiscales"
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
        ) : onglet === "operations" ? (
          <OngletOperations key={demande.cle} contexte={contexte} unite={unite} modifiable={modifiable} filtresInitiaux={demande.filtres} />
        ) : onglet === "appariement" ? (
          <OngletAppariement contexte={contexte} unite={unite} modifiable={modifiable} />
        ) : (
          <OngletNatures natures={synthese.data.natures_a_verifier} unite={unite} allerVers={allerVers} />
        )}
      </div>

      {cloture ? (
        <DialogConfirmation
          titre="Clôturer la période ?"
          description="La période ne pourra plus être relancée ni corrigée. Les montants retenus sont reportés dans la SROT."
          bouton="Clôturer"
          onConfirmer={async () => {
            await cloturer.mutateAsync();
            toast.success("Période clôturée.");
          }}
          onFermer={() => setCloture(false)}
        />
      ) : null}
    </div>
  );
}

// ------------------------------------------------------------------ bandeau d'état

function Bandeau({ synthese, progression, erreur }: { synthese: SyntheseFiscale | undefined; progression: string | null; erreur: string | null }) {
  if (progression) {
    return (
      <div className="flex flex-col items-center gap-2 rounded-lg border border-[#bfdccf] bg-[#f0f7f4] px-4 py-4" aria-busy="true" aria-live="polite">
        <GespofLoader taille="sm" message={progression} />
        <p className="m-0 text-center text-[12.5px] text-[#475569]">L’extraction d’un mois prend une à trois minutes.</p>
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
        {e.statut === "CLOTUREE" ? <Lock size={13} className="mr-1 inline" /> : null}
        Période {e.statut_libelle.toLowerCase()}
      </span>
      <span>
        Extraite le {dateHeureFr(e.extrait_le)}
        {e.extrait_par ? ` par ${e.extrait_par}` : ""}
      </span>
      {e.statut === "CLOTUREE" ? (
        <span>
          Clôturée le {dateHeureFr(e.cloture_le)}
          {e.cloture_par ? ` par ${e.cloture_par}` : ""}
        </span>
      ) : null}
    </div>
  );
}

// ------------------------------------------------------------------ Synthèse

function OngletSynthese({ synthese, unite, allerVers }: { synthese: SyntheseFiscale; unite: UniteMontant; allerVers: AllerVers }) {
  const c = synthese.conservation;
  return (
    <div className="@container">
      <div className="grid items-start gap-[18px] @min-[860px]:grid-cols-[minmax(0,1fr)_minmax(340px,1fr)]">
        <div className="flex min-w-0 flex-col gap-[18px]">
          <Section titre="Montants par statut" sousTitre="Aucune opération n’est supprimée : extrait = retenu + écarté.">
            <div className="overflow-x-auto">
              <table className={TABLE}>
                <thead>
                  <tr className={ENTETE}>
                    <th className={cn(TH, "text-left")}>Statut</th>
                    <th className={cn(TH, "text-right")}>Opérations</th>
                    <th className={cn(TH, "text-right")}>Montant</th>
                  </tr>
                </thead>
                <tbody>
                  {synthese.statuts.map((s) => (
                    <tr key={s.statut} className={LIGNE_SURVOL}>
                      <td className={TD}>
                        {s.nombre > 0 ? (
                          <button type="button" className="text-left font-medium text-[#1e6650] hover:underline" onClick={() => allerVers("operations", { statut: s.statut })}>
                            {s.libelle}
                          </button>
                        ) : (
                          <span className="text-[#94a3b8]">{s.libelle}</span>
                        )}
                      </td>
                      <td className={cn(TD, "text-right")} style={MONO}>
                        {s.nombre.toLocaleString("fr-FR")}
                      </td>
                      <td className={cn(TD, "text-right")} style={MONO}>
                        {formaterSelonUnite(s.montant, unite)}
                      </td>
                    </tr>
                  ))}
                  <tr className={LIGNE_TOTAL}>
                    <td className={TD}>
                      {c.equilibre ? (
                        <span className="flex items-center gap-1.5">
                          <CircleCheck size={15} /> Extrait, équilibré
                        </span>
                      ) : (
                        <span className="flex items-center gap-1.5 text-[#be123c]">
                          <AlertTriangle size={15} /> Extrait, écart de {formaterSelonUnite(c.ecart, unite)}
                        </span>
                      )}
                    </td>
                    <td className={cn(TD, "text-right")} style={MONO}>
                      {synthese.statuts.reduce((n, s) => n + s.nombre, 0).toLocaleString("fr-FR")}
                    </td>
                    <td className={cn(TD, "text-right")} style={MONO}>
                      {formaterSelonUnite(c.extrait, unite)}
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </Section>

          <Section titre="Retenu par ligne SROT" sousTitre="Montant calculé, avant ajustement.">
            <div className="max-h-[420px] overflow-auto">
              <table className={TABLE}>
                <tbody>
                  {synthese.par_ligne.map((l) => (
                    <tr key={l.ligne_srot ?? "-"} className={LIGNE_SURVOL}>
                      <td className={cn(TD, "w-16 font-semibold text-[#1e6650]")} style={MONO}>
                        {l.ligne_srot ?? "—"}
                      </td>
                      <td className={TD}>
                        <button
                          type="button"
                          className="text-left hover:underline"
                          onClick={() => allerVers("operations", l.ligne_srot ? { ligne_srot: l.ligne_srot } : { anomalie: "NATURE_PETROLIERE" })}
                        >
                          {l.libelle}
                        </button>
                      </td>
                      <td className={cn(TD, "text-right")} style={MONO}>
                        {formaterSelonUnite(l.montant, unite)}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </Section>
        </div>

        <Section titre="À traiter" sousTitre={synthese.alertes.length === 0 ? "Aucune alerte." : `${synthese.alertes.length} point(s)`}>
          {synthese.alertes.length === 0 ? (
            <p className="m-0 px-4 py-3 text-[13px] text-[#64748b]">Rien à traiter pour cette période.</p>
          ) : (
            <ul className="m-0 list-none divide-y divide-[#eef2f4] p-0">
              {synthese.alertes.map((a) => (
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
                        {a.nombre > 0 ? `${formaterSelonUnite(a.montant, unite)} · ` : ""}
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

function ActionAlerte({ alerte, allerVers }: { alerte: AlerteFiscale; allerVers: AllerVers }) {
  const bouton = (libelle: string, onglet: Onglet, filtres?: FiltresOperationsFiscales) => (
    <button type="button" className={PETIT_BOUTON} onClick={() => allerVers(onglet, filtres)}>
      {libelle}
    </button>
  );
  const lien = (libelle: string, vers: string) => (
    <Link className={PETIT_BOUTON} to={vers}>
      {libelle}
    </Link>
  );
  switch (alerte.genre) {
    case "petrole_absente":
    case "petrole_a_qualifier":
      return lien("Recettes pétrolières", "/sof/recettes/petrolieres/traitement");
    case "sans_pec":
      return bouton("Voir les transferts", "appariement");
    case "nature_inconnue":
    case "correspondance_a_confirmer":
      return bouton("Voir les natures", "natures");
    case "nature_petroliere":
      return bouton("Voir les opérations", "operations", { anomalie: "NATURE_PETROLIERE" });
    case "petroliere_probable":
      return bouton("Voir les opérations", "operations", { statut: "RETENUE", compte: alerte.compte });
    case "controle_contentieux":
      return bouton("Voir les opérations", "operations", { statut: "RETENUE", controle: "OUI" });
    case "drhp_absent":
      return lien("Saisir le montant", "/sof/recettes/fiscales/rapprochement?onglet=drhp");
    default:
      return null;
  }
}

// ------------------------------------------------------------------ Opérations

const COULEURS_STATUT = { RETENUE: "bg-[#ecfdf5] text-[#047857]", ECARTEE: "bg-[#f1f5f9] text-[#475569]" };

function BadgeStatut({ o }: { o: OperationFiscale }) {
  return (
    <span
      className={cn(
        "inline-block rounded-full px-2 py-0.5 text-[11.5px] font-semibold",
        o.statut === "RETENUE" ? COULEURS_STATUT.RETENUE : COULEURS_STATUT.ECARTEE,
      )}
    >
      {o.statut_libelle}
    </span>
  );
}

function Classement({ o }: { o: OperationFiscale }) {
  if (o.statut !== "RETENUE") return <span className="text-[#94a3b8]">—</span>;
  return (
    <span className="flex min-w-0 flex-col">
      <span>
        <span className="font-semibold text-[#1e6650]" style={MONO}>
          {o.ligne_srot ?? "—"}
        </span>{" "}
        <span className="text-[12px] text-[#475569]">{o.ligne_srot_libelle ?? "non reportée"}</span>
      </span>
      <span className="text-[11.5px] text-[#64748b]">
        {o.code_rf}
        {o.nature_retenue ? ` · ${o.table_retenue}/${o.nature_retenue} ${o.nature_libelle ?? ""}` : ""}
      </span>
      {o.anomalie_libelle || !o.correspondance_validee || o.controle_contentieux ? (
        <span className="text-[11.5px] font-semibold text-[#b45309]">
          {[o.anomalie_libelle, o.correspondance_validee ? null : "Correspondance à confirmer", o.controle_contentieux ? "Contrôle ou contentieux" : null]
            .filter(Boolean)
            .join(" · ")}
        </span>
      ) : null}
    </span>
  );
}

function OngletOperations({
  contexte,
  unite,
  modifiable,
  filtresInitiaux,
}: {
  contexte: ContexteRequetesSof;
  unite: UniteMontant;
  modifiable: boolean;
  filtresInitiaux: FiltresOperationsFiscales;
}) {
  const [filtres, setFiltres] = useState<FiltresOperationsFiscales>({ ...filtresInitiaux, page: 1, par_page: 25 });
  const [detail, setDetail] = useState<OperationFiscale | null>(null);
  const requete = useQuery(optionsOperationsFiscales(contexte, filtres));
  const changer = useCallback((f: FiltresOperationsFiscales) => setFiltres((a) => ({ ...a, ...f, page: 1 })), []);
  const rechercher = useCallback((recherche: string | undefined) => changer({ recherche }), [changer]);
  const options = requete.data?.options;
  const trier = (tri: string) => changer({ tri, ordre: filtres.tri === tri && filtres.ordre === "desc" ? "asc" : "desc" });
  const entete = (titre: string, tri?: string, droite = false) => (
    <th className={cn(TH, droite ? "text-right" : "text-left")} aria-sort={filtres.tri === tri && tri ? (filtres.ordre === "desc" ? "descending" : "ascending") : undefined}>
      {tri ? (
        <button type="button" className="inline-flex items-center gap-1 uppercase hover:underline" onClick={() => trier(tri)}>
          {titre}
          {filtres.tri === tri ? filtres.ordre === "desc" ? <ArrowDown size={12} /> : <ArrowUp size={12} /> : null}
        </button>
      ) : (
        titre
      )}
    </th>
  );

  return (
    <>
      <section className="min-w-0 overflow-hidden rounded-lg border border-[#e2e8f0] bg-white">
        <div className="flex flex-wrap items-end gap-x-3.5 gap-y-3 border-b border-[#e2e8f0] px-4 py-3">
          <Recherche valeur={filtres.recherche} onChange={rechercher} placeholder="Matricule, nom, n° de règlement, montant…" />
          <Liste
            libelle="Statut"
            valeur={filtres.statut}
            options={[...(options?.statuts ?? []), { valeur: "ECARTEES", libelle: "Toutes les écartées" }]}
            onChange={(statut) => changer({ statut })}
          />
          <Liste libelle="Groupe" valeur={filtres.groupe} options={options?.groupes ?? []} onChange={(groupe) => changer({ groupe })} />
          <Liste libelle="Compte" valeur={filtres.compte} options={options?.comptes ?? []} onChange={(compte) => changer({ compte })} />
          <Liste libelle="Ligne SROT" valeur={filtres.ligne_srot} options={options?.lignes_srot ?? []} tous="Toutes" onChange={(ligne_srot) => changer({ ligne_srot })} />
          <Liste libelle="Code RF" valeur={filtres.code_rf} options={options?.codes_rf ?? []} onChange={(code_rf) => changer({ code_rf })} />
          <Liste
            libelle="Correspondance"
            valeur={filtres.correspondance}
            options={[
              { valeur: "A_CONFIRMER", libelle: "À confirmer" },
              { valeur: "VALIDEE", libelle: "Validée" },
            ]}
            tous="Toutes"
            onChange={(correspondance) => changer({ correspondance })}
          />
          <Liste libelle="À vérifier" valeur={filtres.anomalie} options={options?.anomalies ?? []} tous="Tout" onChange={(anomalie) => changer({ anomalie })} />
          {filtres.controle || filtres.nature ? (
            <button type="button" className={PETIT_BOUTON} onClick={() => changer({ controle: undefined, table: undefined, nature: undefined })}>
              <XCircle size={13} />
              {filtres.nature ? `Nature ${filtres.table}/${filtres.nature}` : "Contrôles et contentieux"}
            </button>
          ) : null}
        </div>
        {requete.isPending ? (
          <Chargement compact />
        ) : requete.isError ? (
          <Vide>{messageErreur(requete.error)}</Vide>
        ) : (
          <>
            <div className={cn("overflow-x-auto", requete.isPlaceholderData && "opacity-60")}>
              <table className={cn(TABLE, "min-w-[980px]")}>
                <thead>
                  <tr className={ENTETE}>
                    {entete("Date", "date")}
                    {entete("Règlement")}
                    {entete("Contribuable")}
                    {entete("Compte", "compte")}
                    {entete("Ligne SROT · code RF", "ligne_srot")}
                    {entete("Montant", "montant", true)}
                    {entete("Statut")}
                  </tr>
                </thead>
                <tbody>
                  {requete.data.lignes.length === 0 ? (
                    <tr>
                      <td colSpan={7} className={cn(TD, "py-8 text-center text-[#64748b]")}>
                        Aucune opération pour ces critères.
                      </td>
                    </tr>
                  ) : (
                    requete.data.lignes.map((o) => (
                      <tr
                        key={o.id}
                        role="button"
                        tabIndex={0}
                        aria-label={`Détail du règlement ${o.n_regl}`}
                        className={cn(LIGNE_SURVOL, "cursor-pointer", o.statut !== "RETENUE" && "text-[#94a3b8]")}
                        onClick={() => setDetail(o)}
                        onKeyDown={(e) => {
                          if (e.key === "Enter" || e.key === " ") {
                            e.preventDefault();
                            setDetail(o);
                          }
                        }}
                      >
                        <td className={TD} style={MONO}>
                          {dateFr(o.d_cpta)}
                        </td>
                        <td className={TD} style={MONO}>
                          {o.n_regl}
                        </td>
                        <td className={cn(TD, "max-w-[260px]")}>
                          <span className="block truncate" title={o.tiers ?? undefined}>
                            {o.tiers ?? "—"}
                          </span>
                          <span className="text-[11.5px] text-[#64748b]" style={MONO}>
                            {o.matricule ?? ""}
                          </span>
                        </td>
                        <td className={TD}>
                          <span style={MONO}>{o.compte}</span>
                          {o.pec ? <span className="block text-[11.5px] text-[#64748b]">pris en charge en {o.pec.compte}</span> : null}
                        </td>
                        <td className={TD}>
                          <Classement o={o} />
                        </td>
                        <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                          {formaterSelonUnite(o.montant, unite)}
                        </td>
                        <td className={TD}>
                          <BadgeStatut o={o} />
                        </td>
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>
            <Pagination
              page={requete.data.page}
              pages={requete.data.pages}
              total={requete.data.total}
              parPage={requete.data.par_page}
              chargement={requete.isFetching}
              libelle={<>opération(s) · {formaterSelonUnite(requete.data.montant, unite)}</>}
              onPage={(page) => setFiltres((a) => ({ ...a, page }))}
              onParPage={(par_page) => changer({ par_page })}
            />
          </>
        )}
      </section>
      {detail ? <DialogOperation o={detail} contexte={contexte} unite={unite} modifiable={modifiable} onFermer={() => setDetail(null)} /> : null}
    </>
  );
}

function DialogOperation({
  o,
  contexte,
  unite,
  modifiable,
  onFermer,
}: {
  o: OperationFiscale;
  contexte: ContexteRequetesSof;
  unite: UniteMontant;
  modifiable: boolean;
  onFermer: () => void;
}) {
  const decider = useDeciderFiscal(contexte);
  const [ecart, setEcart] = useState(false);
  const [motif, setMotif] = useState("");
  const [erreur, setErreur] = useState<string>();

  async function lancer(decision: DecisionFiscale) {
    setErreur(undefined);
    try {
      toast.success((await decider.mutateAsync(decision)).message);
      onFermer();
    } catch (e) {
      setErreur(erreursChamps(e).motif ?? messageErreur(e));
    }
  }

  return (
    <Dialog open onOpenChange={(ouvert) => (ouvert ? undefined : onFermer())}>
      <DialogContent className={DIALOG}>
        <div className={DIALOG_CORPS}>
          <DialogHeader>
            <DialogTitle>Règlement {o.n_regl}</DialogTitle>
            <DialogDescription>
              {o.tiers ?? "Contribuable inconnu"}
              {o.matricule ? ` · ${o.matricule}` : ""}
            </DialogDescription>
          </DialogHeader>
          <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
            <Champ libelle="Montant">
              <span style={MONO}>{formaterSelonUnite(o.montant, unite)}</span>
            </Champ>
            <Champ libelle="Date comptable">{dateFr(o.d_cpta)}</Champ>
            <Champ libelle="Poste comptable">{o.poste}</Champ>
            <Champ libelle="Compte">
              {o.compte}
              <span className="block text-[12px] text-[#64748b]">{o.compte_libelle}</span>
            </Champ>
            <Champ libelle="Mode de recouvrement">{o.mode_recouvrement_libelle ?? "—"}</Champ>
            <Champ libelle="Statut">
              <BadgeStatut o={o} />
            </Champ>
            {o.pec ? (
              <Champ libelle="Prise en charge">
                {o.pec.compte} du {dateFr(o.pec.d_cpta)}
                <span className="block text-[12px] text-[#64748b]">
                  Règlement {o.pec.n_regl}
                  {o.pec.mois_suivant ? " · mois suivant" : ""}
                </span>
              </Champ>
            ) : null}
            <div className="col-span-2">
              <Champ libelle="Classement">
                <Classement o={o} />
              </Champ>
            </div>
          </div>
          {o.decision ? (
            <p className="m-0 rounded-md border border-[#fde68a] bg-[#fffbeb] px-3 py-2 text-[12.5px] text-[#92400e]">
              Écartée : {o.motif}
              {o.decide_par ? ` · ${o.decide_par}` : ""}, {dateHeureFr(o.decide_le)}
            </p>
          ) : null}
          {ecart ? <SaisieMotif valeur={motif} onChange={setMotif} erreur={erreur} /> : null}
          {erreur && !ecart ? (
            <p role="alert" className="m-0 text-[13px] text-[#b91c1c]">
              {erreur}
            </p>
          ) : null}
        </div>
        <DialogFooter className={DIALOG_PIED}>
          <button type="button" className={BOUTON} onClick={ecart ? () => setEcart(false) : onFermer}>
            {ecart ? "Retour" : "Fermer"}
          </button>
          {modifiable && o.decision ? (
            <button type="button" className={BOUTON} disabled={decider.isPending} onClick={() => void lancer({ action: "annuler", ids: [o.id] })}>
              <Undo2 size={16} />
              Annuler l’écart
            </button>
          ) : null}
          {modifiable && !o.decision && !ecart ? (
            <button type="button" className={BOUTON} onClick={() => setEcart(true)}>
              <XCircle size={16} />
              Écarter avec motif
            </button>
          ) : null}
          {ecart ? (
            <button
              type="button"
              className={BOUTON_VERT}
              disabled={decider.isPending || motif.trim() === ""}
              onClick={() => void lancer({ action: "ecarter", ids: [o.id], motif: motif.trim() })}
            >
              {decider.isPending ? <Loader2 size={16} className="animate-spin" /> : null}
              Écarter
            </button>
          ) : null}
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

// ------------------------------------------------------------------ Transferts ↔ prises en charge

type Transfert = OperationFiscale & { candidats: PriseEnCharge[] };

function OngletAppariement({ contexte, unite, modifiable }: { contexte: ContexteRequetesSof; unite: UniteMontant; modifiable: boolean }) {
  const [filtres, setFiltres] = useState<{ vue: VueAppariements; recherche?: string; page: number; par_page: number }>({
    vue: "sans_pec",
    page: 1,
    par_page: 25,
  });
  const [choix, setChoix] = useState<Transfert | null>(null);
  const requete = useQuery(optionsAppariements(contexte, filtres));
  const decider = useDeciderFiscal(contexte);
  const rechercher = useCallback((recherche: string | undefined) => setFiltres((a) => ({ ...a, recherche, page: 1 })), []);

  async function lancer(decision: DecisionFiscale) {
    try {
      toast.success((await decider.mutateAsync(decision)).message);
    } catch (e) {
      toast.error(messageErreur(e));
    }
  }

  const vue = (id: VueAppariements, libelle: string) => {
    const t = requete.data?.totaux[id];
    return (
      <button
        type="button"
        aria-pressed={filtres.vue === id}
        onClick={() => setFiltres((a) => ({ ...a, vue: id, page: 1 }))}
        className={cn(
          "flex flex-col rounded-md border px-3.5 py-2 text-left",
          filtres.vue === id ? "border-[#1e6650] bg-[#e3f1ea]" : "border-[#cbd5e1] bg-white hover:bg-[#f8fafc]",
        )}
      >
        <span className="text-[12.5px] font-semibold text-[#0f172a]">{libelle}</span>
        <span className="text-[12.5px] text-[#475569]" style={MONO}>
          {t ? `${t.nombre.toLocaleString("fr-FR")} · ${formaterSelonUnite(t.montant, unite)}` : "…"}
        </span>
      </button>
    );
  };

  const actions = (t: Transfert): ReactNode => {
    if (!modifiable) return null;
    const retablir = t.pec_choisie ? (
      <button type="button" className={PETIT_BOUTON} disabled={decider.isPending} onClick={() => void lancer({ action: "annuler", ids: [t.id] })}>
        <Undo2 size={13} />
        Automatique
      </button>
    ) : null;
    return (
      <span className="flex flex-wrap justify-end gap-1.5">
        {t.candidats.length > 0 ? (
          <button type="button" className={PETIT_BOUTON} onClick={() => setChoix(t)}>
            <Link2 size={13} />
            Choisir ({t.candidats.length})
          </button>
        ) : null}
        {t.pec ? (
          <button type="button" className={PETIT_BOUTON} disabled={decider.isPending} onClick={() => void lancer({ action: "desapparier", ids: [t.id] })}>
            <Unlink size={13} />
            Défaire
          </button>
        ) : null}
        {retablir}
      </span>
    );
  };

  return (
    <>
      <section className="min-w-0 overflow-hidden rounded-lg border border-[#e2e8f0] bg-white">
        <div className="flex flex-wrap items-end gap-x-3.5 gap-y-3 border-b border-[#e2e8f0] px-4 py-3">
          <div className="flex flex-wrap gap-2" role="group" aria-label="Transferts affichés">
            {vue("sans_pec", "Sans prise en charge")}
            {vue("apparies", "Appariés")}
          </div>
          <Recherche valeur={filtres.recherche} onChange={rechercher} placeholder="Matricule, nom, n° de règlement, montant…" />
        </div>
        <p className="m-0 border-b border-[#e2e8f0] bg-[#f8fafc] px-4 py-2 text-[12.5px] text-[#475569]">
          {filtres.vue === "sans_pec"
            ? "Sans prise en charge de même matricule et même montant, un transfert va dans les recettes à répartir. Si le mois suivant est extrait, ses prises en charge libres sont proposées."
            : "Un transfert prend la nature de sa prise en charge : la première libre de même matricule et même montant, ou celle que vous choisissez."}
        </p>
        {requete.isPending ? (
          <Chargement compact />
        ) : requete.isError ? (
          <Vide>{messageErreur(requete.error)}</Vide>
        ) : (
          <>
            <div className={cn("overflow-x-auto", requete.isPlaceholderData && "opacity-60")}>
              <table className={cn(TABLE, "min-w-[900px]")}>
                <thead>
                  <tr className={ENTETE}>
                    <th className={cn(TH, "text-left")}>Transfert</th>
                    <th className={cn(TH, "text-left")}>Contribuable</th>
                    <th className={cn(TH, "text-right")}>Montant</th>
                    <th className={cn(TH, "text-left")}>Prise en charge</th>
                    <th className={cn(TH, "text-left")}>Ligne SROT · code RF</th>
                    {modifiable ? <th className={cn(TH, "text-right")}>Actions</th> : null}
                  </tr>
                </thead>
                <tbody>
                  {requete.data.lignes.length === 0 ? (
                    <tr>
                      <td colSpan={6} className={cn(TD, "py-8 text-center text-[#64748b]")}>
                        Aucun transfert.
                      </td>
                    </tr>
                  ) : (
                    requete.data.lignes.map((t) => (
                      <tr key={t.id} className={LIGNE_SURVOL}>
                        <td className={TD}>
                          <span style={MONO}>{dateFr(t.d_cpta)}</span>
                          <span className="block text-[11.5px] text-[#64748b]" style={MONO}>
                            {t.compte} · {t.n_regl}
                          </span>
                        </td>
                        <td className={cn(TD, "max-w-[260px]")}>
                          <span className="block truncate" title={t.tiers ?? undefined}>
                            {t.tiers ?? "—"}
                          </span>
                          <span className="text-[11.5px] text-[#64748b]" style={MONO}>
                            {t.matricule ?? "sans matricule"}
                          </span>
                        </td>
                        <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                          {formaterSelonUnite(t.montant, unite)}
                        </td>
                        <td className={TD}>
                          {t.pec ? (
                            <>
                              <span style={MONO}>{t.pec.compte}</span> du {dateFr(t.pec.d_cpta)}
                              <span className="block text-[11.5px] text-[#64748b]">
                                {t.pec.table}/{t.pec.nature} {t.pec.nature_libelle}
                              </span>
                            </>
                          ) : (
                            <span className="text-[#94a3b8]">Aucune</span>
                          )}
                          {t.pec_choisie ? <span className="block text-[11.5px] font-semibold text-[#b45309]">{t.pec ? "Choisie par l’agent" : "Défaite par l’agent"}</span> : null}
                        </td>
                        <td className={TD}>
                          <Classement o={t} />
                        </td>
                        {modifiable ? <td className={TD}>{actions(t)}</td> : null}
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>
            <Pagination
              page={requete.data.page}
              pages={requete.data.pages}
              total={requete.data.total}
              parPage={requete.data.par_page}
              chargement={requete.isFetching}
              libelle="transfert(s), du plus gros au plus petit"
              onPage={(page) => setFiltres((a) => ({ ...a, page }))}
              onParPage={(par_page) => setFiltres((a) => ({ ...a, par_page, page: 1 }))}
            />
          </>
        )}
      </section>

      {choix ? (
        <Dialog open onOpenChange={(ouvert) => (ouvert ? undefined : setChoix(null))}>
          <DialogContent className={DIALOG}>
            <div className={DIALOG_CORPS}>
              <DialogHeader>
                <DialogTitle>Choisir la prise en charge</DialogTitle>
                <DialogDescription>
                  Transfert du {dateFr(choix.d_cpta)}, {choix.tiers ?? choix.matricule}, {formaterSelonUnite(choix.montant, unite)}.
                </DialogDescription>
              </DialogHeader>
              <ul className="m-0 flex list-none flex-col gap-2 p-0">
                {choix.candidats.map((c) => (
                  <li key={c.id} className="flex flex-wrap items-center justify-between gap-3 rounded-md border border-[#e2e8f0] px-3 py-2 text-[13px]">
                    <span>
                      <span style={MONO}>{c.compte}</span> du {dateFr(c.d_cpta)}
                      {c.mois_suivant ? <span className="ml-1.5 font-semibold text-[#b45309]">mois suivant</span> : null}
                      <span className="block text-[12px] text-[#64748b]">
                        {c.table}/{c.nature} {c.nature_libelle} · règlement {c.n_regl}
                      </span>
                    </span>
                    <button
                      type="button"
                      className={PETIT_BOUTON}
                      disabled={decider.isPending}
                      onClick={() => {
                        void lancer({ action: "apparier", ids: [choix.id], pec_id: c.id });
                        setChoix(null);
                      }}
                    >
                      Choisir
                    </button>
                  </li>
                ))}
              </ul>
            </div>
            <DialogFooter className={DIALOG_PIED}>
              <button type="button" className={BOUTON} onClick={() => setChoix(null)}>
                Fermer
              </button>
            </DialogFooter>
          </DialogContent>
        </Dialog>
      ) : null}
    </>
  );
}

// ------------------------------------------------------------------ Natures à vérifier

function OngletNatures({ natures, unite, allerVers }: { natures: NatureAVerifier[]; unite: UniteMontant; allerVers: AllerVers }) {
  if (natures.length === 0) return <Vide>Toutes les natures de la période sont connues et validées.</Vide>;
  return (
    <Section
      titre="Natures à vérifier"
      sousTitre="Natures inconnues du référentiel, et correspondances nature → code RF que le chef SOF n’a pas encore validées. Après correction, recalculez."
    >
      <div className="overflow-x-auto">
        <table className={cn(TABLE, "min-w-[760px]")}>
          <thead>
            <tr className={ENTETE}>
              <th className={cn(TH, "text-left")}>Nature</th>
              <th className={cn(TH, "text-left")}>Libellé</th>
              <th className={cn(TH, "text-left")}>Code RF</th>
              <th className={cn(TH, "text-right")}>Opérations</th>
              <th className={cn(TH, "text-right")}>Montant</th>
              <th className={cn(TH, "text-right")}>Actions</th>
            </tr>
          </thead>
          <tbody>
            {natures.map((n) => (
              <tr key={`${n.table}-${n.nature}`} className={LIGNE_SURVOL}>
                <td className={cn(TD, "font-semibold")} style={MONO}>
                  {n.table}/{n.nature}
                </td>
                <td className={TD}>
                  {n.libelle ?? "—"}
                  <span className={cn("block text-[11.5px] font-semibold", n.inconnue ? "text-[#be123c]" : "text-[#b45309]")}>
                    {n.inconnue ? "Inconnue du référentiel" : "Correspondance à confirmer"}
                  </span>
                </td>
                <td className={TD}>
                  <span style={MONO}>{n.code_rf ?? "—"}</span> <span className="text-[12px] text-[#475569]">{n.code_rf_libelle}</span>
                </td>
                <td className={cn(TD, "text-right")} style={MONO}>
                  {n.nombre.toLocaleString("fr-FR")}
                </td>
                <td className={cn(TD, "text-right")} style={MONO}>
                  {formaterSelonUnite(n.montant, unite)}
                </td>
                <td className={TD}>
                  <span className="flex justify-end gap-1.5">
                    <button
                      type="button"
                      className={PETIT_BOUTON}
                      onClick={() => allerVers("operations", { statut: "RETENUE", table: n.table ?? undefined, nature: n.nature ?? undefined })}
                    >
                      Opérations
                    </button>
                    <Link
                      className={PETIT_BOUTON}
                      to={n.inconnue ? `${REFERENTIEL}?onglet=natures` : `${REFERENTIEL}?onglet=natures&q=${encodeURIComponent(`${n.table}/${n.nature}`)}`}
                    >
                      Référentiel
                    </Link>
                  </span>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </Section>
  );
}
