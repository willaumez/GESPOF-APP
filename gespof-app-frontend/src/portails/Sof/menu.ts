import {
  Archive,
  ArrowUpRight,
  Ban,
  Banknote,
  BarChart3,
  BookOpen,
  Building2,
  Calendar,
  CalendarClock,
  ClipboardCheck,
  ClipboardList,
  Coins,
  Database,
  DoorOpen,
  Equal,
  FileBarChart,
  FileCheck,
  FileOutput,
  FileSpreadsheet,
  FileText,
  Filter,
  FolderInput,
  Fuel,
  Gauge,
  GitCompare,
  Handshake,
  HardDrive,
  Hash,
  HeartPulse,
  History,
  Landmark,
  Layers,
  LayoutDashboard,
  LayoutList,
  LineChart,
  ListTree,
  MapPin,
  Newspaper,
  PenLine,
  Percent,
  Receipt,
  Route,
  Scale,
  ScrollText,
  Send,
  Settings,
  Share2,
  Shield,
  Ship,
  Syringe,
  Table2,
  TableProperties,
  Timer,
  TrendingDown,
  TrendingUp,
  User,
  UserCog,
  UserRound,
  Users,
  Wallet,
  WalletCards,
  Waypoints,
} from "lucide-react";
import type { LucideIcon } from "lucide-react";
import type { MenuNavItem, MenuPortal } from "@/shared/types/menu.interface";

const leaf = (
  id: string,
  label: string,
  path: string,
  icon: LucideIcon,
  extra: Partial<MenuNavItem> = {},
): MenuNavItem => ({
  id,
  label,
  path,
  icon,
  ...extra,
});

const group = (
  id: string,
  label: string,
  path: string,
  icon: LucideIcon,
  children: MenuNavItem[],
  extra: Partial<MenuNavItem> = {},
): MenuNavItem => ({
  id,
  label,
  path,
  icon,
  children,
  ...extra,
});

/**
 * Ordre du « Cycle mensuel » = processus de l'annexe 5.1 des Procédures SOF :
 * données → rapprochement des recettes → SROT → exécution des dépenses
 * → analyse des RAP → tableau de bord → fiche SROT → impression et transmission.
 *
 * Menu SOF — libellés et arborescence alignés sur
 * `GESPOF SOF v2.dc.html` / `sof-data.js`
 * (Cycle mensuel · Configuration · Administration).
 */
export const MENU_SOF: MenuPortal = {
  id: "sof",
  title: "SOF",
  subtitle: "Service des Opérations Financières",
  description: "Saisie des données, règlements, compensation, SROT.",
  icon: FileText,
  logo: "/SOF-logo.png",
  sidebarBrandTitle: "GESPOF · SOF",
  sidebarBrandSubtitle: "Service des Opérations Financières",
  sidebarFooterCaption: "DOMF · DGCPT",
  path: "/sof",
  badge: null,
  ctaLabel: "Accéder au SOF",
  roles: ["AGENT_SOF"],
  theme: {
    topColor: "#2a7f62",
    bgColor: "#f0f7f4",
    iconBg: "#e3f1ea",
    iconColor: "#1e6650",
    ctaColor: "#2a7f62",
    hoverColor: "#1e6650",
    sidebarBg: "#1e6650",
    borderColor: "#bfdccf",
    textColor: "#1e6650",
  },
  largeurMenu: 288,
  sections: [
    {
      id: "sof-cycle-mensuel",
      label: "Cycle mensuel",
      items: [
        {
          id: "sof-accueil",
          label: "Période en cours",
          path: "/sof",
          icon: LayoutDashboard,
        },
        group(
          "sof-imports",
          "Imports",
          "/sof/imports",
          FolderInput,
          [
            leaf(
              "sof-imports-extractions",
              "Extractions et dépôts",
              "/sof/imports/extractions",
              Database,
              { accesDoubleClic: true },
            ),
          ],
          { accesDoubleClic: true },
        ),
        group("sof-recettes", "Recettes", "/sof/recettes", Landmark, [
          group("sof-rec-petrole", "Pétrolières", "/sof/recettes/petrolieres", Fuel, [
            // Réunit Récapitulatif BEAC, Qualification des transferts et Consolidation par type.
            leaf(
              "sof-pet-traitement",
              "Traitement du mois",
              "/sof/recettes/petrolieres/traitement",
              Layers,
            ),
            // À la place de « Détail par société » : RD Model › Pétrole et contrôle OP BEAC.
            leaf(
              "sof-pet-rd-model",
              "RD Model et contrôle OP BEAC",
              "/sof/recettes/petrolieres/rd-model",
              Table2,
            ),
            leaf(
              "sof-pet-rapprochement",
              "Rapprochement SRP/DRAP",
              "/sof/recettes/petrolieres/rapprochement",
              GitCompare,
            ),
          ]),
          group("sof-rec-douanes", "Douanières", "/sof/recettes/douanieres", Ship, [
            // Réunit l'extraction, les corrections et le report SROT (comptes du référentiel « Recettes douanes »).
            leaf(
              "sof-dou-traitement",
              "Traitement du mois",
              "/sof/recettes/douanieres/traitement",
              Layers,
            ),
            // À la place de « Vue annuelle » : RD Model › Douanes et vue annuelle.
            leaf(
              "sof-dou-rd-model",
              "RD Model et vue annuelle",
              "/sof/recettes/douanieres/rd-model",
              Table2,
            ),
            // À la place de « Rapprochement du mois ».
            leaf(
              "sof-dou-rapprochement",
              "Rapprochement SRD/DRHP",
              "/sof/recettes/douanieres/rapprochement",
              GitCompare,
            ),
          ]),
          group("sof-rec-fiscales", "Fiscales (DGI)", "/sof/recettes/fiscales", Receipt, [
            leaf(
              "sof-fis-traitement",
              "Traitement du mois",
              "/sof/recettes/fiscales/traitement",
              Layers,
            ),
            leaf(
              "sof-fis-impots",
              "Feuille Impôts et SROT",
              "/sof/recettes/fiscales/impots",
              Table2,
            ),
            leaf(
              "sof-fis-rapprochement",
              "Rapprochement DGI",
              "/sof/recettes/fiscales/rapprochement",
              GitCompare,
            ),
          ]),
          group("sof-rec-tva", "TVA", "/sof/recettes/tva", Percent, [
            leaf(
              "sof-tva-traitement",
              "Traitement du mois",
              "/sof/recettes/tva/traitement",
              Layers,
            ),
            leaf(
              "sof-tva-remboursements",
              "Remboursements et SROT",
              "/sof/recettes/tva/remboursements",
              Table2,
            ),
            leaf(
              "sof-tva-tofe",
              "RAP et synthèse TOFE",
              "/sof/recettes/tva/tofe",
              Timer,
            ),
          ]),
          group("sof-rec-correspondants", "Correspondants", "/sof/recettes/correspondants", Users, [
            leaf(
              "sof-cor-traitement",
              "Traitement du mois",
              "/sof/recettes/correspondants/traitement",
              Layers,
            ),
            leaf(
              "sof-cor-srot",
              "Correspondants et SROT",
              "/sof/recettes/correspondants/srot",
              Table2,
            ),
            leaf(
              "sof-cor-controle-dsi",
              "Contrôle fichier DSI",
              "/sof/recettes/correspondants/controle-dsi",
              GitCompare,
            ),
          ]),
          // Bloc « Emprunts » de la SROT (lignes 83 à 89) : états des services et opérations saisies.
          group("sof-rec-aae", "Appuis, avances et emprunts", "/sof/recettes/appuis-avances-emprunts", Banknote, [
            leaf(
              "sof-aae-traitement",
              "Traitement du mois",
              "/sof/recettes/appuis-avances-emprunts/traitement",
              Layers,
            ),
            leaf(
              "sof-aae-srot",
              "Emprunts et SROT",
              "/sof/recettes/appuis-avances-emprunts/srot",
              Table2,
            ),
            leaf(
              "sof-aae-controles",
              "Contrôles",
              "/sof/recettes/appuis-avances-emprunts/controles",
              ClipboardCheck,
            ),
          ]),
          // Recettes affectées (annexe SROT, G : « Pensions », « Retenues assurance maladie »).
          group("sof-rec-retenues", "Retenues pension et CNAMGS", "/sof/recettes/retenues", HeartPulse, [
            leaf(
              "sof-ret-traitement",
              "Traitement du mois",
              "/sof/recettes/retenues/traitement",
              Layers,
            ),
            leaf(
              "sof-ret-srot",
              "Retenues et SROT",
              "/sof/recettes/retenues/srot",
              Table2,
            ),
            leaf(
              "sof-ret-controles",
              "Contrôles",
              "/sof/recettes/retenues/controles",
              ClipboardCheck,
            ),
          ]),
        ]),
        group("sof-depenses", "Dépenses", "/sof/depenses", Wallet, [
          group("sof-dep-ordonnances", "Règlements sur ordonnances", "/sof/depenses/reglements", FileCheck, [
            leaf(
              "sof-reg-traitement",
              "Traitement du mois",
              "/sof/depenses/reglements/traitement",
              Layers,
            ),
            leaf(
              "sof-reg-srot",
              "Règlements et SROT",
              "/sof/depenses/reglements/srot",
              Table2,
            ),
            leaf(
              "sof-reg-controles",
              "Contrôles",
              "/sof/depenses/reglements/controles",
              ClipboardCheck,
            ),
          ]),
          group("sof-dep-cdel", "Crédits délégués", "/sof/depenses/credits-delegues", Share2, [
            leaf(
              "sof-cdel-traitement",
              "Traitement du mois",
              "/sof/depenses/credits-delegues/traitement",
              Layers,
            ),
            leaf(
              "sof-cdel-srot",
              "Crédits délégués et SROT",
              "/sof/depenses/credits-delegues/srot",
              Table2,
            ),
            leaf(
              "sof-cdel-controles",
              "Contrôles",
              "/sof/depenses/credits-delegues/controles",
              ClipboardCheck,
            ),
          ]),
          group("sof-dep-avances", "Avances au budget", "/sof/depenses/avances", ArrowUpRight, [
            leaf(
              "sof-avances-traitement",
              "Traitement du mois",
              "/sof/depenses/avances/traitement",
              Layers,
            ),
            leaf(
              "sof-avances-srot",
              "Avances et SROT",
              "/sof/depenses/avances/srot",
              Table2,
            ),
            leaf(
              "sof-avances-controles",
              "Contrôles",
              "/sof/depenses/avances/controles",
              ClipboardCheck,
            ),
          ]),
          leaf(
            "sof-dep-correspondants",
            "Correspondants",
            "/sof/depenses/correspondants",
            Users,
          ),
          group(
            "sof-dep-manuelles",
            "Dépenses manuelles",
            "/sof/depenses/manuelles",
            PenLine,
            [
              leaf(
                "sof-man-dette",
                "Dette publique",
                "/sof/depenses/manuelles/dette",
                Landmark,
              ),
              leaf(
                "sof-man-titres",
                "BTA / OTA",
                "/sof/depenses/manuelles/titres",
                ScrollText,
              ),
              leaf(
                "sof-man-facilites",
                "Facilités",
                "/sof/depenses/manuelles/facilites",
                Handshake,
              ),
              leaf(
                "sof-man-agios",
                "Agios et frais bancaires",
                "/sof/depenses/manuelles/agios",
                Building2,
              ),
              leaf(
                "sof-man-covid",
                "Fonds COVID-19",
                "/sof/depenses/manuelles/covid",
                Syringe,
              ),
              leaf(
                "sof-man-personnel",
                "Solde, MONP et pensions",
                "/sof/depenses/manuelles/personnel",
                UserRound,
              ),
              leaf(
                "sof-man-imputations",
                "Récapitulatif des imputations",
                "/sof/depenses/manuelles/imputations",
                TableProperties,
              ),
            ],
          ),
        ]),
        {
          id: "sof-ajustements",
          label: "Ajustements manuels",
          path: "/sof/ajustements-manuels",
          icon: PenLine,
        },
        group("sof-srot", "SROT", "/sof/srot", Scale, [
          leaf(
            "sof-srot-recettes",
            "Recettes consolidées",
            "/sof/srot/recettes",
            TrendingUp,
          ),
          leaf(
            "sof-srot-depenses",
            "Dépenses consolidées",
            "/sof/srot/depenses",
            TrendingDown,
          ),
          leaf(
            "sof-srot-situation",
            "Situation résumée",
            "/sof/srot/situation",
            LayoutList,
          ),
          leaf(
            "sof-srot-resume",
            "Résumé SROT",
            "/sof/srot/resume",
            FileSpreadsheet,
          ),
          leaf("sof-srot-equilibre", "Équilibre", "/sof/srot/equilibre", Equal, {
            accesDoubleClic: true,
          }),
          leaf(
            "sof-srot-soldes",
            "Soldes de gestion",
            "/sof/srot/soldes",
            WalletCards,
            { accesDoubleClic: true },
          ),
          leaf(
            "sof-srot-depots",
            "Fiche de dépôts (CUT)",
            "/sof/srot/depots",
            Archive,
          ),
          group("sof-srot-analyses", "Analyses", "/sof/srot/analyses", BarChart3, [
            leaf(
              "sof-ana-rec-budgetaires",
              "Recettes budgétaires",
              "/sof/srot/analyses/recettes-budgetaires",
              Landmark,
            ),
            leaf(
              "sof-ana-rec-mensualisees",
              "Recettes mensualisées",
              "/sof/srot/analyses/recettes-mensualisees",
              CalendarClock,
            ),
            leaf(
              "sof-ana-rec-n1",
              "Comparaison N-1",
              "/sof/srot/analyses/comparaison-n1",
              GitCompare,
            ),
            leaf(
              "sof-ana-rec-hre",
              "Hors recettes exceptionnelles",
              "/sof/srot/analyses/hors-exceptionnelles",
              Filter,
            ),
            leaf(
              "sof-ana-rec-affectees",
              "Recettes affectées",
              "/sof/srot/analyses/recettes-affectees",
              Waypoints,
            ),
            leaf(
              "sof-ana-dep-financement",
              "Dépenses et financement",
              "/sof/srot/analyses/depenses-financement",
              Coins,
            ),
            leaf(
              "sof-ana-tirages",
              "Tirages",
              "/sof/srot/analyses/tirages",
              ArrowUpRight,
            ),
            leaf(
              "sof-ana-autres-recettes",
              "Autres recettes",
              "/sof/srot/analyses/autres-recettes",
              Receipt,
            ),
          ]),
          {
            id: "sof-srot-cloture",
            label: "Validation et clôture",
            path: "/sof/srot/validation-cloture",
            icon: Shield,
            roles: ["CHEF_SOF"],
          },
          leaf(
            "sof-srot-publications",
            "Publications",
            "/sof/srot/publications",
            Newspaper,
            { accesDoubleClic: true },
          ),
        ]),
        group("sof-execution", "Exécution budgétaire", "/sof/execution", ClipboardList, [
          leaf(
            "sof-exe-rap",
            "Situation des RAP",
            "/sof/execution/rap",
            ClipboardCheck,
          ),
          leaf(
            "sof-exe-depenses",
            "Exécution des dépenses",
            "/sof/execution/depenses",
            Wallet,
          ),
          leaf(
            "sof-exe-resume",
            "Résumé de l'exécution",
            "/sof/execution/resume",
            FileBarChart,
          ),
          leaf(
            "sof-exe-analyse-rap",
            "Analyse des RAP",
            "/sof/execution/analyse-rap",
            BarChart3,
          ),
        ]),
        group("sof-rapports", "Rapports", "/sof/rapports", FileText, [
          leaf(
            "sof-rpt-tdb",
            "Tableau de bord des opérations du Trésor",
            "/sof/rapports/tableau-de-bord",
            Gauge,
            { accesDoubleClic: true },
          ),
          leaf(
            "sof-rpt-fiche",
            "Fiche SROT (MBCP)",
            "/sof/rapports/fiche-srot",
            FileSpreadsheet,
          ),
          leaf(
            "sof-rpt-dgbfip",
            "Exécution au format DGBFiP",
            "/sof/rapports/dgbfip",
            FileOutput,
          ),
          leaf(
            "sof-rpt-publications",
            "Publications et transmission",
            "/sof/rapports/publications",
            Send,
            { accesDoubleClic: true },
          ),
        ]),
      ],
    },
    {
      id: "sof-configuration",
      label: "Configuration",
      items: [
        group(
          "sof-parametrage",
          "Paramétrage de l'exercice",
          "/sof/parametrage",
          Settings,
          [
            leaf(
              "sof-par-exercice",
              "Exercice",
              "/sof/parametrage/exercice",
              Calendar,
            ),
            leaf(
              "sof-par-ouverture",
              "Ouverture N+1",
              "/sof/parametrage/ouverture",
              DoorOpen,
              { roles: ["CHEF_SOF"] },
            ),
            leaf(
              "sof-par-lf",
              "Loi de finances (LFI / LFR)",
              "/sof/parametrage/loi-finances",
              ScrollText,
            ),
            leaf(
              "sof-par-plans",
              "Plans de trésorerie (DGI, DGH, DGDDI)",
              "/sof/parametrage/plans-tresorerie",
              CalendarClock,
            ),
            leaf(
              "sof-par-dette",
              "Service de la dette (DGD)",
              "/sof/parametrage/dette",
              Landmark,
            ),
            leaf(
              "sof-par-titres",
              "Programme d'émission des titres",
              "/sof/parametrage/titres",
              LineChart,
            ),
            leaf(
              "sof-par-n1",
              "Exécution N-1",
              "/sof/parametrage/execution-n1",
              History,
            ),
            leaf(
              "sof-par-rap-ant",
              "RAP des exercices antérieurs",
              "/sof/parametrage/rap-anterieurs",
              Archive,
            ),
          ],
          { roles: ["CHEF_SOF"] },
        ),
        group(
          "sof-referentiels",
          "Référentiels",
          "/sof/referentiels",
          BookOpen,
          [
            leaf(
              "sof-ref-nomenclature",
              "Nomenclature SROT",
              "/sof/referentiels/nomenclature/rubriques-budgetaires",
              ListTree,
              { roles: ["CHEF_SOF"] },
            ),
            leaf(
              "sof-ref-tofe",
              "Codes TOFE",
              "/sof/referentiels/codes-tofe",
              Hash,
              { roles: ["CHEF_SOF"] },
            ),
            leaf(
              "sof-ref-flechage",
              "Règles de fléchage",
              "/sof/referentiels/regles-flechage",
              Route,
            ),
            // Lecture pour tous les agents SOF ; modification réservée au chef SOF (dans la page).
            leaf(
              "sof-ref-recette-petrole",
              "Recettes pétrolières",
              "/sof/referentiels/recettes-petrolieres",
              Fuel,
            ),
            // Lecture pour tous les agents SOF ; modification réservée au chef SOF (dans la page).
            leaf(
              "sof-ref-recette-douane",
              "Recettes douanes",
              "/sof/referentiels/recettes-douanes",
              Ship,
            ),
            // Lecture pour tous les agents SOF ; modification réservée au chef SOF (dans la page).
            leaf(
              "sof-ref-fiscal",
              "Recettes fiscales",
              "/sof/referentiels/recettes-fiscales",
              Receipt,
            ),
            leaf(
              "sof-ref-tva",
              "Remboursements TVA",
              "/sof/referentiels/remboursements-tva",
              Percent,
            ),
            // Lecture pour tous les agents SOF ; modification réservée au chef SOF (dans la page).
            leaf(
              "sof-ref-correspondants",
              "Correspondants",
              "/sof/referentiels/correspondants",
              Users,
            ),
            leaf(
              "sof-ref-retenues",
              "Retenues pension et CNAMGS",
              "/sof/referentiels/retenues",
              HeartPulse,
            ),
            leaf(
              "sof-ref-appuis-emprunts",
              "Appuis, avances et emprunts",
              "/sof/referentiels/appuis-emprunts",
              Banknote,
            ),
            leaf(
              "sof-ref-reglements",
              "Règlements sur ordonnances",
              "/sof/referentiels/reglements-ordonnances",
              FileCheck,
            ),
            leaf(
              "sof-ref-credits-delegues",
              "Crédits délégués",
              "/sof/referentiels/credits-delegues",
              Share2,
            ),
            leaf(
              "sof-ref-avances-budget",
              "Avances au budget",
              "/sof/referentiels/avances-budget",
              ArrowUpRight,
            ),
            leaf(
              "sof-ref-comptes",
              "Comptes",
              "/sof/referentiels/comptes-extraction",
              HardDrive,
              { roles: ["CHEF_SOF"] },
            ),
            leaf(
              "sof-ref-postes",
              "Postes comptables",
              "/sof/referentiels/postes-comptables",
              MapPin,
              { roles: ["CHEF_SOF"] },
            ),
            leaf(
              "sof-ref-exclusions",
              "Exclusions RAP",
              "/sof/referentiels/exclusions-rap",
              Ban,
              { roles: ["CHEF_SOF"] },
            ),
          ],
          // Agents : « Règles de fléchage » (lecture et test) ; le reste au Chef SOF.
          { roles: ["AGENT_SOF"] },
        ),
      ],
    },
    {
      id: "sof-gestion",
      label: "ADMINISTRATION",
      items: [
        {
          id: "sof-utilisateurs",
          label: "Utilisateurs",
          path: "/sof/utilisateurs",
          icon: Users,
          roles: ["CHEF_SOF"],
          children: [
            {
              id: "sof-utilisateurs-gestion",
              label: "Gestion utilisateur",
              path: "/sof/utilisateurs",
              icon: UserCog,
              roles: ["CHEF_SOF"],
            },
            {
              id: "sof-utilisateurs-audit",
              label: "Audit des connexions",
              path: "/sof/audit-connexions",
              icon: History,
              roles: ["CHEF_SOF"],
            },
            {
              id: "sof-utilisateurs-audit-actions",
              label: "Audit d'actions",
              path: "/sof/audit-actions",
              icon: ScrollText,
              roles: ["CHEF_SOF"],
            },
          ],
        },
      ],
    },
  ],
  accountMenu: [
    {
      id: "sof-profile",
      label: "Profil",
      path: "/sof/profile",
      icon: User,
    },
    {
      id: "sof-mes-actions",
      label: "Audit d'actions",
      path: "/sof/mes-actions",
      icon: ScrollText,
    },
  ],
  // Sous-pages hors menu : gardent l'entrée sidebar parente active.
  sousPages: [
    {
      prefix: "/sof/execution/rap/production",
      path: "/sof/execution/rap",
      breadcrumb: "Production",
    },
    {
      prefix: "/sof/parametrage/rap-parametres",
      path: "/sof/execution/rap",
      breadcrumb: "Paramètres",
    },
    {
      prefix: "/sof/referentiels/parametrables",
      path: "/sof/referentiels/regles-flechage",
      breadcrumb: "Référentiels paramétrables",
    },
  ],
};
