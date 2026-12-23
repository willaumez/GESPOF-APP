import { useEffect, useMemo, useState, type ReactNode } from "react";
import { Link, useSearchParams } from "react-router-dom";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Plus, Upload } from "lucide-react";
import { toast } from "sonner";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { ExportExcel } from "@/portails/Sof/components/export/ExportExcel";
import { feuilleReferentiel } from "@/portails/Sof/lib/export-referentiel";
import { CompteurOnglet, type TotalListe } from "@/portails/Sof/components/referentiel/CompteurOnglet";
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
import type { ChoixRef } from "@/portails/Sof/api/referentiels/referentielFiscal";
import {
  SANS_NATURE,
  apiReferentielTva,
  clesReferentielTva,
  type LigneParRessourceTva,
  type OptionsReferentielTva,
  type ParametresTva,
} from "@/portails/Sof/api/referentiels/referentielTva";
import { useAuth } from "@/shared/hooks/use-auth";
import { ErreurApi } from "@/shared/lib/api";
import { cn } from "@/shared/lib/utils";

type Onglet = "comptes" | "parametres";

const ONGLETS: Array<{ id: Onglet; libelle: string }> = [
  { id: "comptes", libelle: "Comptes et natures" },
  { id: "parametres", libelle: "Paramètres" },
];

/** Paramètres de filtre de la liste (retirés de l'URL au changement d'onglet). */
const FILTRES_URL = ["role", "table", "statut"];

const REGLEMENTS_IG = "REGLEMENTS_IG";
const SOCIETES_TVA = "/sof/referentiels/recettes-petrolieres?onglet=societes&liste_tva=oui";

const SOF_VERT = "#2a7f62";
const BOUTON_HEADER =
  "inline-flex h-[38px] items-center gap-2 rounded-md border border-[#cbd5e1] bg-white px-3.5 text-[13.5px] font-semibold text-[#0f172a] hover:brightness-95 disabled:opacity-50";
const BOUTON_VERT =
  "inline-flex h-[38px] items-center gap-2 rounded-md px-3.5 text-[13.5px] font-semibold text-white hover:brightness-95 disabled:cursor-not-allowed disabled:opacity-50";

const API_TVA: ApiReferentiel<LigneParRessourceTva> = {
  racine: clesReferentielTva.racine,
  cleListe: clesReferentielTva.liste,
  lister: apiReferentielTva.lister,
  creer: apiReferentielTva.creer,
  modifier: apiReferentielTva.modifier,
  supprimer: apiReferentielTva.supprimer,
  desactiver: apiReferentielTva.desactiver,
  reactiver: apiReferentielTva.reactiver,
  exporter: apiReferentielTva.exporter,
  apercuImport: apiReferentielTva.apercuImport,
  importer: apiReferentielTva.importer,
  prefixeFichier: "remboursements-tva",
};

const ouiNon = (v: boolean) => (v ? "oui" : "non");
const enListe = (choix: ChoixRef[] | undefined): OptionListe[] => (choix ?? []).map((c) => ({ valeur: c.code, libelle: c.libelle }));

function Mono({ children, className }: { children: ReactNode; className?: string }) {
  return (
    <span className={cn("text-[#0f172a]", className)} style={{ fontFamily: MONO }}>
      {children}
    </span>
  );
}

function configurationComptes(options: OptionsReferentielTva | undefined): ConfigOnglet<"comptes", LigneParRessourceTva> {
  const roles = enListe(options?.roles);
  const tables = enListe(options?.tables);
  const avecNature = (v: Record<string, string>) => v.role !== REGLEMENTS_IG || v.sans_nature !== "oui";
  return {
    ressource: "comptes",
    titre: "Comptes et natures",
    unite: { singulier: "ligne", pluriel: "lignes" },
    messageVide: "Aucune ligne ne correspond à la recherche.",
    placeholderRecherche: "Compte, nature (52/81) ou libellé…",
    colonnes: [
      {
        cle: "role",
        titre: "Rôle",
        tri: "role",
        rendu: (c) => (
          <span
            className={cn(
              "rounded border px-1.5 py-0.5 text-[11.5px] font-semibold whitespace-nowrap",
              c.role.code === REGLEMENTS_IG ? "border-[#bfdccf] bg-[#f0f8f4] text-[#1e6650]" : "border-[#c7d2fe] bg-[#eef2ff] text-[#3730a3]",
            )}
          >
            {c.role.libelle}
          </span>
        ),
      },
      { cle: "compte", titre: "Compte", tri: "compte", className: "whitespace-nowrap", rendu: (c) => <Mono className="font-semibold">{c.compte}</Mono> },
      { cle: "table", titre: "Table", tri: "table", aligne: "centre", rendu: (c) => <Mono>{c.table_nature ?? "—"}</Mono> },
      {
        cle: "nature",
        titre: "Nature",
        tri: "nature",
        aligne: "centre",
        rendu: (c) => (c.nature ? <Mono>{c.nature}</Mono> : <span className="text-[12px] text-[#92400e]">{SANS_NATURE}</span>),
      },
      { cle: "libelle", titre: "Libellé", tri: "libelle", rendu: (c) => <span className="font-medium">{c.libelle}</span> },
      {
        cle: "disponibilites",
        titre: "Disponibilités IG",
        tri: "disponibilites",
        rendu: (c) => c.disponibilites?.libelle ?? <span className="text-[#94a3b8]">—</span>,
      },
      { cle: "statut", titre: "Statut", tri: "statut", aligne: "centre", rendu: (c) => <BadgeStatut actif={c.actif} /> },
    ],
    filtres: [
      { cle: "role", libelle: "Rôle", genre: "liste", options: roles, libelleTous: "Tous les rôles" },
      { cle: "table", libelle: "Table", genre: "liste", options: tables, libelleTous: "52 et 53" },
      {
        cle: "statut",
        libelle: "Statut",
        genre: "liste",
        options: [
          { valeur: "actifs", libelle: "Actifs" },
          { valeur: "inactifs", libelle: "Inactifs" },
          { valeur: "tous", libelle: "Tous" },
        ],
        // La ligne « sans nature », inactive au départ, doit se voir sans la chercher.
        defaut: "tous",
      },
    ],
    champs: [
      { cle: "role", libelle: "Rôle", genre: "liste", requis: true, options: roles, verrouilleEnModification: true, pleineLargeur: true },
      { cle: "compte", libelle: "Compte", genre: "texte", requis: true, mono: true, placeholder: "9999-999", verrouilleEnModification: true },
      {
        cle: "sans_nature",
        libelle: "Opérations sans nature",
        genre: "booleen",
        verrouilleEnModification: true,
        visibleSi: (v) => v.role === REGLEMENTS_IG,
        aide: "Oui : règlements enregistrés dans IG sans nature.",
      },
      {
        cle: "table_nature",
        libelle: "Table de nature",
        genre: "liste",
        requis: true,
        options: tables,
        verrouilleEnModification: true,
        visibleSi: avecNature,
      },
      {
        cle: "nature",
        libelle: "Nature",
        genre: "texte",
        requis: true,
        mono: true,
        placeholder: "ex. 81",
        aide: "Code Oracle, dans sa table.",
        verrouilleEnModification: true,
        visibleSi: avecNature,
      },
      {
        cle: "libelle",
        libelle: "Libellé",
        genre: "texte",
        requis: true,
        pleineLargeur: true,
        action: {
          libelle: "Reprendre les libellés Oracle",
          executer: (v) =>
            apiReferentielTva.libelleOracle({
              compte: v.compte ?? "",
              ...(avecNature(v) ? { table: v.table_nature || undefined, nature: v.nature || undefined } : {}),
            }),
        },
      },
      {
        cle: "disponibilites",
        libelle: "Disponibilités IG",
        genre: "liste",
        requis: true,
        options: enListe(options?.disponibilites),
        visibleSi: (v) => v.role === REGLEMENTS_IG,
      },
      { cle: "actif", libelle: "Actif", genre: "booleen" },
    ],
    titreFormulaire: { creation: "Nouvelle ligne", modification: "Compte et nature" },
    cle: (c) => String(c.id),
    libelleLigne: (c) => `${c.compte} · ${c.nature ? `${c.table_nature}/${c.nature}` : SANS_NATURE} · ${c.role.libelle}`,
    estActif: (c) => c.actif,
    versFormulaire: (c) => ({
      role: c?.role.code ?? "",
      compte: c?.compte ?? "",
      sans_nature: ouiNon(c !== null && c.nature === null),
      table_nature: c?.table_nature ?? "52",
      nature: c?.nature ?? "",
      libelle: c?.libelle ?? "",
      disponibilites: c?.disponibilites?.code ?? "NB",
      actif: ouiNon(c?.actif ?? true),
    }),
    versDonnees: (v) => {
      const donnees: Record<string, unknown> = { role: v.role, compte: v.compte, libelle: v.libelle, actif: v.actif };
      if (v.role === REGLEMENTS_IG) donnees.disponibilites = v.disponibilites;
      return avecNature(v) ? { ...donnees, table_nature: v.table_nature, nature: v.nature } : { ...donnees, nature: SANS_NATURE };
    },
    desactivation: "suppression",
    messageDesactivation: "Une ligne inactive n'est plus extraite. « Inactif » vaut pour toutes les périodes : il n'y a pas de dates de validité.",
    colonnesImport: [
      { cle: "Compte", libelle: "Format 9999-999", obligatoire: true, exemple: "4781-31" },
      { cle: "Table", libelle: "52 ou 53 ; vide si « Sans nature »", exemple: "52" },
      { cle: "Nature", libelle: "Code Oracle, ou « Sans nature »", obligatoire: true, exemple: "81" },
      { cle: "Libellé", libelle: "Libellé", obligatoire: true, exemple: "Remboursements de TVA · règlements" },
      { cle: "Rôle", libelle: "Mandats DC et RAP, ou Règlements IG", obligatoire: true, exemple: "Règlements IG" },
      { cle: "Disponibilités IG", libelle: "Numéraire et bancaire, Numéraire ou Bancaire", exemple: "Numéraire et bancaire" },
      { cle: "Statut", libelle: "Actif / Inactif", exemple: "Actif" },
    ],
    nomFichierImport: "remboursements-tva-comptes.xlsx",
  };
}

/**
 * Configuration › Référentiels › Remboursements TVA : ce que la chaîne extrait (mandats DC, restes à
 * payer, règlements IG) et comment elle apparie et reporte les remboursements.
 */
export default function ReferentielTva() {
  const { hasAnyRole } = useAuth();
  const peutModifier = hasAnyRole(["CHEF_SOF"]);
  const [parametres, setParametres] = useSearchParams();
  const onglet: Onglet = ONGLETS.find((o) => o.id === parametres.get("onglet"))?.id ?? "comptes";
  const [demandes, setDemandes] = useState({ creation: 0, import: 0 });
  /** Nombre de lignes de la liste affichée, montré dans l'onglet actif. */
  const [compteur, setCompteur] = useState<TotalListe<string> | null>(null);

  // Évite de rejouer une demande au retour sur la liste.
  useEffect(() => setDemandes({ creation: 0, import: 0 }), [onglet]);
  const demander = (action: keyof typeof demandes) => setDemandes((d) => ({ ...d, [action]: Date.now() }));

  const options = useQuery({ queryKey: clesReferentielTva.options(), queryFn: ({ signal }) => apiReferentielTva.options(signal) });
  const config = useMemo(() => configurationComptes(options.data), [options.data]);

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        title="Remboursements TVA"
        description="Comptes et natures extraits de DC et d'IG, règle d'appariement et lignes SROT des remboursements de TVA."
        actions={
          onglet === "comptes" ? (
            <>
              <ExportExcel
                titre="Remboursements TVA"
                fichier="remboursements-tva-comptes"
                note="Toutes les lignes, actives et inactives."
                feuilles={[feuilleReferentiel("comptes", "Comptes et natures", clesReferentielTva, apiReferentielTva.exporter)]}
              />
              {peutModifier ? (
                <>
                  <button type="button" className={BOUTON_HEADER} onClick={() => demander("import")}>
                    <Upload size={16} />
                    Importer
                  </button>
                  <button
                    type="button"
                    className={BOUTON_VERT}
                    style={{ background: SOF_VERT, border: `1px solid ${SOF_VERT}` }}
                    onClick={() => demander("creation")}
                  >
                    <Plus size={16} />
                    Ajouter
                  </button>
                </>
              ) : null}
            </>
          ) : null
        }
        onglets={
          <div className="flex flex-wrap gap-1.5 rounded-lg border border-[#e2e8f0] bg-white p-1.5" role="tablist" aria-label="Remboursements TVA">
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
                {o.id === onglet && o.id === "comptes" ? (
                  <CompteurOnglet ressource={config.ressource} compteur={compteur} />
                ) : null}
              </button>
            ))}
          </div>
        }
      />
      <div role="tabpanel">
        {onglet === "comptes" ? (
          <TableReferentielPagine
            config={config}
            api={API_TVA}
            peutModifier={peutModifier}
            masquerActionsGlobales
            onTotal={setCompteur}
            demandeCreation={demandes.creation}
            demandeImport={demandes.import}
          />
        ) : (
          <Parametres options={options.data} peutModifier={peutModifier} />
        )}
      </div>
    </div>
  );
}

/* -------------------------------------------------------------------------- */
/* Paramètres de la chaîne                                                    */
/* -------------------------------------------------------------------------- */

function Parametres({ options, peutModifier }: { options: OptionsReferentielTva | undefined; peutModifier: boolean }) {
  const queryClient = useQueryClient();
  const requete = useQuery({ queryKey: clesReferentielTva.parametres(), queryFn: ({ signal }) => apiReferentielTva.parametres(signal) });
  const [modifications, setModifications] = useState<Partial<ParametresTva>>({});
  const [erreurs, setErreurs] = useState<Record<string, string>>({});

  const enregistrer = useMutation({
    mutationFn: () => apiReferentielTva.enregistrerParametres(modifications),
    onSuccess: async () => {
      toast.success("Paramètres enregistrés.");
      setModifications({});
      setErreurs({});
      await queryClient.invalidateQueries({ queryKey: clesReferentielTva.parametres() });
    },
    onError: (e) => {
      const champs = e instanceof ErreurApi ? e.corps?.erreurs : undefined;
      if (champs && typeof champs === "object") setErreurs(champs as Record<string, string>);
      else toast.error(e instanceof Error ? e.message : "Enregistrement impossible.");
    },
  });

  if (requete.isPending) {
    return <SofChargement message={SOF_CHARGEMENT_DONNEES} compact minHeight={160} className="rounded-lg border border-[#e2e8f0] bg-white" />;
  }
  if (requete.isError) {
    return (
      <p role="alert" className="m-0 rounded-lg border border-[#fca5a5] bg-[#fef2f2] px-4 py-3 text-[13px] text-[#b91c1c]">
        {requete.error instanceof Error ? requete.error.message : "Paramètres indisponibles."}
      </p>
    );
  }

  const valeurs = { ...requete.data, ...modifications };
  const inchange = Object.keys(modifications).length === 0 || enregistrer.isPending;

  const choix = (cle: keyof ParametresTva, libelle: string, aide: string, liste: ChoixRef[], avecCode = false) => (
    <div className="flex flex-col gap-1">
      <label htmlFor={`parametre-${cle}`} className="text-[12px] font-semibold text-[#334155]">
        {libelle}
      </label>
      <select
        id={`parametre-${cle}`}
        className="h-[34px] w-full rounded-md border border-[#cbd5e1] bg-white px-2.5 text-[13px] text-[#0f172a] outline-none focus:border-[#2a7f62] disabled:bg-[#f8fafc] disabled:text-[#64748b]"
        disabled={!peutModifier}
        value={valeurs[cle]}
        onChange={(e) => setModifications((a) => ({ ...a, [cle]: e.target.value }))}
      >
        {liste.some((c) => c.code === valeurs[cle]) ? null : <option value={valeurs[cle]}>{valeurs[cle]}</option>}
        {liste.map((c) => (
          <option key={c.code} value={c.code}>
            {avecCode ? `${c.code} · ${c.libelle}` : c.libelle}
          </option>
        ))}
      </select>
      {erreurs[cle] ? (
        <p className="m-0 text-[12px] text-[#b91c1c]" role="alert">
          {erreurs[cle]}
        </p>
      ) : (
        <p className="m-0 text-[11.5px] text-[#64748b]">{aide}</p>
      )}
    </div>
  );

  return (
    <form
      aria-label="Paramètres de la chaîne"
      className="overflow-hidden rounded-lg border border-[#e2e8f0] bg-white"
      onSubmit={(e) => {
        e.preventDefault();
        enregistrer.mutate();
      }}
    >
      <div className="border-b border-[#e2e8f0] px-4 py-3">
        <h2 className="m-0 text-[15px] font-semibold text-[#0f172a]">Paramètres de la chaîne</h2>
        <p className="m-0 text-[12.5px] text-[#64748b]">Ils s'appliquent à la prochaine extraction, quelle que soit la période.</p>
      </div>
      <div className="grid grid-cols-1 gap-x-5 gap-y-4 px-4 py-4 md:grid-cols-2">
        {choix(
          "appariement",
          "Appariement mandat DC ↔ règlement IG",
          "Un règlement IG sert à un seul mandat, dans l'ordre des dates.",
          options?.appariements ?? [],
        )}
        {choix("mois_rattachement", "Mois de rattachement", "Mois où le remboursement est reporté dans la SROT.", options?.rattachements ?? [])}
        {choix("ligne_srot_courants", "Ligne SROT des remboursements courants", "Mandats émis dans l'exercice.", options?.lignes_srot ?? [], true)}
        {choix("ligne_srot_arrieres", "Ligne SROT des remboursements arriérés", "Mandats émis avant l'exercice.", options?.lignes_srot ?? [], true)}
        <div className="flex flex-col gap-1 md:col-span-2">
          <span className="text-[12px] font-semibold text-[#334155]">Sociétés pétrolières</span>
          <p className="m-0 text-[13px] text-[#0f172a]">
            {options ? `${options.nb_societes_tva} sociétés « Liste TVA »` : "…"} ·{" "}
            <Link className="font-semibold text-[#1e6650] underline" to={SOCIETES_TVA}>
              Recettes pétrolières › Sociétés
            </Link>
          </p>
          <p className="m-0 text-[11.5px] text-[#64748b]">
            Elles séparent les remboursements Pétrole et Hors pétrole. La liste se gère dans le référentiel pétrole.
          </p>
        </div>
      </div>
      {peutModifier ? (
        <div className="flex justify-end gap-2 border-t border-[#e2e8f0] px-4 py-3">
          <button
            type="button"
            className={BOUTON_HEADER}
            disabled={inchange}
            onClick={() => {
              setModifications({});
              setErreurs({});
            }}
          >
            Annuler
          </button>
          <button type="submit" className={BOUTON_VERT} style={{ background: SOF_VERT }} disabled={inchange}>
            {enregistrer.isPending ? "Enregistrement…" : "Enregistrer les paramètres"}
          </button>
        </div>
      ) : null}
    </form>
  );
}
