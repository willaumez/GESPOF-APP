import { useEffect, useMemo, useState } from "react";
import { useSearchParams } from "react-router-dom";
import { useQuery } from "@tanstack/react-query";
import { Plus, Upload } from "lucide-react";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { ExportExcel } from "@/portails/Sof/components/export/ExportExcel";
import { feuilleReferentiel } from "@/portails/Sof/lib/export-referentiel";
import { CompteurOnglet, type TotalListe } from "@/portails/Sof/components/referentiel/CompteurOnglet";
import {
  BadgeStatut,
  MONO,
  TableReferentielPagine,
  parametresSansListe,
  type ApiReferentiel,
  type ChampConfig,
  type ConfigOnglet,
  type FiltreConfig,
  type OptionListe,
} from "@/portails/Sof/components/referentiel/TableReferentielPagine";
import {
  HORS_SROT,
  apiReferentielCorrespondants,
  clesReferentielCorrespondants,
  type LigneCorrespondant,
  type LigneParRessourceCorrespondants,
  type OptionsReferentielCorrespondants,
  type RessourceCorrespondants,
} from "@/portails/Sof/api/referentiels/referentielCorrespondants";
import type { LigneSrotRef } from "@/portails/Sof/api/referentiels/referentielPetrole";
import { useAuth } from "@/shared/hooks/use-auth";
import { cn } from "@/shared/lib/utils";

const ONGLETS: Array<{ id: RessourceCorrespondants; libelle: string }> = [
  { id: "categories", libelle: "Catégories" },
  { id: "comptes", libelle: "Comptes" },
  { id: "racines", libelle: "Racines surveillées" },
];

/** Paramètres de filtre de tous les onglets (retirés de l'URL au changement d'onglet). */
const FILTRES_URL = ["categorie", "recettes", "depenses", "exception", "statut"];

const SOF_VERT = "#2a7f62";
const BOUTON_HEADER =
  "inline-flex h-[38px] items-center gap-2 rounded-md border border-[#cbd5e1] bg-white px-3.5 text-[13.5px] font-semibold text-[#0f172a] hover:brightness-95 disabled:opacity-50";
const BOUTON_VERT =
  "inline-flex h-[38px] items-center gap-2 rounded-md px-3.5 text-[13.5px] font-semibold text-white hover:brightness-95 disabled:cursor-not-allowed disabled:opacity-50";

const API_CORRESPONDANTS: ApiReferentiel<LigneParRessourceCorrespondants> = {
  racine: clesReferentielCorrespondants.racine,
  cleListe: clesReferentielCorrespondants.liste,
  lister: apiReferentielCorrespondants.lister,
  creer: apiReferentielCorrespondants.creer,
  modifier: apiReferentielCorrespondants.modifier,
  supprimer: apiReferentielCorrespondants.supprimer,
  desactiver: apiReferentielCorrespondants.desactiver,
  reactiver: apiReferentielCorrespondants.reactiver,
  exporter: apiReferentielCorrespondants.exporter,
  apercuImport: apiReferentielCorrespondants.apercuImport,
  importer: apiReferentielCorrespondants.importer,
  prefixeFichier: "correspondants",
};

type Config<R extends RessourceCorrespondants> = ConfigOnglet<R, LigneParRessourceCorrespondants>;

const ouiNon = (v: boolean) => (v ? "oui" : "non");
const STATUT: FiltreConfig = {
  cle: "statut",
  libelle: "Statut",
  genre: "liste",
  options: [
    { valeur: "actifs", libelle: "Actifs" },
    { valeur: "inactifs", libelle: "Inactifs" },
    { valeur: "tous", libelle: "Tous" },
  ],
  defaut: "actifs",
};

const lignesSrot = (lignes: LigneSrotRef[] | undefined): OptionListe[] => [
  ...(lignes ?? []).map((l) => ({ valeur: l.code, libelle: `${l.code} · ${l.libelle}` })),
  { valeur: HORS_SROT, libelle: "Hors SROT" },
];

/** Une catégorie désactivée reste visible sur les comptes qui l'ont déjà. */
const listeCategories = (options: OptionsReferentielCorrespondants | undefined): OptionListe[] =>
  (options?.categories ?? []).map((c) => ({ valeur: String(c.id), libelle: c.actif ? c.libelle : `${c.libelle} (inactive)` }));

/** Ligne SROT d'un sens : code (libellé au survol), ou « Hors SROT » et son motif. */
function LigneSrot({ ligne }: { ligne: LigneCorrespondant }) {
  return (
    <span className="inline-flex flex-col gap-0.5">
      <span className="inline-flex items-center gap-1.5">
        {ligne.code ? (
          <span className="font-semibold text-[#1e6650]" style={{ fontFamily: MONO }} title={ligne.libelle}>
            {ligne.code}
          </span>
        ) : (
          <span className="text-[12px] font-semibold whitespace-nowrap text-[#92400e]">Hors SROT</span>
        )}
        {ligne.exception ? (
          <span
            className="rounded border border-[#fcd34d] bg-[#fffbeb] px-1 py-px text-[10.5px] font-semibold whitespace-nowrap text-[#92400e]"
            title="Ligne propre à ce compte : elle l'emporte sur celle de la catégorie."
          >
            propre au compte
          </span>
        ) : null}
      </span>
      {ligne.motif ? <span className="max-w-[300px] text-[11.5px] text-[#64748b]">{ligne.motif}</span> : null}
    </span>
  );
}

const filtresLignes = (options: OptionsReferentielCorrespondants | undefined): FiltreConfig[] => [
  { cle: "recettes", libelle: "Ligne recettes", genre: "liste", options: lignesSrot(options?.lignes_recettes), libelleTous: "Toutes" },
  { cle: "depenses", libelle: "Ligne dépenses", genre: "liste", options: lignesSrot(options?.lignes_depenses), libelleTous: "Toutes" },
];

function configurationCategories(options: OptionsReferentielCorrespondants | undefined): Config<"categories"> {
  const sens = (nom: "recettes" | "depenses", libelle: string, lignes: LigneSrotRef[] | undefined): ChampConfig[] => [
    { cle: `ligne_${nom}`, libelle: `Ligne SROT ${libelle}`, genre: "recherche", requis: true, options: lignesSrot(lignes) },
    {
      cle: `motif_${nom}`,
      libelle: `Motif hors SROT (${libelle})`,
      genre: "texte",
      requis: true,
      visibleSi: (v) => v[`ligne_${nom}`] === HORS_SROT,
      aide: "Où ces montants sont comptés, ou pourquoi ils ne le sont pas.",
    },
  ];
  return {
    ressource: "categories",
    titre: "Catégories",
    unite: { singulier: "catégorie", pluriel: "catégories" },
    messageVide: "Aucune catégorie ne correspond à la recherche.",
    placeholderRecherche: "Catégorie, ligne ou motif…",
    colonnes: [
      { cle: "categorie", titre: "Catégorie", tri: "categorie", rendu: (c) => <span className="font-medium">{c.categorie}</span> },
      { cle: "recettes", titre: "Recettes → ligne", tri: "recettes", rendu: (c) => <LigneSrot ligne={c.recettes} /> },
      { cle: "depenses", titre: "Dépenses → ligne", tri: "depenses", rendu: (c) => <LigneSrot ligne={c.depenses} /> },
      { cle: "nb_comptes", titre: "Nb comptes", tri: "nb_comptes", aligne: "droite", rendu: (c) => c.nb_comptes },
      { cle: "statut", titre: "Statut", tri: "statut", aligne: "centre", rendu: (c) => <BadgeStatut actif={c.actif} /> },
    ],
    filtres: [...filtresLignes(options), STATUT],
    champs: [
      {
        cle: "categorie",
        libelle: "Catégorie",
        genre: "texte",
        requis: true,
        pleineLargeur: true,
        aide: "Libellé exact utilisé par la DSI, majuscules et accents compris. S'il change, les fichiers DSI déjà importés ne retrouveront plus cette catégorie.",
      },
      ...sens("recettes", "recettes", options?.lignes_recettes),
      ...sens("depenses", "dépenses", options?.lignes_depenses),
      { cle: "ordre", libelle: "Ordre", genre: "nombre" },
      { cle: "actif", libelle: "Actif", genre: "booleen" },
    ],
    titreFormulaire: { creation: "Nouvelle catégorie", modification: "Catégorie" },
    cle: (c) => String(c.id),
    libelleLigne: (c) => c.categorie,
    estActif: (c) => c.actif,
    versFormulaire: (c) => ({
      categorie: c?.categorie ?? "",
      ligne_recettes: c ? (c.recettes.code ?? HORS_SROT) : "",
      motif_recettes: c?.recettes.motif ?? "",
      ligne_depenses: c ? (c.depenses.code ?? HORS_SROT) : "",
      motif_depenses: c?.depenses.motif ?? "",
      ordre: c ? String(c.ordre) : "",
      actif: ouiNon(c?.actif ?? true),
    }),
    desactivation: "suppression",
    messageDesactivation: "Une catégorie inactive n'est plus reconnue : ses comptes n'arrivent plus dans aucune ligne SROT.",
    colonnesImport: [
      { cle: "Catégorie", libelle: "Libellé exact de la DSI", obligatoire: true, exemple: "Fonds Communs" },
      { cle: "Ligne SROT recettes", libelle: "Code, ou « Hors SROT »", exemple: "AAE" },
      { cle: "Motif hors SROT recettes", libelle: "Obligatoire si Hors SROT", exemple: "" },
      { cle: "Ligne SROT dépenses", libelle: "Code, ou « Hors SROT »", exemple: "AU" },
      { cle: "Motif hors SROT dépenses", libelle: "Obligatoire si Hors SROT", exemple: "" },
      { cle: "Ordre", libelle: "Rang dans la liste", exemple: "10" },
      { cle: "Statut", libelle: "Actif / Inactif", exemple: "Actif" },
    ],
    nomFichierImport: "correspondants-categories.xlsx",
  };
}

function configurationComptes(options: OptionsReferentielCorrespondants | undefined): Config<"comptes"> {
  const categories = listeCategories(options);
  const particuliere = (nom: "recettes" | "depenses", libelle: string, lignes: LigneSrotRef[] | undefined): ChampConfig => ({
    cle: `ligne_${nom}`,
    libelle: `Ligne ${libelle} particulière`,
    genre: "recherche",
    options: [{ valeur: "", libelle: "Suit la catégorie" }, ...lignesSrot(lignes)],
    placeholder: "Suit la catégorie",
    aide: "Facultative : elle l'emporte sur la catégorie.",
  });
  return {
    ressource: "comptes",
    titre: "Comptes",
    unite: { singulier: "compte", pluriel: "comptes" },
    messageVide: "Aucun compte ne correspond à la recherche.",
    placeholderRecherche: "Compte, libellé ou catégorie…",
    colonnes: [
      {
        cle: "compte",
        titre: "Compte",
        tri: "compte",
        className: "whitespace-nowrap",
        rendu: (c) => (
          <span>
            <span className="font-semibold" style={{ fontFamily: MONO }}>
              {c.compte}
            </span>
            {c.inclut_sous_comptes ? <span className="block text-[11.5px] text-[#64748b]">et ses sous-comptes</span> : null}
          </span>
        ),
      },
      {
        cle: "libelle",
        titre: "Libellé",
        tri: "libelle",
        rendu: (c) => c.libelle || <span className="text-[#94a3b8]">Sans libellé</span>,
      },
      { cle: "categorie", titre: "Catégorie", tri: "categorie", rendu: (c) => c.categorie.libelle },
      { cle: "recettes", titre: "Recettes → ligne", tri: "recettes", rendu: (c) => <LigneSrot ligne={c.recettes} /> },
      { cle: "depenses", titre: "Dépenses → ligne", tri: "depenses", rendu: (c) => <LigneSrot ligne={c.depenses} /> },
      {
        cle: "suivi_ailleurs",
        titre: "Aussi suivi dans",
        rendu: (c) => (c.suivi_ailleurs.length > 0 ? c.suivi_ailleurs.join(", ") : <span className="text-[#94a3b8]">—</span>),
      },
      { cle: "statut", titre: "Statut", tri: "statut", aligne: "centre", rendu: (c) => <BadgeStatut actif={c.actif} /> },
    ],
    filtres: [
      { cle: "categorie", libelle: "Catégorie", genre: "liste", options: categories, libelleTous: "Toutes les catégories" },
      ...filtresLignes(options),
      {
        cle: "exception",
        libelle: "Ligne propre",
        genre: "liste",
        options: [
          { valeur: "oui", libelle: "Oui" },
          { valeur: "non", libelle: "Non" },
        ],
        libelleTous: "Tous",
      },
      STATUT,
    ],
    champs: [
      {
        cle: "compte",
        libelle: "Compte",
        genre: "texte",
        requis: true,
        mono: true,
        placeholder: "9999-999",
        verrouilleEnModification: true,
        aide: "9999-999 ou 9999-99 ; une racine s'écrit 9999-.",
        auChangement: (valeur) => (/^\d{4}-$/.test(valeur.trim()) ? { inclut_sous_comptes: "oui" } : { inclut_sous_comptes: "non" }),
      },
      {
        cle: "inclut_sous_comptes",
        libelle: "Inclut les sous-comptes",
        genre: "booleen",
        aide: "Oui : tout compte qui commence ainsi suit cette ligne, sauf s'il a la sienne.",
      },
      {
        cle: "libelle",
        libelle: "Libellé",
        genre: "texte",
        pleineLargeur: true,
        action: {
          libelle: "Reprendre le libellé Oracle",
          executer: (v) => apiReferentielCorrespondants.libelleOracle(v.compte ?? ""),
        },
      },
      { cle: "categorie", libelle: "Catégorie", genre: "recherche", requis: true, options: categories, pleineLargeur: true },
      particuliere("recettes", "recettes", options?.lignes_recettes),
      particuliere("depenses", "dépenses", options?.lignes_depenses),
      {
        cle: "motif_hors_srot",
        libelle: "Motif hors SROT",
        genre: "texte",
        requis: true,
        pleineLargeur: true,
        visibleSi: (v) => v.ligne_recettes === HORS_SROT || v.ligne_depenses === HORS_SROT,
        aide: "Ex. « Déjà compté dans les recettes douanières ».",
      },
      { cle: "actif", libelle: "Actif", genre: "booleen" },
    ],
    titreFormulaire: { creation: "Nouveau compte", modification: "Compte" },
    cle: (c) => c.compte,
    libelleLigne: (c) => (c.libelle ? `${c.compte} · ${c.libelle}` : c.compte),
    estActif: (c) => c.actif,
    versFormulaire: (c) => ({
      compte: c?.compte ?? "",
      inclut_sous_comptes: ouiNon(c?.inclut_sous_comptes ?? false),
      libelle: c?.libelle ?? "",
      categorie: c ? String(c.categorie.id) : "",
      ligne_recettes: c?.ligne_recettes_particuliere ?? "",
      ligne_depenses: c?.ligne_depenses_particuliere ?? "",
      motif_hors_srot: c?.motif_hors_srot ?? "",
      actif: ouiNon(c?.actif ?? true),
    }),
    desactivation: "suppression",
    messageDesactivation: "Un compte inactif n'est plus reconnu : il suit sa racine s'il en a une, sinon il redevient à classer.",
    colonnesImport: [
      { cle: "Compte", libelle: "9999-999, 9999-99 ou racine 9999-", obligatoire: true, exemple: "4663-278" },
      { cle: "Libellé", libelle: "Libellé", exemple: "" },
      { cle: "Inclut les sous-comptes", libelle: "Oui / Non", exemple: "Non" },
      { cle: "Catégorie", libelle: "Libellé exact", obligatoire: true, exemple: "Fonds Communs" },
      { cle: "Ligne recettes particulière", libelle: "Code, ou « Hors SROT »", exemple: "" },
      { cle: "Ligne dépenses particulière", libelle: "Code, ou « Hors SROT »", exemple: "AS" },
      { cle: "Motif hors SROT", libelle: "Obligatoire si Hors SROT", exemple: "" },
      { cle: "Statut", libelle: "Actif / Inactif", exemple: "Actif" },
    ],
    nomFichierImport: "correspondants-comptes.xlsx",
  };
}

function configurationRacines(options: OptionsReferentielCorrespondants | undefined): Config<"racines"> {
  return {
    ressource: "racines",
    titre: "Racines surveillées",
    unite: { singulier: "racine", pluriel: "racines" },
    messageVide: "Aucune racine ne correspond à la recherche.",
    placeholderRecherche: "Racine ou catégorie…",
    colonnes: [
      {
        cle: "racine",
        titre: "Racine",
        tri: "racine",
        rendu: (r) => (
          <span className="font-semibold" style={{ fontFamily: MONO }}>
            {r.racine}
          </span>
        ),
      },
      {
        cle: "categorie",
        titre: "Catégorie proposée",
        tri: "categorie",
        rendu: (r) => r.categorie?.libelle ?? <span className="text-[#94a3b8]">Aucune : plusieurs catégories possibles</span>,
      },
      { cle: "nb_comptes", titre: "Nb comptes", tri: "nb_comptes", aligne: "droite", rendu: (r) => r.nb_comptes },
      { cle: "statut", titre: "Statut", tri: "statut", aligne: "centre", rendu: (r) => <BadgeStatut actif={r.actif} /> },
    ],
    filtres: [STATUT],
    champs: [
      {
        cle: "racine",
        libelle: "Racine",
        genre: "texte",
        requis: true,
        mono: true,
        placeholder: "9999",
        verrouilleEnModification: true,
        aide: "4 chiffres. Un nouveau compte mouvementé sous cette racine sera à classer.",
      },
      {
        cle: "categorie",
        libelle: "Catégorie proposée",
        genre: "recherche",
        options: [{ valeur: "", libelle: "Aucune" }, ...listeCategories(options)],
        aide: "Facultative : elle prépare le classement d'un nouveau compte.",
      },
      { cle: "actif", libelle: "Actif", genre: "booleen" },
    ],
    titreFormulaire: { creation: "Nouvelle racine", modification: "Racine surveillée" },
    cle: (r) => r.racine,
    libelleLigne: (r) => r.racine,
    estActif: (r) => r.actif,
    versFormulaire: (r) => ({
      racine: r?.racine ?? "",
      categorie: r?.categorie ? String(r.categorie.id) : "",
      actif: ouiNon(r?.actif ?? true),
    }),
    desactivation: "suppression",
    messageDesactivation: "Les nouveaux comptes de cette racine ne seront plus signalés.",
    colonnesImport: [
      { cle: "Racine", libelle: "4 chiffres", obligatoire: true, exemple: "4443" },
      { cle: "Catégorie proposée", libelle: "Libellé exact", exemple: "Agences Comptables" },
      { cle: "Statut", libelle: "Actif / Inactif", exemple: "Actif" },
    ],
    nomFichierImport: "correspondants-racines.xlsx",
  };
}

/**
 * Configuration › Référentiels › Correspondants : la catégorie de chaque compte, et la ligne SROT
 * de chaque catégorie en recettes et en dépenses.
 */
export default function ReferentielCorrespondants() {
  const { hasAnyRole } = useAuth();
  const peutModifier = hasAnyRole(["CHEF_SOF"]);
  const [parametres, setParametres] = useSearchParams();
  const onglet: RessourceCorrespondants = ONGLETS.find((o) => o.id === parametres.get("onglet"))?.id ?? "categories";
  const [demandes, setDemandes] = useState({ creation: 0, import: 0 });
  /** Nombre de lignes de la liste affichée, montré dans l'onglet actif. */
  const [compteur, setCompteur] = useState<TotalListe<RessourceCorrespondants> | null>(null);

  // Évite de rejouer une demande au montage d'un autre onglet.
  useEffect(() => setDemandes({ creation: 0, import: 0 }), [onglet]);
  const demander = (action: keyof typeof demandes) => setDemandes((d) => ({ ...d, [action]: Date.now() }));

  const options = useQuery({
    queryKey: clesReferentielCorrespondants.options(),
    queryFn: ({ signal }) => apiReferentielCorrespondants.options(signal),
  });
  const configs = useMemo(
    () => ({
      categories: configurationCategories(options.data),
      comptes: configurationComptes(options.data),
      racines: configurationRacines(options.data),
    }),
    [options.data],
  );
  const tableau = {
    api: API_CORRESPONDANTS,
    peutModifier,
    masquerActionsGlobales: true,
    onTotal: setCompteur,
    demandeCreation: demandes.creation,
    demandeImport: demandes.import,
  };

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        title="Correspondants"
        description="Compte → catégorie → ligne SROT, en recettes et en dépenses. Une modification vaut pour tous les mois non clôturés."
        actions={
          <>
            <ExportExcel
              titre="Correspondants"
              fichier="correspondants"
              note="Toutes les lignes, actives et inactives."
              feuilles={ONGLETS.map((o) => feuilleReferentiel(o.id, o.libelle, clesReferentielCorrespondants, apiReferentielCorrespondants.exporter))}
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
        }
        onglets={
          <div className="flex flex-wrap gap-1.5 rounded-lg border border-[#e2e8f0] bg-white p-1.5" role="tablist" aria-label="Correspondants">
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
                {o.id === onglet ? <CompteurOnglet ressource={o.id} compteur={compteur} /> : null}
              </button>
            ))}
          </div>
        }
      />
      <div role="tabpanel">
        {onglet === "categories" ? <TableReferentielPagine key="categories" config={configs.categories} {...tableau} /> : null}
        {onglet === "comptes" ? <TableReferentielPagine key="comptes" config={configs.comptes} {...tableau} /> : null}
        {onglet === "racines" ? <TableReferentielPagine key="racines" config={configs.racines} {...tableau} /> : null}
      </div>
    </div>
  );
}
