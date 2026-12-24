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
import {
  apiReferentielRetenues,
  clesReferentielRetenues,
  type LigneParRessourceRetenues,
  type OptionsReferentielRetenues,
  type ParametresRetenues,
} from "@/portails/Sof/api/referentiels/referentielRetenues";
import { useAuth } from "@/shared/hooks/use-auth";
import { ErreurApi } from "@/shared/lib/api";
import { cn } from "@/shared/lib/utils";

type Onglet = "comptes" | "parametres";

const ONGLETS: Array<{ id: Onglet; libelle: string }> = [
  { id: "comptes", libelle: "Comptes" },
  { id: "parametres", libelle: "Paramètres" },
];

/** Paramètres de filtre de la liste (retirés de l'URL au changement d'onglet). */
const FILTRES_URL = ["ligne_srot", "statut"];

const FICHES_COMPTES = "/sof/imports/services/fiches-comptes";

const SOF_VERT = "#2a7f62";
const BOUTON_HEADER =
  "inline-flex h-[38px] items-center gap-2 rounded-md border border-[#cbd5e1] bg-white px-3.5 text-[13.5px] font-semibold text-[#0f172a] hover:brightness-95 disabled:opacity-50";
const BOUTON_VERT =
  "inline-flex h-[38px] items-center gap-2 rounded-md px-3.5 text-[13.5px] font-semibold text-white hover:brightness-95 disabled:cursor-not-allowed disabled:opacity-50";

const API_RETENUES: ApiReferentiel<LigneParRessourceRetenues> = {
  racine: clesReferentielRetenues.racine,
  cleListe: clesReferentielRetenues.liste,
  lister: apiReferentielRetenues.lister,
  creer: apiReferentielRetenues.creer,
  modifier: apiReferentielRetenues.modifier,
  supprimer: apiReferentielRetenues.supprimer,
  desactiver: apiReferentielRetenues.desactiver,
  reactiver: apiReferentielRetenues.reactiver,
  exporter: apiReferentielRetenues.exporter,
  apercuImport: apiReferentielRetenues.apercuImport,
  importer: apiReferentielRetenues.importer,
  prefixeFichier: "retenues-pension-cnamgs",
};

const ouiNon = (v: boolean) => (v ? "oui" : "non");

function Mono({ children, className }: { children: ReactNode; className?: string }) {
  return (
    <span className={cn("text-[#0f172a]", className)} style={{ fontFamily: MONO }}>
      {children}
    </span>
  );
}

function configurationComptes(options: OptionsReferentielRetenues | undefined): ConfigOnglet<"comptes", LigneParRessourceRetenues> {
  const lignes: OptionListe[] = (options?.lignes_srot ?? []).map((l) => ({ valeur: l.code, libelle: `${l.code} · ${l.libelle}` }));
  return {
    ressource: "comptes",
    titre: "Comptes",
    unite: { singulier: "compte", pluriel: "comptes" },
    messageVide: "Aucun compte ne correspond à la recherche.",
    placeholderRecherche: "Compte, libellé ou ligne SROT…",
    colonnes: [
      { cle: "compte", titre: "Compte", tri: "compte", className: "whitespace-nowrap", rendu: (c) => <Mono className="font-semibold">{c.compte}</Mono> },
      { cle: "libelle_ligne", titre: "Libellé de ligne", tri: "libelle_ligne", rendu: (c) => <span className="font-medium">{c.libelle_ligne}</span> },
      {
        cle: "libelle",
        titre: "Libellé Oracle",
        tri: "libelle",
        rendu: (c) => (c.libelle ? c.libelle : <span className="text-[#94a3b8]">—</span>),
      },
      {
        cle: "ligne_srot",
        titre: "Ligne SROT",
        tri: "ligne_srot",
        rendu: (c) => (
          <span title={c.ligne_srot.libelle}>
            <Mono className="font-semibold text-[#1e6650]">{c.ligne_srot.code}</Mono>{" "}
            <span className="text-[12.5px] text-[#475569]">{c.ligne_srot.libelle}</span>
          </span>
        ),
      },
      { cle: "statut", titre: "Statut", tri: "statut", aligne: "centre", rendu: (c) => <BadgeStatut actif={c.actif} /> },
    ],
    filtres: [
      { cle: "ligne_srot", libelle: "Ligne SROT", genre: "liste", options: lignes, libelleTous: "Toutes" },
      {
        cle: "statut",
        libelle: "Statut",
        genre: "liste",
        options: [
          { valeur: "actifs", libelle: "Actifs" },
          { valeur: "inactifs", libelle: "Inactifs" },
          { valeur: "tous", libelle: "Tous" },
        ],
        // 7251-1 et 7251-2, inactifs au départ, doivent se voir sans les chercher.
        defaut: "tous",
      },
    ],
    champs: [
      { cle: "compte", libelle: "Compte", genre: "texte", requis: true, mono: true, placeholder: "9999-999", verrouilleEnModification: true },
      { cle: "ligne_srot", libelle: "Ligne SROT", genre: "liste", requis: true, options: lignes },
      {
        cle: "libelle_ligne",
        libelle: "Libellé de ligne",
        genre: "texte",
        requis: true,
        pleineLargeur: true,
        placeholder: "ex. Régime général",
        aide: "Ce que l'agent lit dans les tableaux des retenues.",
      },
      {
        cle: "libelle",
        libelle: "Libellé Oracle",
        genre: "texte",
        pleineLargeur: true,
        action: { libelle: "Reprendre le libellé Oracle", executer: (v) => apiReferentielRetenues.libelleOracle(v.compte ?? "") },
      },
      { cle: "ordre", libelle: "Ordre", genre: "nombre", placeholder: "0" },
      { cle: "actif", libelle: "Actif", genre: "booleen" },
    ],
    titreFormulaire: { creation: "Nouveau compte", modification: "Compte de retenues" },
    cle: (c) => c.compte,
    libelleLigne: (c) => `${c.compte} · ${c.libelle_ligne}`,
    estActif: (c) => c.actif,
    versFormulaire: (c) => ({
      compte: c?.compte ?? "",
      ligne_srot: c?.ligne_srot.code ?? "",
      libelle_ligne: c?.libelle_ligne ?? "",
      libelle: c?.libelle ?? "",
      ordre: String(c?.ordre ?? 0),
      actif: ouiNon(c?.actif ?? true),
    }),
    versDonnees: (v) => ({
      compte: v.compte,
      ligne_srot: v.ligne_srot,
      libelle_ligne: v.libelle_ligne,
      libelle: v.libelle,
      ordre: v.ordre,
      actif: v.actif,
    }),
    desactivation: "suppression",
    messageDesactivation:
      "Un compte inactif n'est plus lu par la chaîne du mois. « Inactif » vaut pour toutes les périodes : il n'y a pas de dates de validité.",
    colonnesImport: [
      { cle: "Compte", libelle: "Format 9999-9, 9999-99 ou 9999-999", obligatoire: true, exemple: "4311-1" },
      { cle: "Libellé de ligne", libelle: "Ce que l'agent lit dans les tableaux", obligatoire: true, exemple: "Régime général" },
      { cle: "Libellé Oracle", libelle: "Libellé du compte dans Oracle", exemple: "" },
      { cle: "Ligne SROT", libelle: "Code de la ligne (410 ou 420)", obligatoire: true, exemple: "410" },
      { cle: "Ordre", libelle: "Ordre d'affichage", exemple: "10" },
      { cle: "Statut", libelle: "Actif / Inactif", exemple: "Actif" },
    ],
    nomFichierImport: "retenues-pension-cnamgs-comptes.xlsx",
  };
}

/**
 * Configuration › Référentiels › Retenues pension et CNAMGS : les comptes de retenues sur la solde,
 * la ligne SROT de chacun (410 pensions, 420 assurance maladie) et d'où viennent leurs montants.
 */
export default function ReferentielRetenues() {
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

  const options = useQuery({ queryKey: clesReferentielRetenues.options(), queryFn: ({ signal }) => apiReferentielRetenues.options(signal) });
  const config = useMemo(() => configurationComptes(options.data), [options.data]);

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        title="Retenues pension et CNAMGS"
        description="Comptes des retenues sur la solde et leur ligne SROT : pensions (410), assurance maladie (420)."
        actions={
          onglet === "comptes" ? (
            <>
              <ExportExcel
                titre="Retenues pension et CNAMGS"
                fichier="retenues-pension-cnamgs-comptes"
                note="Toutes les lignes, actives et inactives."
                feuilles={[feuilleReferentiel("comptes", "Comptes", clesReferentielRetenues, apiReferentielRetenues.exporter)]}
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
          <div
            className="flex flex-wrap gap-1.5 rounded-lg border border-[#e2e8f0] bg-white p-1.5"
            role="tablist"
            aria-label="Retenues pension et CNAMGS"
          >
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
            api={API_RETENUES}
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

function Parametres({ options, peutModifier }: { options: OptionsReferentielRetenues | undefined; peutModifier: boolean }) {
  const queryClient = useQueryClient();
  const requete = useQuery({ queryKey: clesReferentielRetenues.parametres(), queryFn: ({ signal }) => apiReferentielRetenues.parametres(signal) });
  const [modifications, setModifications] = useState<Partial<ParametresRetenues>>({});
  const [erreurs, setErreurs] = useState<Record<string, string>>({});

  const enregistrer = useMutation({
    mutationFn: () => apiReferentielRetenues.enregistrerParametres(modifications),
    onSuccess: async () => {
      toast.success("Paramètres enregistrés.");
      setModifications({});
      setErreurs({});
      await queryClient.invalidateQueries({ queryKey: clesReferentielRetenues.parametres() });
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

  const choix = (
    cle: keyof ParametresRetenues,
    libelle: string,
    aide: ReactNode,
    liste: Array<{ code: string; libelle: string; disponible?: boolean }>,
  ) => (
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
            {c.disponible === false ? `${c.libelle} (pas encore disponible)` : c.libelle}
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
        <p className="m-0 text-[12.5px] text-[#64748b]">Ils s'appliquent à la prochaine lecture de la source, quelle que soit la période.</p>
      </div>
      <div className="grid grid-cols-1 gap-x-5 gap-y-4 px-4 py-4 md:grid-cols-2">
        {choix(
          "source_montants",
          "Source des montants",
          <>
            Fiches de comptes déposées dans{" "}
            <Link className="font-semibold text-[#1e6650] underline" to={FICHES_COMPTES}>
              Imports › Fiches de comptes
            </Link>
            . Source Oracle : en attente du form de la fiche de compte.
          </>,
          options?.sources ?? [],
        )}
        {choix(
          "montant_retenu",
          "Montant retenu",
          "Les retenues sont au crédit ; les débits sont les reversements à la caisse.",
          options?.montants ?? [],
        )}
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
