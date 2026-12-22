import { useEffect, useMemo, useState, type ReactNode } from "react";
import { useSearchParams } from "react-router-dom";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { Download, FileSpreadsheet, Plus, Upload } from "lucide-react";
import { toast } from "sonner";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { CompteurOnglet, type TotalListe } from "@/portails/Sof/components/referentiel/CompteurOnglet";
import { SofChargement, SOF_CHARGEMENT_DONNEES } from "@/portails/Sof/components/SofTableChargement";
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
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/shared/components/ui/dialog";
import {
  apiReferentielFiscal,
  clesReferentielFiscal,
  type ChoixRef,
  type CodeRfRef,
  type CompteFiscalRef,
  type GroupeFiscalRef,
  type LigneParRessourceFiscale,
  type ModeReglementFiscalRef,
  type NatureFiscaleRef,
  type OptionsReferentielFiscal,
  type ParametresFiscaux,
  type RessourceFiscale,
} from "@/portails/Sof/api/referentiels/referentielFiscal";
import type { LigneSrotRef } from "@/portails/Sof/api/referentiels/referentielPetrole";
import { useAuth } from "@/shared/hooks/use-auth";
import { ErreurApi } from "@/shared/lib/api";
import { cn } from "@/shared/lib/utils";

type Onglet = "groupes" | "comptes" | "matrice" | "natures" | "identification";

/** Onglets dans l'ordre de configuration : chaque liste s'appuie sur la précédente. */
const ONGLETS: Array<{ id: Onglet; libelle: string }> = [
  { id: "groupes", libelle: "Groupes de comptes" },
  { id: "comptes", libelle: "Comptes" },
  { id: "matrice", libelle: "Matrice RF" },
  { id: "natures", libelle: "Natures" },
  { id: "identification", libelle: "Identification" },
];

/** Feuilles de l'export, dans l'ordre des onglets (« Identification » = modes de règlement). */
const FEUILLES_EXPORT: Array<{ id: RessourceFiscale; libelle: string; feuille: string }> = [
  { id: "groupes", libelle: "Groupes de comptes", feuille: "Groupes" },
  { id: "comptes", libelle: "Comptes", feuille: "Comptes" },
  { id: "matrice", libelle: "Matrice RF", feuille: "Matrice RF" },
  { id: "natures", libelle: "Natures", feuille: "Natures" },
  { id: "modes", libelle: "Modes de règlement", feuille: "Modes de règlement" },
];

/** Paramètres de filtre de tous les onglets (retirés de l'URL au changement d'onglet). */
const FILTRES_URL = [
  "groupe",
  "role",
  "exercice",
  "controle",
  "niveau",
  "table",
  "code_rf",
  "ligne_srot",
  "petroliere",
  "correspondance",
  "statut",
];

const SOF_VERT = "#2a7f62";
const BOUTON_HEADER =
  "inline-flex h-[38px] items-center gap-2 rounded-md border border-[#cbd5e1] bg-white px-3.5 text-[13.5px] font-semibold text-[#0f172a] hover:brightness-95 disabled:opacity-50";
const BOUTON_VERT =
  "inline-flex h-[38px] items-center gap-2 rounded-md px-3.5 text-[13.5px] font-semibold text-white hover:brightness-95 disabled:cursor-not-allowed disabled:opacity-50";

const MESSAGE_TOUTES_PERIODES = "« Inactif » vaut pour toutes les périodes : il n'y a pas de dates de validité.";

const API_FISCAL: ApiReferentiel<LigneParRessourceFiscale> = {
  racine: clesReferentielFiscal.racine,
  cleListe: (ressource, criteres) => clesReferentielFiscal.liste(ressource, criteres),
  lister: apiReferentielFiscal.lister,
  creer: apiReferentielFiscal.creer,
  modifier: apiReferentielFiscal.modifier,
  supprimer: apiReferentielFiscal.supprimer,
  desactiver: apiReferentielFiscal.desactiver,
  reactiver: apiReferentielFiscal.reactiver,
  exporter: apiReferentielFiscal.exporter,
  apercuImport: apiReferentielFiscal.apercuImport,
  importer: apiReferentielFiscal.importer,
  prefixeFichier: "recettes-fiscales",
};

const FILTRE_STATUT: FiltreConfig = {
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

const FILTRE_CORRESPONDANCE: FiltreConfig = {
  cle: "correspondance",
  libelle: "Correspondance",
  genre: "liste",
  options: [
    { valeur: "A_CONFIRMER", libelle: "À confirmer" },
    { valeur: "VALIDEE", libelle: "Validée" },
  ],
  libelleTous: "Toutes",
};

const CHAMP_ACTIF: ChampConfig = { cle: "actif", libelle: "Actif", genre: "booleen" };
const CHAMP_VALIDEE: ChampConfig = {
  cle: "validee",
  libelle: "Correspondance validée",
  genre: "booleen",
  aide: "Réservé au chef SOF. Non = à confirmer.",
};

const ouiNon = (v: boolean | undefined) => (v ? "oui" : "non");

/* -------------------------------------------------------------------------- */
/* Rendus                                                                     */
/* -------------------------------------------------------------------------- */

function Mono({ children, className }: { children: ReactNode; className?: string }) {
  return (
    <span className={cn("text-[#0f172a]", className)} style={{ fontFamily: MONO }}>
      {children}
    </span>
  );
}

function Absent() {
  return <span className="text-[#94a3b8]">—</span>;
}

function OuiNon({ valeur }: { valeur: boolean }) {
  return valeur ? <span className="font-medium text-[#1e6650]">Oui</span> : <span className="text-[#94a3b8]">Non</span>;
}

function BadgeRole({ role }: { role: ChoixRef }) {
  return (
    <span
      className={cn(
        "rounded border px-1.5 py-0.5 text-[11.5px] font-semibold whitespace-nowrap",
        role.code === "TRANSFERT"
          ? "border-[#c7d2fe] bg-[#eef2ff] text-[#3730a3]"
          : "border-[#bfdccf] bg-[#f0f8f4] text-[#1e6650]",
      )}
    >
      {role.libelle}
    </span>
  );
}

/** « À confirmer » ressort : c'est le travail restant. */
function BadgeCorrespondance({ validee }: { validee: boolean }) {
  return (
    <span
      className={cn(
        "inline-block rounded px-1.5 py-0.5 text-[11px] font-semibold whitespace-nowrap",
        validee ? "bg-[#dcfce7] text-[#166534]" : "border border-[#fcd34d] bg-[#fef3c7] text-[#92400e]",
      )}
    >
      {validee ? "Validée" : "À confirmer"}
    </span>
  );
}

function LigneSrot({ ligne, heritee = false }: { ligne: LigneSrotRef | null; heritee?: boolean }) {
  if (!ligne) return <Absent />;
  return (
    <span className={cn("inline-flex items-baseline gap-2.5", heritee && "text-[#94a3b8]")}>
      <span className={cn("font-semibold", !heritee && "text-[#1e6650]")} style={{ fontFamily: MONO }}>
        {ligne.code}
      </span>
      <span className={cn("text-[12px]", !heritee && "text-[#475569]")}>
        {ligne.libelle}
        {heritee ? <em className="ml-1.5 text-[11px]">héritée</em> : null}
      </span>
    </span>
  );
}

/* -------------------------------------------------------------------------- */
/* Configuration des listes                                                   */
/* -------------------------------------------------------------------------- */

function configurations(options: OptionsReferentielFiscal | undefined) {
  const liste = (choix: ChoixRef[] | undefined, avecCode = false): OptionListe[] =>
    (choix ?? []).map((c) => ({ valeur: c.code, libelle: avecCode ? `${c.code} · ${c.libelle}` : c.libelle }));
  const roles = liste(options?.roles);
  const tables = liste(options?.tables);
  const exercices = liste(options?.exercices);
  const lignesSrot = liste(options?.lignes_srot, true);
  const codesRf = options?.codes_rf ?? [];
  const groupes = options?.groupes ?? [];
  const groupeParCode = new Map(groupes.map((g) => [g.code, g]));
  const rfParCode = new Map(codesRf.map((c) => [c.code, c]));
  const rfSaisissables = codesRf.filter((c) => c.niveau !== "RUBRIQUE");

  const filtreLigneSrot: FiltreConfig = {
    cle: "ligne_srot",
    libelle: "Ligne SROT",
    genre: "liste",
    options: lignesSrot,
    libelleTous: "Toutes les lignes",
  };

  const groupesConfig: ConfigOnglet<"groupes", LigneParRessourceFiscale> = {
    ressource: "groupes",
    titre: "Groupes",
    unite: { singulier: "groupe", pluriel: "groupes" },
    messageVide: "Aucun groupe ne correspond à la recherche.",
    placeholderRecherche: "Code ou libellé…",
    colonnes: [
      { cle: "code", titre: "Code", tri: "code", rendu: (g) => <Mono className="font-semibold">{g.code}</Mono> },
      { cle: "libelle", titre: "Libellé", tri: "libelle", rendu: (g) => <span className="font-medium">{g.libelle}</span> },
      { cle: "role", titre: "Rôle", tri: "role", rendu: (g) => <BadgeRole role={g.role} /> },
      { cle: "table", titre: "Table", tri: "table", aligne: "centre", rendu: (g) => (g.table_nature ? <Mono>{g.table_nature}</Mono> : <Absent />) },
      { cle: "nb_comptes", titre: "Nb comptes", tri: "nb_comptes", aligne: "droite", rendu: (g) => <Mono>{g.nb_comptes}</Mono> },
      { cle: "ordre", titre: "Ordre", tri: "ordre", aligne: "droite", rendu: (g) => <Mono>{g.ordre}</Mono> },
      { cle: "statut", titre: "Statut", tri: "statut", aligne: "centre", rendu: (g) => <BadgeStatut actif={g.actif} /> },
    ],
    filtres: [FILTRE_STATUT],
    champs: [
      {
        cle: "code",
        libelle: "Code",
        genre: "texte",
        requis: true,
        mono: true,
        majuscules: true,
        verrouilleEnModification: true,
        placeholder: "ex. IMPOTS_COURANT",
        aide: "Majuscules, sans espace. Ne se modifie plus après création.",
      },
      { cle: "ordre", libelle: "Ordre", genre: "nombre", aide: "Vide = à la suite." },
      { cle: "libelle", libelle: "Libellé", genre: "texte", requis: true, pleineLargeur: true },
      {
        cle: "role",
        libelle: "Rôle",
        genre: "liste",
        requis: true,
        options: roles,
        aide: "Un transfert prend la nature de la prise en charge de même matricule et même montant.",
      },
      {
        cle: "table_nature",
        libelle: "Table de nature",
        genre: "liste",
        options: tables,
        placeholder: "Aucune",
        aide: "Obligatoire pour une prise en charge.",
      },
      CHAMP_ACTIF,
    ],
    titreFormulaire: { creation: "Nouveau groupe de comptes", modification: "Groupe de comptes" },
    cle: (g) => g.code,
    libelleLigne: (g) => `${g.code} · ${g.libelle}`,
    estActif: (g) => g.actif,
    versFormulaire: (g) => ({
      code: g?.code ?? "",
      libelle: g?.libelle ?? "",
      role: g?.role.code ?? "",
      table_nature: g?.table_nature ?? "",
      ordre: g ? String(g.ordre) : "",
      actif: ouiNon(g?.actif ?? true),
    }),
    desactivation: "suppression",
    messageDesactivation: `Les comptes d'un groupe inactif ne sont plus extraits. ${MESSAGE_TOUTES_PERIODES}`,
    colonnesImport: [
      { cle: "Code", libelle: "Code du groupe", obligatoire: true, exemple: "IMPOTS_COURANT" },
      { cle: "Libellé", libelle: "Libellé du groupe", obligatoire: true, exemple: "RECEVEURS DES IMPOTS (4781-1*)" },
      { cle: "Rôle", libelle: "Transfert ou Prise en charge", obligatoire: true, exemple: "Prise en charge" },
      { cle: "Table", libelle: "52, 53 ou vide", exemple: "52" },
      { cle: "Ordre", libelle: "Ordre d'affichage", exemple: "2" },
      { cle: "Statut", libelle: "Actif / Inactif", exemple: "Actif" },
    ],
    nomFichierImport: "recettes-fiscales-groupes.xlsx",
  };

  const comptesConfig: ConfigOnglet<"comptes", LigneParRessourceFiscale> = {
    ressource: "comptes",
    titre: "Comptes",
    unite: { singulier: "compte", pluriel: "comptes" },
    messageVide: "Aucun compte ne correspond à la recherche.",
    placeholderRecherche: "Compte, libellé ou groupe…",
    colonnes: [
      { cle: "compte", titre: "Compte", tri: "compte", className: "whitespace-nowrap", rendu: (c) => <Mono className="font-semibold">{c.compte}</Mono> },
      {
        cle: "libelle",
        titre: "Libellé",
        tri: "libelle",
        rendu: (c) => (
          <span className="font-medium">
            {c.libelle}
            {c.disponibilite_ordre || c.petroliere_probable ? (
              <span className="mt-0.5 block text-[11px] font-normal text-[#64748b]">
                {[c.disponibilite_ordre ? "Toutes disponibilités" : null, c.petroliere_probable ? "Pétrolière probable" : null]
                  .filter(Boolean)
                  .join(" · ")}
              </span>
            ) : null}
          </span>
        ),
      },
      { cle: "groupe", titre: "Groupe", tri: "groupe", rendu: (c) => <span className="text-[12px] text-[#475569]">{c.groupe.libelle}</span> },
      { cle: "role", titre: "Rôle", tri: "role", rendu: (c) => <BadgeRole role={c.role} /> },
      { cle: "table", titre: "Table", tri: "table", aligne: "centre", rendu: (c) => (c.table_nature ? <Mono>{c.table_nature}</Mono> : <Absent />) },
      { cle: "exercice", titre: "Exercice", tri: "exercice", rendu: (c) => c.exercice.libelle },
      { cle: "controle", titre: "Contrôle / contentieux", tri: "controle", aligne: "centre", rendu: (c) => <OuiNon valeur={c.controle_contentieux} /> },
      { cle: "statut", titre: "Statut", tri: "statut", aligne: "centre", rendu: (c) => <BadgeStatut actif={c.actif} /> },
    ],
    filtres: [
      { cle: "groupe", libelle: "Groupe", genre: "liste", options: liste(groupes), libelleTous: "Tous les groupes" },
      { cle: "role", libelle: "Rôle", genre: "liste", options: roles, libelleTous: "Tous les rôles" },
      { cle: "exercice", libelle: "Exercice", genre: "liste", options: exercices, libelleTous: "Tous" },
      {
        cle: "controle",
        libelle: "Contrôle / contentieux",
        genre: "liste",
        options: [
          { valeur: "oui", libelle: "Oui" },
          { valeur: "non", libelle: "Non" },
        ],
        libelleTous: "Tous",
      },
      FILTRE_STATUT,
    ],
    champs: [
      {
        cle: "compte",
        libelle: "Compte",
        genre: "texte",
        requis: true,
        mono: true,
        verrouilleEnModification: true,
        placeholder: "9999-999",
        aide: "Ne se modifie plus après création.",
      },
      { cle: "ordre", libelle: "Ordre dans le groupe", genre: "nombre", aide: "Vide = à la suite du groupe." },
      {
        cle: "libelle",
        libelle: "Libellé",
        genre: "texte",
        requis: true,
        pleineLargeur: true,
        action: {
          libelle: "Reprendre le libellé Oracle",
          executer: (v) => apiReferentielFiscal.libelleOracle({ compte: v.compte ?? "" }),
        },
      },
      {
        cle: "groupe",
        libelle: "Groupe",
        genre: "liste",
        requis: true,
        options: liste(groupes.filter((g) => g.actif)),
        pleineLargeur: true,
      },
      {
        cle: "role",
        libelle: "Rôle",
        genre: "lecture",
        valeurDepuis: (v) => groupeParCode.get(v.groupe ?? "")?.role.libelle ?? "",
        aide: "Donné par le groupe.",
      },
      {
        cle: "table_nature",
        libelle: "Table de nature",
        genre: "lecture",
        valeurDepuis: (v) => groupeParCode.get(v.groupe ?? "")?.table_nature ?? "",
        aide: "Donnée par le groupe.",
      },
      { cle: "exercice", libelle: "Exercice", genre: "liste", requis: true, options: exercices },
      { cle: "controle_contentieux", libelle: "Contrôle ou contentieux", genre: "booleen" },
      {
        cle: "disponibilite_ordre",
        libelle: "Disponibilité d'ordre",
        genre: "booleen",
        aide: "Oui : pris quelle que soit la disponibilité (précomptes TVA). Non : N et B seulement.",
      },
      { cle: "petroliere_probable", libelle: "Pétrolière probable", genre: "booleen", aide: "Alerte seulement." },
      CHAMP_ACTIF,
    ],
    titreFormulaire: { creation: "Nouveau compte fiscal", modification: "Compte fiscal" },
    cle: (c) => c.compte,
    libelleLigne: (c) => `${c.compte} · ${c.libelle}`,
    estActif: (c) => c.actif,
    versFormulaire: (c) => ({
      compte: c?.compte ?? "",
      libelle: c?.libelle ?? "",
      groupe: c?.groupe.code ?? "",
      exercice: c?.exercice.code ?? "COURANT",
      controle_contentieux: ouiNon(c?.controle_contentieux),
      disponibilite_ordre: ouiNon(c?.disponibilite_ordre),
      petroliere_probable: ouiNon(c?.petroliere_probable),
      ordre: c ? String(c.ordre) : "",
      actif: ouiNon(c?.actif ?? true),
    }),
    desactivation: "suppression",
    messageDesactivation: `Un compte inactif n'est plus extrait. ${MESSAGE_TOUTES_PERIODES}`,
    colonnesImport: [
      { cle: "Compte", libelle: "Format 9999-999", obligatoire: true, exemple: "4781-11" },
      { cle: "Libellé", libelle: "Libellé du compte", obligatoire: true, exemple: "RECETTES A IMPUTER : IMPOTS SANS ROLE" },
      { cle: "Groupe", libelle: "Code du groupe", obligatoire: true, exemple: "IMPOTS_COURANT" },
      { cle: "Exercice", libelle: "Courant, Antérieur ou Indéfini", exemple: "Courant" },
      { cle: "Contrôle contentieux", libelle: "Oui / Non", exemple: "Non" },
      { cle: "Disponibilité ordre", libelle: "Oui / Non", exemple: "Non" },
      { cle: "Pétrolière probable", libelle: "Oui / Non", exemple: "Non" },
      { cle: "Ordre", libelle: "Ordre dans le groupe", exemple: "4" },
      { cle: "Statut", libelle: "Actif / Inactif", exemple: "Actif" },
    ],
    nomFichierImport: "recettes-fiscales-comptes.xlsx",
  };

  const matriceConfig: ConfigOnglet<"matrice", LigneParRessourceFiscale> = {
    ressource: "matrice",
    titre: "Codes RF",
    unite: { singulier: "code RF", pluriel: "codes RF" },
    messageVide: "Aucun code RF ne correspond à la recherche.",
    placeholderRecherche: "Code RF, libellé ou ligne SROT…",
    colonnes: [
      { cle: "code_rf", titre: "Code RF", tri: "ordre", className: "whitespace-nowrap", rendu: (m) => <Mono>{m.code_rf}</Mono> },
      {
        cle: "libelle",
        titre: "Libellé",
        tri: "libelle",
        rendu: (m) => (
          <span
            data-niveau={m.niveau.code}
            className={cn(
              "block",
              m.niveau.code === "RUBRIQUE" && "font-bold text-[#1e6650]",
              m.niveau.code === "SOUS_RUBRIQUE" && "pl-5 font-medium",
              m.niveau.code === "DETAIL" && "pl-10",
            )}
          >
            {m.libelle}
          </span>
        ),
      },
      { cle: "ligne_srot", titre: "Ligne SROT", tri: "ligne_srot", rendu: (m) => <LigneSrot ligne={m.ligne_srot} heritee={m.ligne_srot_heritee} /> },
      { cle: "petroliere", titre: "Pétrolière", aligne: "centre", rendu: (m) => <OuiNon valeur={m.petroliere} /> },
      { cle: "nb_natures", titre: "Nb natures", aligne: "droite", rendu: (m) => (m.nb_natures > 0 ? <Mono>{m.nb_natures}</Mono> : <Absent />) },
      { cle: "correspondance", titre: "Correspondance", tri: "correspondance", aligne: "centre", rendu: (m) => <BadgeCorrespondance validee={m.validee} /> },
    ],
    filtres: [
      { cle: "niveau", libelle: "Niveau", genre: "liste", options: liste(options?.niveaux), libelleTous: "Tous les niveaux" },
      filtreLigneSrot,
      FILTRE_CORRESPONDANCE,
      FILTRE_STATUT,
    ],
    champs: [
      {
        cle: "code_rf",
        libelle: "Code RF",
        genre: "texte",
        requis: true,
        mono: true,
        majuscules: true,
        verrouilleEnModification: true,
        placeholder: "ex. RF139",
        aide: "RF suivi du numéro de ligne de la matrice.",
      },
      { cle: "ordre", libelle: "Ordre", genre: "nombre", aide: "Vide = numéro du code." },
      { cle: "libelle", libelle: "Libellé", genre: "texte", requis: true, pleineLargeur: true },
      { cle: "niveau", libelle: "Niveau", genre: "liste", requis: true, options: liste(options?.niveaux) },
      {
        cle: "parent",
        libelle: "Parent",
        genre: "recherche",
        requis: true,
        visibleSi: (v) => v.niveau === "SOUS_RUBRIQUE" || v.niveau === "DETAIL",
        optionsDepuis: (v) =>
          liste(codesRf.filter((c) => c.niveau === (v.niveau === "DETAIL" ? "SOUS_RUBRIQUE" : "RUBRIQUE") && c.actif), true),
        aide: "Rubrique d'une sous-rubrique, ou sous-rubrique d'un détail.",
      },
      { cle: "petroliere", libelle: "Recette pétrolière", genre: "booleen", aide: "Oui : reportée par la chaîne pétrole, sans ligne SROT ici." },
      {
        cle: "ligne_srot",
        libelle: "Ligne SROT",
        genre: "recherche",
        options: lignesSrot,
        placeholder: "Héritée du parent",
        pleineLargeur: true,
        visibleSi: (v) => v.petroliere !== "oui" && v.niveau !== "RUBRIQUE",
        aide: "Vide pour un détail : ligne de sa sous-rubrique. Obligatoire pour une sous-rubrique.",
      },
      CHAMP_VALIDEE,
      CHAMP_ACTIF,
    ],
    titreFormulaire: { creation: "Nouveau code RF", modification: "Code RF" },
    cle: (m) => m.code_rf,
    libelleLigne: (m) => `${m.code_rf} · ${m.libelle}`,
    estActif: (m) => m.actif,
    versFormulaire: (m) => ({
      code_rf: m?.code_rf ?? "",
      libelle: m?.libelle ?? "",
      niveau: m?.niveau.code ?? "DETAIL",
      parent: m?.parent?.code ?? "",
      ligne_srot: m && !m.ligne_srot_heritee ? (m.ligne_srot?.code ?? "") : "",
      petroliere: ouiNon(m?.petroliere),
      validee: ouiNon(m?.validee),
      ordre: m ? String(m.ordre) : "",
      actif: ouiNon(m?.actif ?? true),
    }),
    versDonnees: (v) => ({
      ...v,
      parent: v.niveau === "RUBRIQUE" ? "" : v.parent,
      ligne_srot: v.petroliere === "oui" || v.niveau === "RUBRIQUE" ? "" : v.ligne_srot,
    }),
    desactivation: "suppression",
    messageDesactivation: `Un code RF inactif n'est plus proposé. ${MESSAGE_TOUTES_PERIODES}`,
    colonnesImport: [
      { cle: "Code RF", libelle: "RF + numéro", obligatoire: true, exemple: "RF2" },
      { cle: "Libellé", libelle: "Libellé", obligatoire: true, exemple: "TVA brute" },
      { cle: "Niveau", libelle: "Rubrique, Sous-rubrique ou Détail", obligatoire: true, exemple: "Sous-rubrique" },
      { cle: "Parent", libelle: "Code RF du parent", exemple: "RF1" },
      { cle: "Ligne SROT", libelle: "Code de la ligne SROT", exemple: "184" },
      { cle: "Pétrolière", libelle: "Oui / Non", exemple: "Non" },
      { cle: "Correspondance", libelle: "Validée / À confirmer", exemple: "Validée" },
      { cle: "Ordre", libelle: "Numéro de la ligne", exemple: "2" },
      { cle: "Statut", libelle: "Actif / Inactif", exemple: "Actif" },
    ],
    nomFichierImport: "recettes-fiscales-matrice.xlsx",
  };

  const naturesConfig: ConfigOnglet<"natures", LigneParRessourceFiscale> = {
    ressource: "natures",
    titre: "Natures",
    unite: { singulier: "nature", pluriel: "natures" },
    messageVide: "Aucune nature ne correspond à la recherche.",
    placeholderRecherche: "Nature (52/81), libellé ou code RF…",
    colonnes: [
      { cle: "table", titre: "Table", tri: "table", aligne: "centre", rendu: (n) => <Mono>{n.table_nature}</Mono> },
      { cle: "nature", titre: "Nature", tri: "nature", aligne: "centre", rendu: (n) => <Mono className="font-semibold">{n.nature}</Mono> },
      { cle: "libelle", titre: "Libellé", tri: "libelle", rendu: (n) => <span className="font-medium">{n.libelle}</span> },
      {
        cle: "code_rf",
        titre: "Code RF",
        tri: "code_rf",
        rendu: (n) =>
          n.code_rf ? (
            <span className="inline-flex items-baseline gap-2.5">
              <Mono>{n.code_rf.code}</Mono>
              <span className="text-[12px] text-[#475569]">{n.code_rf.libelle}</span>
            </span>
          ) : (
            <span className="text-[12px] text-[#64748b]">Ligne directe</span>
          ),
      },
      { cle: "ligne_srot", titre: "Ligne SROT", tri: "ligne_srot", rendu: (n) => <LigneSrot ligne={n.ligne_srot} /> },
      { cle: "petroliere", titre: "Pétrolière", tri: "petroliere", aligne: "centre", rendu: (n) => <OuiNon valeur={n.petroliere} /> },
      { cle: "correspondance", titre: "Correspondance", tri: "correspondance", aligne: "centre", rendu: (n) => <BadgeCorrespondance validee={n.validee} /> },
      { cle: "statut", titre: "Statut", tri: "statut", aligne: "centre", rendu: (n) => <BadgeStatut actif={n.actif} /> },
    ],
    filtres: [
      { cle: "table", libelle: "Table", genre: "liste", options: tables, libelleTous: "52 et 53" },
      { cle: "code_rf", libelle: "Code RF", genre: "liste", options: liste(rfSaisissables, true), libelleTous: "Tous les codes" },
      filtreLigneSrot,
      {
        cle: "petroliere",
        libelle: "Pétrolière",
        genre: "liste",
        options: [
          { valeur: "oui", libelle: "Oui" },
          { valeur: "non", libelle: "Non" },
        ],
        libelleTous: "Toutes",
      },
      FILTRE_CORRESPONDANCE,
      FILTRE_STATUT,
    ],
    champs: [
      { cle: "table_nature", libelle: "Table", genre: "liste", requis: true, options: tables, verrouilleEnModification: true },
      {
        cle: "nature",
        libelle: "Nature",
        genre: "texte",
        requis: true,
        mono: true,
        verrouilleEnModification: true,
        placeholder: "ex. 81",
        aide: "Code Oracle, unique dans sa table.",
      },
      {
        cle: "libelle",
        libelle: "Libellé",
        genre: "texte",
        requis: true,
        pleineLargeur: true,
        action: {
          libelle: "Reprendre le libellé Oracle",
          executer: (v) => apiReferentielFiscal.libelleOracle({ table: v.table_nature ?? "", nature: v.nature ?? "" }),
        },
      },
      {
        cle: "code_rf",
        libelle: "Code RF",
        genre: "recherche",
        options: liste(rfSaisissables.filter((c) => c.actif), true),
        placeholder: "Aucun (ligne SROT directe)",
        pleineLargeur: true,
        auChangement: (code): Record<string, string> => ({ petroliere: ouiNon(rfParCode.get(code)?.petroliere) }),
      },
      {
        cle: "ligne_srot_directe",
        libelle: "Ligne SROT directe",
        genre: "recherche",
        options: lignesSrot,
        pleineLargeur: true,
        visibleSi: (v) => !v.code_rf,
        aide: "Seulement sans code RF.",
      },
      {
        cle: "ligne_srot",
        libelle: "Ligne SROT",
        genre: "lecture",
        pleineLargeur: true,
        visibleSi: (v) => Boolean(v.code_rf),
        valeurDepuis: (v) => {
          const rf = rfParCode.get(v.code_rf ?? "");
          if (rf?.petroliere) return "Reportée par la chaîne pétrole";
          return rf?.ligne_srot ? `${rf.ligne_srot.code} · ${rf.ligne_srot.libelle}` : "";
        },
        aide: "Donnée par le code RF.",
      },
      { cle: "petroliere", libelle: "Recette pétrolière", genre: "booleen" },
      CHAMP_VALIDEE,
      CHAMP_ACTIF,
    ],
    titreFormulaire: { creation: "Nouvelle nature", modification: "Nature" },
    cle: (n) => n.cle,
    libelleLigne: (n) => `${n.table_nature}/${n.nature} · ${n.libelle}`,
    estActif: (n) => n.actif,
    versFormulaire: (n) => ({
      table_nature: n?.table_nature ?? "",
      nature: n?.nature ?? "",
      libelle: n?.libelle ?? "",
      code_rf: n?.code_rf?.code ?? "",
      ligne_srot_directe: n?.ligne_srot_directe ?? "",
      petroliere: ouiNon(n?.petroliere),
      validee: ouiNon(n?.validee),
      actif: ouiNon(n?.actif ?? true),
    }),
    versDonnees: (v) => ({ ...v, ligne_srot_directe: v.code_rf ? "" : v.ligne_srot_directe }),
    classeLigne: (n) => (n.actif && !n.validee ? "[&>td:first-child]:border-l-4 [&>td:first-child]:border-l-[#f59e0b]" : undefined),
    desactivation: "suppression",
    messageDesactivation: `Les opérations d'une nature inactive vont dans les recettes à répartir. ${MESSAGE_TOUTES_PERIODES}`,
    colonnesImport: [
      { cle: "Table", libelle: "52 ou 53", obligatoire: true, exemple: "52" },
      { cle: "Nature", libelle: "Code Oracle", obligatoire: true, exemple: "81" },
      { cle: "Libellé", libelle: "Libellé", obligatoire: true, exemple: "TAXE SUR LA VALEUR AJOUTEE" },
      { cle: "Code RF", libelle: "Code RF (détail ou sous-rubrique)", exemple: "RF2" },
      { cle: "Ligne SROT directe", libelle: "Seulement sans code RF", exemple: "" },
      { cle: "Pétrolière", libelle: "Oui / Non", exemple: "Non" },
      { cle: "Correspondance", libelle: "Validée / À confirmer", exemple: "Validée" },
      { cle: "Statut", libelle: "Actif / Inactif", exemple: "Actif" },
    ],
    nomFichierImport: "recettes-fiscales-natures.xlsx",
  };

  const modesConfig: ConfigOnglet<"modes", LigneParRessourceFiscale> = {
    ressource: "modes",
    titre: "Modes de règlement",
    unite: { singulier: "mode de règlement", pluriel: "modes de règlement" },
    messageVide: "Aucun mode de règlement ne correspond à la recherche.",
    placeholderRecherche: "Code ou libellé…",
    colonnes: [
      { cle: "code", titre: "Code", tri: "code", rendu: (m) => <Mono className="font-semibold">{m.code}</Mono> },
      { cle: "libelle", titre: "Libellé", tri: "libelle", rendu: (m) => <span className="font-medium">{m.libelle}</span> },
      { cle: "mode", titre: "Mode de recouvrement", tri: "mode", rendu: (m) => m.mode_recouvrement.libelle },
      { cle: "transfert", titre: "Prise en charge de transfert", tri: "transfert", aligne: "centre", rendu: (m) => <OuiNon valeur={m.prise_en_charge_transfert} /> },
      { cle: "statut", titre: "Statut", tri: "statut", aligne: "centre", rendu: (m) => <BadgeStatut actif={m.actif} /> },
    ],
    filtres: [FILTRE_STATUT],
    champs: [
      {
        cle: "code",
        libelle: "Code",
        genre: "texte",
        requis: true,
        mono: true,
        verrouilleEnModification: true,
        placeholder: "ex. 299",
        aide: "Mode de règlement Oracle.",
      },
      { cle: "mode_recouvrement", libelle: "Mode de recouvrement", genre: "liste", requis: true, options: liste(options?.modes_recouvrement) },
      { cle: "libelle", libelle: "Libellé", genre: "texte", requis: true, pleineLargeur: true },
      {
        cle: "prise_en_charge_transfert",
        libelle: "Prise en charge de transfert",
        genre: "booleen",
        aide: "Oui : la prise en charge est écartée, seul le transfert est compté.",
      },
      CHAMP_ACTIF,
    ],
    titreFormulaire: { creation: "Nouveau mode de règlement", modification: "Mode de règlement" },
    cle: (m) => m.code,
    libelleLigne: (m) => `${m.code} · ${m.libelle}`,
    estActif: (m) => m.actif,
    versFormulaire: (m) => ({
      code: m?.code ?? "",
      libelle: m?.libelle ?? "",
      mode_recouvrement: m?.mode_recouvrement.code ?? "",
      prise_en_charge_transfert: ouiNon(m?.prise_en_charge_transfert),
      actif: ouiNon(m?.actif ?? true),
    }),
    desactivation: "suppression",
    messageDesactivation: `Un mode inactif n'est plus reconnu par la chaîne. ${MESSAGE_TOUTES_PERIODES}`,
    colonnesImport: [
      { cle: "Code", libelle: "Mode de règlement Oracle", obligatoire: true, exemple: "299" },
      { cle: "Libellé", libelle: "Libellé", obligatoire: true, exemple: "Règlement E-tax" },
      { cle: "Mode de recouvrement", libelle: "e-Tax, SWIFT, Numéraire ou Bancaire", obligatoire: true, exemple: "e-Tax" },
      { cle: "Prise en charge de transfert", libelle: "Oui / Non", exemple: "Oui" },
      { cle: "Statut", libelle: "Actif / Inactif", exemple: "Actif" },
    ],
    nomFichierImport: "recettes-fiscales-modes.xlsx",
  };

  return { groupes: groupesConfig, comptes: comptesConfig, matrice: matriceConfig, natures: naturesConfig, modes: modesConfig };
}

/* -------------------------------------------------------------------------- */
/* Page                                                                       */
/* -------------------------------------------------------------------------- */

/**
 * Configuration › Référentiels › Recettes fiscales : ce qui sert à classer une opération des impôts.
 * Compte → groupe (rôle, table) ; table × nature → code RF → ligne SROT.
 */
export default function ReferentielFiscal() {
  const { hasAnyRole } = useAuth();
  const peutModifier = hasAnyRole(["CHEF_SOF"]);
  const [parametres, setParametres] = useSearchParams();
  const onglet: Onglet = ONGLETS.find((o) => o.id === parametres.get("onglet"))?.id ?? "groupes";
  const [demandes, setDemandes] = useState({ creation: 0, import: 0 });
  const [selectionExport, setSelectionExport] = useState<RessourceFiscale[] | null>(null);
  const [exportEnCours, setExportEnCours] = useState(false);
  /** Nombre de lignes de la liste affichée, montré dans l'onglet actif. */
  const [compteur, setCompteur] = useState<TotalListe<RessourceFiscale> | null>(null);

  // Évite de rejouer une demande au montage d'un autre onglet.
  useEffect(() => setDemandes({ creation: 0, import: 0 }), [onglet]);
  const demander = (action: keyof typeof demandes) => setDemandes((d) => ({ ...d, [action]: Date.now() }));

  const options = useQuery({
    queryKey: clesReferentielFiscal.options(),
    queryFn: ({ signal }) => apiReferentielFiscal.options(signal),
  });
  const configs = useMemo(() => configurations(options.data), [options.data]);

  const changerOnglet = (id: Onglet) => {
    if (id === onglet) return;
    const suivant = parametresSansListe(parametres, FILTRES_URL);
    suivant.set("onglet", id);
    setParametres(suivant);
  };

  const tableau = {
    api: API_FISCAL,
    peutModifier,
    masquerActionsGlobales: true,
    demandeCreation: demandes.creation,
    demandeImport: demandes.import,
  };

  const exporterSelection = async (choisis: RessourceFiscale[]) => {
    if (choisis.length === 0) return;
    setExportEnCours(true);
    setSelectionExport(null);
    try {
      const XLSX = await import("xlsx");
      const classeur = XLSX.utils.book_new();
      for (const f of FEUILLES_EXPORT.filter((o) => choisis.includes(o.id))) {
        const blob = await apiReferentielFiscal.exporter(f.id, { statut: "tous" });
        const source = XLSX.read(await blob.arrayBuffer(), { type: "array" });
        const premiere = source.SheetNames[0];
        if (!premiere || !source.Sheets[premiere]) continue;
        XLSX.utils.book_append_sheet(classeur, source.Sheets[premiere], f.feuille.slice(0, 31));
      }
      if (classeur.SheetNames.length === 0) {
        toast.error("Aucune feuille à exporter.");
        return;
      }
      const out = XLSX.write(classeur, { type: "array", bookType: "xlsx" }) as ArrayBuffer;
      telechargerBlob(
        new Blob([out], { type: "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" }),
        "recettes-fiscales.xlsx",
      );
      toast.success(
        choisis.length === 1
          ? `Export « ${FEUILLES_EXPORT.find((o) => o.id === choisis[0])?.feuille} » téléchargé.`
          : `Export de ${choisis.length} feuilles téléchargé.`,
      );
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Export impossible.");
    } finally {
      setExportEnCours(false);
    }
  };

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        title="Recettes fiscales"
        description="Recettes des impôts, hors pétrole et douanes. Compte → groupe (rôle, table) ; table et nature → code RF → ligne SROT."
        actions={
          <>
            <button
              type="button"
              className={BOUTON_HEADER}
              disabled={exportEnCours}
              onClick={() => setSelectionExport(FEUILLES_EXPORT.map((o) => o.id))}
            >
              <Download size={16} />
              Exporter
            </button>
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
          <div className="flex flex-wrap gap-1.5 rounded-lg border border-[#e2e8f0] bg-white p-1.5" role="tablist" aria-label="Recettes fiscales">
            {ONGLETS.map((o) => (
              <button
                key={o.id}
                type="button"
                role="tab"
                aria-selected={o.id === onglet}
                onClick={() => changerOnglet(o.id)}
                className={cn(
                  "h-[34px] rounded-md px-3.5 text-[13px] font-semibold transition-colors",
                  o.id === onglet ? "bg-[#1e6650] text-white" : "text-[#334155] hover:bg-[#e3f1ea] hover:text-[#1e6650]",
                )}
              >
                {o.libelle}
                {/* Identification compte ses modes de règlement (l'onglet porte aussi les paramètres). */}
                {o.id === onglet ? (
                  <CompteurOnglet<RessourceFiscale> ressource={o.id === "identification" ? "modes" : o.id} compteur={compteur} />
                ) : null}
              </button>
            ))}
          </div>
        }
      />
      <div role="tabpanel" className="flex flex-col gap-[18px]">
        {onglet === "groupes" ? <TableReferentielPagine key="groupes" config={configs.groupes} {...tableau} onTotal={setCompteur} /> : null}
        {onglet === "comptes" ? <TableReferentielPagine key="comptes" config={configs.comptes} {...tableau} onTotal={setCompteur} /> : null}
        {onglet === "matrice" ? <TableReferentielPagine key="matrice" config={configs.matrice} {...tableau} onTotal={setCompteur} /> : null}
        {onglet === "natures" ? <TableReferentielPagine key="natures" config={configs.natures} {...tableau} onTotal={setCompteur} /> : null}
        {onglet === "identification" ? (
          <>
            <TableReferentielPagine key="modes" config={configs.modes} {...tableau} onTotal={setCompteur} />
            <ParametresChaine options={options.data} peutModifier={peutModifier} />
          </>
        ) : null}
      </div>

      <DialogExportFiscal
        ouvert={selectionExport !== null}
        selection={selectionExport ?? []}
        onChange={setSelectionExport}
        onFermer={() => setSelectionExport(null)}
        enCours={exportEnCours}
        onConfirmer={() => {
          if (selectionExport) void exporterSelection(selectionExport);
        }}
      />
    </div>
  );
}

function telechargerBlob(blob: Blob, nom: string) {
  const url = URL.createObjectURL(blob);
  const a = document.createElement("a");
  a.href = url;
  a.download = nom;
  a.click();
  URL.revokeObjectURL(url);
}

/* -------------------------------------------------------------------------- */
/* Export                                                                     */
/* -------------------------------------------------------------------------- */

/** En-têtes et valeurs du fichier exporté (mêmes colonnes que l'import). */
function cellulesApercuExport(
  ressource: RessourceFiscale,
  ligne: LigneParRessourceFiscale[RessourceFiscale],
): Record<string, string> {
  const oui = (v: boolean) => (v ? "Oui" : "Non");
  const statut = (v: boolean) => (v ? "Actif" : "Inactif");
  switch (ressource) {
    case "groupes": {
      const g = ligne as GroupeFiscalRef;
      return {
        Code: g.code,
        Libellé: g.libelle,
        Rôle: g.role.libelle,
        Table: g.table_nature ?? "",
        Ordre: String(g.ordre),
        Statut: statut(g.actif),
      };
    }
    case "comptes": {
      const c = ligne as CompteFiscalRef;
      return {
        Compte: c.compte,
        Libellé: c.libelle,
        Groupe: c.groupe.code,
        Exercice: c.exercice.libelle,
        "Contrôle contentieux": oui(c.controle_contentieux),
        "Disponibilité ordre": oui(c.disponibilite_ordre),
        "Pétrolière probable": oui(c.petroliere_probable),
        Ordre: String(c.ordre),
        Statut: statut(c.actif),
      };
    }
    case "matrice": {
      const m = ligne as CodeRfRef;
      return {
        "Code RF": m.code_rf,
        Libellé: m.libelle,
        Niveau: m.niveau.libelle,
        Parent: m.parent?.code ?? "",
        "Ligne SROT": m.ligne_srot_heritee ? "" : (m.ligne_srot?.code ?? ""),
        Pétrolière: oui(m.petroliere),
        Correspondance: m.validee ? "Validée" : "À confirmer",
        Ordre: String(m.ordre),
        Statut: statut(m.actif),
      };
    }
    case "natures": {
      const n = ligne as NatureFiscaleRef;
      return {
        Table: n.table_nature,
        Nature: n.nature,
        Libellé: n.libelle,
        "Code RF": n.code_rf?.code ?? "",
        "Ligne SROT directe": n.ligne_srot_directe ?? "",
        Pétrolière: oui(n.petroliere),
        Correspondance: n.validee ? "Validée" : "À confirmer",
        Statut: statut(n.actif),
      };
    }
    case "modes": {
      const m = ligne as ModeReglementFiscalRef;
      return {
        Code: m.code,
        Libellé: m.libelle,
        "Mode de recouvrement": m.mode_recouvrement.libelle,
        "Prise en charge de transfert": oui(m.prise_en_charge_transfert),
        Statut: statut(m.actif),
      };
    }
  }
}

function DialogExportFiscal({
  ouvert,
  selection,
  onChange,
  onFermer,
  enCours,
  onConfirmer,
}: {
  ouvert: boolean;
  selection: RessourceFiscale[];
  onChange: (s: RessourceFiscale[] | null) => void;
  onFermer: () => void;
  enCours: boolean;
  onConfirmer: () => void;
}) {
  const tous = FEUILLES_EXPORT.map((o) => o.id);
  const toutCoche = selection.length === tous.length;
  const feuillesChoisies = useMemo(() => FEUILLES_EXPORT.filter((o) => selection.includes(o.id)), [selection]);
  const [feuilleActive, setFeuilleActive] = useState<RessourceFiscale | null>(null);

  useEffect(() => {
    if (!ouvert || feuillesChoisies.length === 0) {
      setFeuilleActive(null);
      return;
    }
    setFeuilleActive((actuelle) => (actuelle && selection.includes(actuelle) ? actuelle : feuillesChoisies[0]!.id));
  }, [ouvert, selection, feuillesChoisies]);

  const basculer = (id: RessourceFiscale) =>
    onChange(selection.includes(id) ? selection.filter((r) => r !== id) : [...selection, id]);

  const feuilleCourante = feuillesChoisies.find((o) => o.id === feuilleActive) ?? feuillesChoisies[0];
  const ressourceApercu = feuilleCourante?.id;

  const apercuExport = useQuery({
    queryKey: [...clesReferentielFiscal.liste(ressourceApercu ?? "groupes", { statut: "tous" }), "apercu-export", 4],
    queryFn: ({ signal }) =>
      apiReferentielFiscal.lister(ressourceApercu!, { statut: "tous", page: 1, par_page: 4 }, signal),
    enabled: ouvert && ressourceApercu !== undefined,
  });

  const lignesApercu = useMemo(() => {
    if (!ressourceApercu) return [];
    return (apercuExport.data?.items ?? []).slice(0, 4).map((l) => cellulesApercuExport(ressourceApercu, l));
  }, [ressourceApercu, apercuExport.data?.items]);
  const colonnes = lignesApercu[0] ? Object.keys(lignesApercu[0]) : [];
  const lignes: Array<Record<string, string>> = [...lignesApercu];
  while (lignes.length < 4) lignes.push({});

  return (
    <Dialog open={ouvert} onOpenChange={(o) => (!o ? onFermer() : undefined)}>
      <DialogContent className="flex max-h-[calc(100dvh-2rem)] w-auto min-w-[min(560px,calc(100vw-2rem))] max-w-[calc(100vw-2rem)] flex-col gap-0 overflow-hidden p-0 sm:max-w-[calc(100vw-2rem)]">
        <DialogHeader className="shrink-0 gap-1 space-y-0 border-b border-[#e2e8f0] px-5 py-4 text-left">
          <DialogTitle>Exporter · Recettes fiscales</DialogTitle>
          <DialogDescription className="text-[12.5px]">
            Un seul fichier Excel : une feuille par case cochée. Aperçu des 4 premières lignes.
          </DialogDescription>
        </DialogHeader>

        <div className="min-h-0 flex-1 space-y-3 overflow-y-auto px-5 py-4">
          <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
            <label className="flex cursor-pointer items-center gap-2 text-[13px] font-semibold text-[#0f172a]">
              <input
                type="checkbox"
                className="size-3.5 accent-[#1e6650]"
                checked={toutCoche}
                onChange={() => onChange(toutCoche ? [] : [...tous])}
              />
              Tout sélectionner
            </label>
            {FEUILLES_EXPORT.map((o) => (
              <label key={o.id} className="flex cursor-pointer items-center gap-1.5 text-[13px] text-[#334155]">
                <input
                  type="checkbox"
                  className="size-3.5 accent-[#1e6650]"
                  checked={selection.includes(o.id)}
                  onChange={() => basculer(o.id)}
                />
                {o.libelle}
              </label>
            ))}
          </div>

          {feuilleCourante ? (
            <div className="overflow-hidden rounded border border-[#b0b0b0] bg-white">
              <div className="flex items-center gap-2 border-b border-[#d0d0d0] bg-[#f2f2f2] px-3 py-1.5">
                <FileSpreadsheet className="size-3.5 shrink-0 text-[#64748b]" strokeWidth={1.6} />
                <span className="text-[12px] text-[#475569]">recettes-fiscales.xlsx</span>
                <span className="text-[11px] text-[#94a3b8]">
                  · ligne 1 = en-têtes · lignes 2–5 = 4 premiers éléments
                </span>
              </div>

              {apercuExport.isPending ? (
                <p className="m-0 px-3 py-6 text-center text-[13px] text-[#94a3b8]">Chargement de l'aperçu…</p>
              ) : colonnes.length === 0 ? (
                <p className="m-0 px-3 py-6 text-center text-[13px] text-[#94a3b8]">Aucun élément dans cette liste.</p>
              ) : (
                <div className="overflow-x-auto bg-white">
                  <table className="w-max min-w-full border-collapse text-left font-[Calibri,Arial,Helvetica,sans-serif] text-[12px]">
                    <thead>
                      <tr className="bg-[#f3f3f3]">
                        <th className="sticky left-0 z-[1] w-9 border border-[#d4d4d4] bg-[#f3f3f3] px-1 py-0.5 text-center text-[10px] font-normal text-[#757575]" />
                        {colonnes.map((c, i) => (
                          <th
                            key={`lettre-${c}`}
                            className="min-w-[96px] border border-[#d4d4d4] px-2 py-0.5 text-center text-[10px] font-normal text-[#757575]"
                          >
                            {String.fromCharCode(65 + i)}
                          </th>
                        ))}
                      </tr>
                      <tr className="bg-[#f3f3f3]">
                        <th className="sticky left-0 z-[1] border border-[#d4d4d4] bg-[#f3f3f3] px-1 py-1 text-center text-[10px] font-normal text-[#757575]">
                          1
                        </th>
                        {colonnes.map((c) => (
                          <th
                            key={`entete-${c}`}
                            className="border border-[#d4d4d4] bg-[#f3f3f3] px-2 py-1 text-[12px] font-semibold text-[#0f172a]"
                          >
                            {c}
                          </th>
                        ))}
                      </tr>
                    </thead>
                    <tbody>
                      {lignes.map((ligne, i) => (
                        <tr key={`ligne-${i + 2}`}>
                          <td className="sticky left-0 z-[1] border border-[#d4d4d4] bg-[#f3f3f3] px-1 py-1 text-center text-[10px] text-[#757575]">
                            {i + 2}
                          </td>
                          {colonnes.map((c) => (
                            <td
                              key={`cell-${i}-${c}`}
                              className="border border-[#d4d4d4] bg-white px-2 py-1 text-[12px] text-[#0f172a]"
                            >
                              {ligne[c] || <span className="text-[#cbd5e1]">&nbsp;</span>}
                            </td>
                          ))}
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}

              <div className="flex items-end gap-0 overflow-x-auto border-t border-[#d0d0d0] bg-[#f2f2f2] px-1 pt-1">
                {feuillesChoisies.map((o) => {
                  const active = o.id === feuilleCourante.id;
                  return (
                    <button
                      key={o.id}
                      type="button"
                      onClick={() => setFeuilleActive(o.id)}
                      className={cn(
                        "relative -mb-px max-w-[160px] truncate rounded-t-sm border px-3 py-1 text-[12px]",
                        active
                          ? "z-[1] border-[#b0b0b0] border-b-white bg-white font-semibold text-[#0f172a]"
                          : "border-transparent bg-[#e8e8e8] text-[#475569] hover:bg-[#eeeeee]",
                      )}
                      title={o.feuille}
                    >
                      {o.feuille}
                    </button>
                  );
                })}
              </div>
            </div>
          ) : (
            <p className="m-0 rounded border border-dashed border-[#d4d4d4] px-3 py-6 text-center text-[13px] text-[#94a3b8]">
              Cochez au moins une feuille pour prévisualiser le format.
            </p>
          )}
        </div>

        <DialogFooter className="shrink-0 gap-2 rounded-none border-t border-[#e2e8f0] bg-transparent px-5 py-3.5 sm:justify-end">
          <button type="button" className={BOUTON_HEADER} onClick={onFermer} disabled={enCours}>
            Annuler
          </button>
          <button
            type="button"
            disabled={enCours || selection.length === 0}
            onClick={onConfirmer}
            className={BOUTON_VERT}
            style={{ background: SOF_VERT, border: `1px solid ${SOF_VERT}` }}
          >
            Exporter
          </button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

/* -------------------------------------------------------------------------- */
/* Paramètres de la chaîne                                                    */
/* -------------------------------------------------------------------------- */

function ParametresChaine({ options, peutModifier }: { options: OptionsReferentielFiscal | undefined; peutModifier: boolean }) {
  const queryClient = useQueryClient();
  const requete = useQuery({
    queryKey: clesReferentielFiscal.parametres(),
    queryFn: ({ signal }) => apiReferentielFiscal.parametres(signal),
  });
  const [modifications, setModifications] = useState<Partial<ParametresFiscaux>>({});
  const [erreurs, setErreurs] = useState<Record<string, string>>({});

  const enregistrer = useMutation({
    mutationFn: () => apiReferentielFiscal.enregistrerParametres(modifications),
    onSuccess: async () => {
      toast.success("Paramètres enregistrés.");
      setModifications({});
      setErreurs({});
      await queryClient.invalidateQueries({ queryKey: clesReferentielFiscal.parametres() });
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
  const changer = (m: Partial<ParametresFiscaux>) => setModifications((a) => ({ ...a, ...m }));
  const classeChamp =
    "h-[34px] w-full rounded-md border border-[#cbd5e1] bg-white px-2.5 text-[13px] text-[#0f172a] outline-none focus:border-[#2a7f62] disabled:bg-[#f8fafc] disabled:text-[#64748b]";

  const choix = (cle: keyof ParametresFiscaux, libelle: string, aide: string, liste: ChoixRef[], avecCode: boolean) => (
    <Parametre cle={cle} libelle={libelle} aide={aide} erreur={erreurs[cle]}>
      <select id={`parametre-${cle}`} className={classeChamp} disabled={!peutModifier} value={String(valeurs[cle])} onChange={(e) => changer({ [cle]: e.target.value })}>
        {liste.some((c) => c.code === valeurs[cle]) ? null : <option value={String(valeurs[cle])}>{String(valeurs[cle])}</option>}
        {liste.map((c) => (
          <option key={c.code} value={c.code}>
            {avecCode ? `${c.code} · ${c.libelle}` : c.libelle}
          </option>
        ))}
      </select>
    </Parametre>
  );
  const codesRf = (options?.codes_rf ?? []).filter((c) => c.actif);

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
        <Parametre
          cle="prefixe_poste_receveur"
          libelle="Postes des receveurs des impôts"
          aide="Début du code de poste. Sert à reconnaître la prise en charge d'un transfert."
          erreur={erreurs.prefixe_poste_receveur}
        >
          <input
            id="parametre-prefixe_poste_receveur"
            className={classeChamp}
            style={{ fontFamily: MONO }}
            disabled={!peutModifier}
            value={valeurs.prefixe_poste_receveur}
            onChange={(e) => changer({ prefixe_poste_receveur: e.target.value })}
          />
        </Parametre>
        <Parametre
          cle="exclure_controles_contentieux"
          libelle="Exclure les contrôles et contentieux"
          aide="Non : ils sont retenus, avec une marque."
          erreur={erreurs.exclure_controles_contentieux}
        >
          <label className="flex h-[34px] items-center gap-2 text-[13px] text-[#334155]">
            <input
              id="parametre-exclure_controles_contentieux"
              type="checkbox"
              className="size-4 accent-[#1e6650]"
              disabled={!peutModifier}
              checked={valeurs.exclure_controles_contentieux}
              onChange={(e) => changer({ exclure_controles_contentieux: e.target.checked })}
            />
            {valeurs.exclure_controles_contentieux ? "Oui" : "Non"}
          </label>
        </Parametre>
        {choix("source_ligne_a_repartir", "Source des recettes à répartir", "Montant reporté sur la ligne SROT « recettes à répartir ».", options?.sources_a_repartir ?? [], false)}
        {choix("ligne_srot_a_repartir", "Ligne SROT des recettes à répartir", "Ligne de la Nomenclature SROT recettes.", options?.lignes_srot ?? [], true)}
        {choix("code_rf_a_repartir", "Code RF des recettes à répartir", "Opération sans nature, ou de nature inconnue.", codesRf, true)}
        {choix("code_rf_disponibilite_ordre", "Code RF des comptes « disponibilité d'ordre »", "Précomptes TVA du Trésor (1812-211).", codesRf, true)}
      </div>
      {peutModifier ? (
        <div className="flex justify-end gap-2 border-t border-[#e2e8f0] px-4 py-3">
          <button
            type="button"
            className={BOUTON_HEADER}
            disabled={Object.keys(modifications).length === 0 || enregistrer.isPending}
            onClick={() => {
              setModifications({});
              setErreurs({});
            }}
          >
            Annuler
          </button>
          <button
            type="submit"
            className={BOUTON_VERT}
            style={{ background: SOF_VERT }}
            disabled={Object.keys(modifications).length === 0 || enregistrer.isPending}
          >
            {enregistrer.isPending ? "Enregistrement…" : "Enregistrer les paramètres"}
          </button>
        </div>
      ) : null}
    </form>
  );
}

function Parametre({ cle, libelle, aide, erreur, children }: { cle: string; libelle: string; aide: string; erreur?: string; children: ReactNode }) {
  return (
    <div className="flex flex-col gap-1">
      <label htmlFor={`parametre-${cle}`} className="text-[12px] font-semibold text-[#334155]">
        {libelle}
      </label>
      {children}
      {erreur ? (
        <p className="m-0 text-[12px] text-[#b91c1c]" role="alert">
          {erreur}
        </p>
      ) : (
        <p className="m-0 text-[11.5px] text-[#64748b]">{aide}</p>
      )}
    </div>
  );
}
