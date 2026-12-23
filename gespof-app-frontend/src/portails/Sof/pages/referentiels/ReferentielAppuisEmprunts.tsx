import { useEffect, useMemo, useState, type ReactNode } from "react";
import { useSearchParams } from "react-router-dom";
import { useQuery } from "@tanstack/react-query";
import { GitCompare, Plus } from "lucide-react";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { ExportExcel } from "@/portails/Sof/components/export/ExportExcel";
import { feuilleReferentiel } from "@/portails/Sof/lib/export-referentiel";
import { SofChargement, SOF_CHARGEMENT_DONNEES } from "@/portails/Sof/components/SofTableChargement";
import {
  BadgeStatut,
  MONO,
  TableReferentielPagine,
  parametresSansListe,
  type ApiReferentiel,
  type ConfigOnglet,
  type OptionListe,
} from "@/portails/Sof/components/referentiel/TableReferentielPagine";
import { DIALOG_CORPS, DIALOG_PIED } from "@/portails/Sof/components/traitement-recettes/styles";
import {
  apiReferentielAppuis,
  clesReferentielAppuis,
  type CodeMAppui,
  type LigneParRessourceAppuis,
  type OptionsReferentielAppuis,
  type RessourceAppuisEmprunts,
} from "@/portails/Sof/api/referentiels/referentielAppuisEmprunts";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/shared/components/ui/dialog";
import { useAuth } from "@/shared/hooks/use-auth";
import { cn } from "@/shared/lib/utils";

const ONGLETS: Array<{ id: RessourceAppuisEmprunts; libelle: string }> = [
  { id: "lignes", libelle: "Lignes" },
  { id: "bailleurs", libelle: "Bailleurs" },
];

/** Paramètres de filtre de la liste (retirés de l'URL au changement d'onglet). */
const FILTRES_URL = ["statut"];

/** Valeur de la liste « Ligne SROT » pour une ligne d'information (avance BEAC). */
const AUCUNE = "AUCUNE";

const SOF_VERT = "#2a7f62";
const BOUTON_HEADER =
  "inline-flex h-[38px] items-center gap-2 rounded-md border border-[#cbd5e1] bg-white px-3.5 text-[13.5px] font-semibold text-[#0f172a] hover:brightness-95 disabled:opacity-50";
const BOUTON_VERT =
  "inline-flex h-[38px] items-center gap-2 rounded-md px-3.5 text-[13.5px] font-semibold text-white hover:brightness-95 disabled:cursor-not-allowed disabled:opacity-50";

const importIndisponible = () => Promise.reject(new Error("Ce référentiel ne s'importe pas : saisissez les lignes une à une."));

const API_APPUIS: ApiReferentiel<LigneParRessourceAppuis> = {
  racine: clesReferentielAppuis.racine,
  cleListe: clesReferentielAppuis.liste,
  lister: apiReferentielAppuis.lister,
  creer: apiReferentielAppuis.creer,
  modifier: apiReferentielAppuis.modifier,
  supprimer: apiReferentielAppuis.supprimer,
  desactiver: apiReferentielAppuis.desactiver,
  reactiver: apiReferentielAppuis.reactiver,
  exporter: apiReferentielAppuis.exporter,
  apercuImport: importIndisponible,
  importer: importIndisponible,
  prefixeFichier: "appuis-avances-emprunts",
};

const ouiNon = (v: boolean) => (v ? "oui" : "non");
const STATUTS: OptionListe[] = [
  { valeur: "actifs", libelle: "Actifs" },
  { valeur: "inactifs", libelle: "Inactifs" },
  { valeur: "tous", libelle: "Tous" },
];

function Mono({ children, className }: { children: ReactNode; className?: string }) {
  return (
    <span className={cn("text-[#0f172a]", className)} style={{ fontFamily: MONO }}>
      {children}
    </span>
  );
}

const Vide = () => <span className="text-[#94a3b8]">—</span>;

function CodeM({ code }: { code: CodeMAppui | null }) {
  if (!code) return <Vide />;
  return (
    <span title={code.libelle}>
      <Mono className="font-semibold">{code.code}</Mono>
      {code.ligne !== null ? <span className="text-[12.5px] text-[#475569]"> · ligne {code.ligne}</span> : null}
    </span>
  );
}

const versOptions = (choix: Array<{ code: string; libelle: string }> | undefined): OptionListe[] =>
  (choix ?? []).map((c) => ({ valeur: c.code, libelle: c.libelle }));

function configurationLignes(options: OptionsReferentielAppuis | undefined): ConfigOnglet<"lignes", LigneParRessourceAppuis> {
  const lignesSrot: OptionListe[] = [
    ...(options?.lignes_srot ?? []).map((l) => ({ valeur: String(l.ligne_rd), libelle: `${l.ligne_rd} · ${l.code} · ${l.libelle}` })),
    { valeur: AUCUNE, libelle: "Aucune (information seulement)" },
  ];
  const calcul = versOptions(options?.lignes_calcul);
  const imputations = versOptions(options?.lignes_imputations);
  const imports: OptionListe[] = (options?.imports ?? []).map((i) => ({ valeur: i.code, libelle: i.libelle }));
  const calculee = (v: Record<string, string>) => v.alimentation === "CALCULEE";
  return {
    ressource: "lignes",
    titre: "Lignes",
    unite: { singulier: "ligne", pluriel: "lignes" },
    messageVide: "Aucune ligne ne correspond à la recherche.",
    placeholderRecherche: "Ligne SROT, libellé, CodeM ou service…",
    colonnes: [
      {
        cle: "ligne_srot",
        titre: "Ligne SROT",
        tri: "ligne_srot",
        className: "whitespace-nowrap",
        rendu: (l) =>
          l.ligne_srot ? (
            <span title={l.ligne_srot.libelle}>
              <Mono className="font-semibold text-[#1e6650]">
                {l.ligne_srot.ligne_rd} · {l.ligne_srot.code}
              </Mono>
            </span>
          ) : (
            <span className="text-[#64748b]">Aucune</span>
          ),
      },
      { cle: "libelle_agent", titre: "Libellé agent", tri: "libelle_agent", rendu: (l) => <span className="font-medium">{l.libelle_agent}</span> },
      { cle: "alimentation", titre: "Alimentation", tri: "alimentation", rendu: (l) => (l.alimentation.code === "CALCULEE" ? "Calculée" : "Saisie") },
      { cle: "code_m", titre: "Ligne de calcul", tri: "code_m", rendu: (l) => (l.alimentation.code === "CALCULEE" ? <CodeM code={l.code_m} /> : <Vide />) },
      { cle: "detail_bailleur", titre: "Bailleur", aligne: "centre", rendu: (l) => (l.detail_bailleur ? <b>oui</b> : "non") },
      { cle: "service", titre: "Service", tri: "service", rendu: (l) => l.service || <Vide /> },
      { cle: "statut", titre: "Statut", tri: "statut", aligne: "centre", rendu: (l) => <BadgeStatut actif={l.actif} /> },
    ],
    filtres: [{ cle: "statut", libelle: "Statut", genre: "liste", options: STATUTS, defaut: "tous" }],
    champs: [
      { cle: "ligne_srot", libelle: "Ligne SROT", genre: "liste", requis: true, options: lignesSrot, aide: "Bloc « Emprunts » de la Nomenclature SROT recettes (ligne 82 = lignes 83 à 89)." },
      { cle: "libelle_agent", libelle: "Libellé agent", genre: "texte", requis: true, placeholder: "ex. OTA · émissions", aide: "Ce que l'agent lit dans le traitement du mois." },
      { cle: "alimentation", libelle: "Alimentation", genre: "liste", requis: true, options: versOptions(options?.alimentations) },
      {
        cle: "code_m",
        libelle: "Ligne de calcul",
        genre: "liste",
        optionsDepuis: (v) => (calculee(v) ? calcul : imputations),
        visibleSi: calculee,
        aide: "Ligne CodeM des dépenses manuelles dont la valeur du mois fait le montant. Sa formule reste dans le modèle Imputations.",
      },
      {
        cle: "code_m_copie",
        libelle: "Ligne Imputations recopiée",
        genre: "liste",
        options: imputations,
        visibleSi: (v) => !calculee(v),
        aide: "Ligne des dépenses manuelles que la chaîne remplit, en lecture seule, avec les opérations saisies.",
      },
      { cle: "detail_bailleur", libelle: "Détail par bailleur", genre: "booleen", visibleSi: (v) => !calculee(v), aide: "Oui : le bailleur est obligatoire sur chaque opération." },
      {
        cle: "code_m_remboursement",
        libelle: "Remboursement (dépense)",
        genre: "liste",
        options: imputations,
        aide: "Montré grisé, pour information, dans le tableau Emprunts et SROT et dans les flux nets.",
      },
      { cle: "service", libelle: "Service fournisseur", genre: "texte", placeholder: "ex. SMC", aide: "Affiché dans la liste des sources du mois." },
      { cle: "preset_import", libelle: "Import de l'état", genre: "liste", options: imports, aide: "Un fichier déposé pour le mois met la ligne « Reçu »." },
      { cle: "ordre", libelle: "Ordre", genre: "nombre", placeholder: "0" },
      { cle: "actif", libelle: "Actif", genre: "booleen" },
    ],
    titreFormulaire: { creation: "Nouvelle ligne", modification: "Ligne d'appuis, avances et emprunts" },
    cle: (l) => String(l.id),
    libelleLigne: (l) => (l.ligne_srot ? `${l.ligne_srot.ligne_rd} · ${l.ligne_srot.code} · ${l.libelle_agent}` : l.libelle_agent),
    estActif: (l) => l.actif,
    versFormulaire: (l) => ({
      ligne_srot: l ? (l.ligne_srot ? String(l.ligne_srot.ligne_rd) : AUCUNE) : "",
      libelle_agent: l?.libelle_agent ?? "",
      alimentation: l?.alimentation.code ?? "SAISIE",
      code_m: l?.code_m?.code ?? "",
      code_m_copie: l?.code_m?.code ?? "",
      detail_bailleur: ouiNon(l?.detail_bailleur ?? false),
      code_m_remboursement: l?.code_m_remboursement?.code ?? "",
      service: l?.service ?? "",
      preset_import: l?.preset_import ?? "",
      ordre: String(l?.ordre ?? 0),
      actif: ouiNon(l?.actif ?? true),
    }),
    versDonnees: (v) => ({
      ligne_srot: v.ligne_srot,
      libelle_agent: v.libelle_agent,
      alimentation: v.alimentation,
      code_m: v.alimentation === "CALCULEE" ? v.code_m : v.code_m_copie,
      detail_bailleur: v.alimentation === "CALCULEE" ? "non" : v.detail_bailleur,
      code_m_remboursement: v.code_m_remboursement,
      service: v.service,
      preset_import: v.preset_import,
      ordre: v.ordre,
      actif: v.actif,
    }),
    desactivation: "suppression",
    messageDesactivation:
      "Une ligne inactive n'est plus calculée ni reportée par la chaîne du mois. « Inactive » vaut pour toutes les périodes : il n'y a pas de dates de validité.",
    colonnesImport: [],
    nomFichierImport: "appuis-avances-emprunts-lignes.xlsx",
  };
}

function configurationBailleurs(options: OptionsReferentielAppuis | undefined): ConfigOnglet<"bailleurs", LigneParRessourceAppuis> {
  const lignes: OptionListe[] = (options?.lignes_bailleur ?? []).map((l) => ({ valeur: String(l.ligne), libelle: l.libelle }));
  return {
    ressource: "bailleurs",
    titre: "Bailleurs",
    unite: { singulier: "bailleur", pluriel: "bailleurs" },
    messageVide: "Aucun bailleur ne correspond à la recherche.",
    placeholderRecherche: "Code ou libellé…",
    colonnes: [
      { cle: "ordre", titre: "Ordre", tri: "ordre", aligne: "droite", rendu: (b) => <Mono>{b.ordre}</Mono> },
      { cle: "code", titre: "Code", tri: "code", className: "whitespace-nowrap", rendu: (b) => <Mono className="font-semibold">{b.code}</Mono> },
      { cle: "libelle", titre: "Libellé", tri: "libelle", rendu: (b) => <span className="font-medium">{b.libelle}</span> },
      {
        cle: "ligne_imputations",
        titre: "Ligne Imputations",
        tri: "ligne_imputations",
        rendu: (b) => (b.ligne_imputations ? `${b.ligne_imputations.ligne} · ${b.ligne_imputations.libelle}` : <Vide />),
      },
      { cle: "statut", titre: "Statut", tri: "statut", aligne: "centre", rendu: (b) => <BadgeStatut actif={b.actif} /> },
    ],
    filtres: [{ cle: "statut", libelle: "Statut", genre: "liste", options: STATUTS, defaut: "tous" }],
    champs: [
      { cle: "code", libelle: "Code", genre: "texte", requis: true, mono: true, majuscules: true, placeholder: "ex. BAD", verrouilleEnModification: true },
      { cle: "libelle", libelle: "Libellé", genre: "texte", requis: true, pleineLargeur: true, placeholder: "ex. Banque africaine de développement" },
      {
        cle: "ligne_imputations",
        libelle: "Ligne Imputations",
        genre: "liste",
        options: lignes,
        aide: "Ligne des dépenses manuelles du bailleur (70 à 75 pour les bailleurs d'origine).",
      },
      { cle: "ordre", libelle: "Ordre", genre: "nombre", placeholder: "0" },
      { cle: "actif", libelle: "Actif", genre: "booleen" },
    ],
    titreFormulaire: { creation: "Nouveau bailleur", modification: "Bailleur" },
    cle: (b) => b.code,
    libelleLigne: (b) => `${b.code} · ${b.libelle}`,
    estActif: (b) => b.actif,
    versFormulaire: (b) => ({
      code: b?.code ?? "",
      libelle: b?.libelle ?? "",
      ligne_imputations: b?.ligne_imputations ? String(b.ligne_imputations.ligne) : "",
      ordre: String(b?.ordre ?? 0),
      actif: ouiNon(b?.actif ?? true),
    }),
    desactivation: "suppression",
    messageDesactivation: "Un bailleur inactif ne se choisit plus dans une nouvelle opération. Les opérations déjà saisies le gardent.",
    colonnesImport: [],
    nomFichierImport: "appuis-avances-emprunts-bailleurs.xlsx",
  };
}

/**
 * Configuration › Référentiels › Appuis, avances et emprunts : d'où vient le montant de chaque ligne
 * SROT du bloc Emprunts (83 à 89) et les bailleurs des appuis budgétaires.
 */
export default function ReferentielAppuisEmprunts() {
  const { hasAnyRole } = useAuth();
  const peutModifier = hasAnyRole(["CHEF_SOF"]);
  const [parametres, setParametres] = useSearchParams();
  const onglet: RessourceAppuisEmprunts = ONGLETS.find((o) => o.id === parametres.get("onglet"))?.id ?? "lignes";
  const [demandeCreation, setDemandeCreation] = useState(0);
  const [comparaison, setComparaison] = useState(false);

  // Évite de rejouer une demande au retour sur la liste.
  useEffect(() => setDemandeCreation(0), [onglet]);

  const options = useQuery({ queryKey: clesReferentielAppuis.options(), queryFn: ({ signal }) => apiReferentielAppuis.options(signal) });
  const lignes = useMemo(() => configurationLignes(options.data), [options.data]);
  const bailleurs = useMemo(() => configurationBailleurs(options.data), [options.data]);

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        title="Appuis, avances et emprunts"
        description="Source du montant de chaque ligne SROT du bloc Emprunts (83 à 89) et bailleurs des appuis budgétaires."
        actions={
          <>
            <ExportExcel
              titre="Appuis, avances et emprunts"
              fichier="appuis-avances-emprunts"
              note="Toutes les lignes, actives et inactives."
              feuilles={[
                feuilleReferentiel("lignes", "Lignes", clesReferentielAppuis, apiReferentielAppuis.exporter),
                feuilleReferentiel("bailleurs", "Bailleurs", clesReferentielAppuis, apiReferentielAppuis.exporter),
              ]}
            />
            {peutModifier && onglet === "lignes" ? (
              <button type="button" className={BOUTON_HEADER} onClick={() => setComparaison(true)}>
                <GitCompare size={16} />
                Reprendre de l'ancienne correspondance
              </button>
            ) : null}
            {peutModifier ? (
              <button
                type="button"
                className={BOUTON_VERT}
                style={{ background: SOF_VERT, border: `1px solid ${SOF_VERT}` }}
                onClick={() => setDemandeCreation(Date.now())}
              >
                <Plus size={16} />
                Ajouter
              </button>
            ) : null}
          </>
        }
        onglets={
          <div className="flex flex-wrap gap-1.5 rounded-lg border border-[#e2e8f0] bg-white p-1.5" role="tablist" aria-label="Appuis, avances et emprunts">
            {ONGLETS.map((o) => (
              <button
                key={o.id}
                type="button"
                role="tab"
                aria-selected={o.id === onglet}
                onClick={() => {
                  const suivant = parametresSansListe(parametres, FILTRES_URL);
                  suivant.set("onglet", o.id);
                  setParametres(suivant);
                }}
                className={cn(
                  "h-[34px] rounded-md px-3.5 text-[13px] font-semibold transition-colors",
                  o.id === onglet ? "bg-[#1e6650] text-white" : "text-[#334155] hover:bg-[#e3f1ea] hover:text-[#1e6650]",
                )}
              >
                {o.libelle}
              </button>
            ))}
          </div>
        }
      />
      <div role="tabpanel">
        {onglet === "lignes" ? (
          <TableReferentielPagine config={lignes} api={API_APPUIS} peutModifier={peutModifier} masquerActionsGlobales demandeCreation={demandeCreation} />
        ) : (
          <TableReferentielPagine config={bailleurs} api={API_APPUIS} peutModifier={peutModifier} masquerActionsGlobales demandeCreation={demandeCreation} />
        )}
      </div>
      {comparaison ? <DialogAncienneCorrespondance onFermer={() => setComparaison(false)} /> : null}
    </div>
  );
}

/* -------------------------------------------------------------------------- */
/* Ancienne correspondance                                                    */
/* -------------------------------------------------------------------------- */

function DialogAncienneCorrespondance({ onFermer }: { onFermer: () => void }) {
  const requete = useQuery({
    queryKey: clesReferentielAppuis.ancienneCorrespondance(),
    queryFn: ({ signal }) => apiReferentielAppuis.ancienneCorrespondance(signal),
  });
  const donnees = requete.data;

  return (
    <Dialog open onOpenChange={(o) => (o ? undefined : onFermer())}>
      <DialogContent className="flex max-h-[calc(100dvh-2rem)] w-full max-w-[calc(100%-2rem)] flex-col gap-0 overflow-hidden p-0 sm:max-w-[min(900px,calc(100vw-2rem))]">
        <div className={DIALOG_CORPS}>
          <DialogHeader>
            <DialogTitle>Ancienne correspondance</DialogTitle>
            <DialogDescription>
              Correspondance CodeM → ligne SROT utilisée jusqu'ici, comparée au référentiel. Elle ne sert qu'à vérifier la reprise.
            </DialogDescription>
          </DialogHeader>
          {requete.isPending ? (
            <SofChargement message={SOF_CHARGEMENT_DONNEES} compact minHeight={120} />
          ) : requete.isError || !donnees ? (
            <p role="alert" className="m-0 rounded-lg border border-[#fca5a5] bg-[#fef2f2] px-4 py-3 text-[13px] text-[#b91c1c]">
              {requete.error instanceof Error ? requete.error.message : "Comparaison indisponible."}
            </p>
          ) : (
            <>
              <p className={cn("m-0 rounded-md px-3 py-2 text-[13px]", donnees.differences === 0 ? "bg-[#e3f1ea] text-[#1e6650]" : "bg-[#fef3c7] text-[#92400e]")}>
                {donnees.differences === 0
                  ? `Les ${donnees.identiques} lignes de l'ancienne correspondance sont reprises à l'identique.`
                  : `${donnees.differences} ligne${donnees.differences > 1 ? "s" : ""} diffère${donnees.differences > 1 ? "nt" : ""} de l'ancienne correspondance.`}
              </p>
              <div className="overflow-x-auto rounded-lg border border-[#e2e8f0]">
                <table className="w-full border-collapse text-[13px]">
                  <thead className="bg-[#f8fafc] text-left text-[12px] text-[#475569]">
                    <tr>
                      <th className="px-3 py-2 font-semibold">CodeM</th>
                      <th className="px-3 py-2 font-semibold">Libellé</th>
                      <th className="px-3 py-2 font-semibold">Nature</th>
                      <th className="px-3 py-2 font-semibold">Ligne SROT</th>
                      <th className="px-3 py-2 font-semibold">Référentiel</th>
                    </tr>
                  </thead>
                  <tbody>
                    {donnees.lignes.map((l) => (
                      <tr key={l.code_m} className="border-t border-[#e2e8f0]">
                        <td className="px-3 py-2">
                          <Mono className="font-semibold">{l.code_m}</Mono>
                        </td>
                        <td className="px-3 py-2">{l.libelle}</td>
                        <td className="px-3 py-2 text-[#475569]">{l.nature}</td>
                        <td className="px-3 py-2">{l.code_srot ? <Mono>{l.code_srot}</Mono> : <Vide />}</td>
                        <td className={cn("px-3 py-2", l.identique ? "text-[#1e6650]" : "font-semibold text-[#b45309]")}>
                          {l.constat}
                          {l.ligne_referentiel ? <span className="text-[#64748b]"> · {l.ligne_referentiel.libelle_agent}</span> : null}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </>
          )}
        </div>
        <DialogFooter className={DIALOG_PIED}>
          <button type="button" className={BOUTON_HEADER} onClick={onFermer}>
            Fermer
          </button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
