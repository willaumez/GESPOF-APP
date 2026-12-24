import { lazy, Suspense, type ReactNode } from "react";
import { Navigate, Route, Routes, useParams } from "react-router-dom";
import { useAuth } from "@/shared/hooks/use-auth";
import { enregistrerPrechargement } from "@/shared/lib/prechargement";
import { GespofLoaderOverlay } from "@/shared/components/GespofLoader";

const Login = lazy(() => import("@/pages/Login"));
const MotDePasseOublie = lazy(() => import("@/pages/MotDePasseOublie"));
const NotFound = lazy(() => import("@/pages/NotFound"));
const PortailSelection = lazy(() => import("@/pages/PortailSelection"));

const SofPage = lazy(() => import("@/portails/Sof/layout/SofLayout"));
// Pages SOF dont le code est préchargé au survol du menu (les données le sont par SofLayout).
const chargerSofDashboard = () => import("@/portails/Sof/pages/Dashboard");
const chargerSofSrotSituation = () => import("@/portails/Sof/pages/srot/SituationResumee");
const chargerSofExeDepenses = () => import("@/portails/Sof/pages/execution/ExecutionDepenses");
enregistrerPrechargement("/sof", chargerSofDashboard);
enregistrerPrechargement("/sof/srot/situation", chargerSofSrotSituation);
enregistrerPrechargement("/sof/execution/depenses", chargerSofExeDepenses);

const SofDashboard = lazy(chargerSofDashboard);
const SofUtilisateurs = lazy(() => import("@/portails/Sof/pages/Utilisateurs"));
const SofAuditConnexions = lazy(() => import("@/portails/Sof/pages/AuditConnexions"));
const SofAuditActions = lazy(() => import("@/portails/Sof/pages/AuditActions"));
const SofMesActions = lazy(() => import("@/portails/Sof/pages/MesActions"));
const SofProfile = lazy(() => import("@/portails/Sof/pages/Profile"));
const SofListeReferentielsParam = lazy(
  () => import("@/portails/Sof/pages/referentiels/parametrables/ListeReferentielsParametrables"),
);
const SofDetailReferentielParam = lazy(
  () => import("@/portails/Sof/pages/referentiels/parametrables/DetailReferentielParametrable"),
);
const SofRubriquesBudgetaires = lazy(() => import("@/portails/Sof/pages/referentiels/RubriquesBudgetaires"));
const SofCodesTofe = lazy(() => import("@/portails/Sof/pages/referentiels/CodesTofe"));
const SofReglesFlechage = lazy(() => import("@/portails/Sof/pages/referentiels/ReglesFlechage"));
const SofComptesExtraction = lazy(
  () => import("@/portails/Sof/pages/referentiels/ComptesExtraction"),
);
const SofReferentielPetrole = lazy(() => import("@/portails/Sof/pages/referentiels/ReferentielPetrole"));
const SofReferentielDouane = lazy(() => import("@/portails/Sof/pages/referentiels/ReferentielDouane"));
const SofPostesComptables = lazy(() => import("@/portails/Sof/pages/referentiels/PostesComptables"));
const SofReferentielFiscal = lazy(() => import("@/portails/Sof/pages/referentiels/ReferentielFiscal"));
const SofReferentielTva = lazy(() => import("@/portails/Sof/pages/referentiels/ReferentielTva"));
const SofReferentielCorrespondants = lazy(() => import("@/portails/Sof/pages/referentiels/ReferentielCorrespondants"));
const SofReferentielRetenues = lazy(() => import("@/portails/Sof/pages/referentiels/ReferentielRetenues"));
const SofReferentielAppuisEmprunts = lazy(() => import("@/portails/Sof/pages/referentiels/ReferentielAppuisEmprunts"));
const SofReferentielReglements = lazy(() => import("@/portails/Sof/pages/referentiels/ReferentielReglementsOrdonnances"));
const SofReferentielCreditsDelegues = lazy(() => import("@/portails/Sof/pages/referentiels/ReferentielCreditsDelegues"));
const SofReferentielAvancesBudget = lazy(() => import("@/portails/Sof/pages/referentiels/ReferentielAvancesBudget"));
const SofExclusionsRap = lazy(() => import("@/portails/Sof/pages/referentiels/ExclusionsRap"));
const SofExtractions = lazy(() => import("@/portails/Sof/pages/imports/ExtractionsPage"));
const SofDetteTdp = lazy(() => import("@/portails/Sof/pages/imports/DetteTdp"));
const SofEmissionsTitresSmc = lazy(
  () => import("@/portails/Sof/pages/imports/EmissionsTitresSmc"),
);
const SofFacilitesAgiosScr = lazy(
  () => import("@/portails/Sof/pages/imports/FacilitesAgiosScr"),
);
const SofFondsCovidImport = lazy(() => import("@/portails/Sof/pages/imports/FondsCovid"));
const SofEtatsLiquidatifsImport = lazy(
  () => import("@/portails/Sof/pages/imports/EtatsLiquidatifs"),
);
const SofFichesComptesImport = lazy(
  () => import("@/portails/Sof/pages/imports/FichesComptes"),
);
const SofBalanceGenerale = lazy(
  () => import("@/portails/Sof/pages/imports/BalanceGenerale"),
);
const SofTraitementPetrole = lazy(
  () => import("@/portails/Sof/pages/recettes/TraitementPetrole"),
);
const SofRdModelPetrole = lazy(
  () => import("@/portails/Sof/pages/recettes/RdModelPetrole"),
);
const SofRapprochementSrpDrap = lazy(
  () => import("@/portails/Sof/pages/recettes/RapprochementSrpDrap"),
);
const SofTraitementDouane = lazy(() => import("@/portails/Sof/pages/recettes/TraitementDouane"));
const SofRdModelDouane = lazy(() => import("@/portails/Sof/pages/recettes/RdModelDouane"));
const SofRapprochementSrdDrhp = lazy(() => import("@/portails/Sof/pages/recettes/RapprochementSrdDrhp"));
const SofCorrespondantsDsi = lazy(
  () => import("@/portails/Sof/pages/imports/CorrespondantsDsi"),
);
const SofTraitementTva = lazy(() => import("@/portails/Sof/pages/recettes/TraitementTva"));
const SofRemboursementsTva = lazy(() => import("@/portails/Sof/pages/recettes/RemboursementsTva"));
const SofRapTofeTva = lazy(() => import("@/portails/Sof/pages/recettes/RapTofeTva"));
const SofTraitementCorrespondants = lazy(() => import("@/portails/Sof/pages/recettes/TraitementCorrespondants"));
const SofCorrespondantsSrot = lazy(() => import("@/portails/Sof/pages/recettes/CorrespondantsSrot"));
const SofControleDsiCorrespondants = lazy(() => import("@/portails/Sof/pages/recettes/ControleDsiCorrespondants"));
const SofTraitementFiscal = lazy(() => import("@/portails/Sof/pages/recettes/TraitementFiscal"));
const SofFeuilleImpots = lazy(() => import("@/portails/Sof/pages/recettes/FeuilleImpots"));
const SofRapprochementDgi = lazy(() => import("@/portails/Sof/pages/recettes/RapprochementDgi"));
const SofTraitementAppuisEmprunts = lazy(() => import("@/portails/Sof/pages/recettes/TraitementAppuisEmprunts"));
const SofAppuisEmpruntsSrot = lazy(() => import("@/portails/Sof/pages/recettes/AppuisEmpruntsSrot"));
const SofControlesAppuisEmprunts = lazy(() => import("@/portails/Sof/pages/recettes/ControlesAppuisEmprunts"));
const SofExercice = lazy(() => import("@/portails/Sof/pages/parametrage/Exercice"));
const SofAssistantOuverture = lazy(
  () => import("@/portails/Sof/pages/parametrage/AssistantOuverture"),
);
const SofLoiFinances = lazy(() => import("@/portails/Sof/pages/parametrage/LoiFinances"));
const SofPlansTresorerie = lazy(
  () => import("@/portails/Sof/pages/parametrage/PlansTresorerie"),
);
const SofServiceDette = lazy(() => import("@/portails/Sof/pages/parametrage/ServiceDette"));
const SofProgrammeTitres = lazy(
  () => import("@/portails/Sof/pages/parametrage/ProgrammeTitres"),
);
const SofExecutionN1 = lazy(() => import("@/portails/Sof/pages/parametrage/ExecutionN1"));
const SofRapAnterieurs = lazy(
  () => import("@/portails/Sof/pages/parametrage/RapAnterieurs"),
);
const SofAjustementsManuels = lazy(
  () => import("@/portails/Sof/pages/AjustementsManuels"),
);
const SofRecettesDouanieres = lazy(() => import("@/portails/Sof/pages/srot/RecettesDouanieres"));
const SofRecettesPetrolieres = lazy(() => import("@/portails/Sof/pages/srot/RecettesPetrolieres"));
const SofEtatsLiquidation = lazy(() => import("@/portails/Sof/pages/srot/EtatsLiquidation"));
const SofTraitementReglements = lazy(() => import("@/portails/Sof/pages/depenses/TraitementReglements"));
const SofReglementsSrot = lazy(() => import("@/portails/Sof/pages/depenses/ReglementsSrot"));
const SofControlesReglements = lazy(() => import("@/portails/Sof/pages/depenses/ControlesReglements"));
const SofTraitementCreditsDelegues = lazy(() => import("@/portails/Sof/pages/depenses/TraitementCreditsDelegues"));
const SofCreditsDeleguesSrot = lazy(() => import("@/portails/Sof/pages/depenses/CreditsDeleguesSrot"));
const SofControlesCreditsDelegues = lazy(() => import("@/portails/Sof/pages/depenses/ControlesCreditsDelegues"));
const SofTraitementAvances = lazy(() => import("@/portails/Sof/pages/depenses/TraitementAvances"));
const SofAvancesSrot = lazy(() => import("@/portails/Sof/pages/depenses/AvancesSrot"));
const SofControlesAvances = lazy(() => import("@/portails/Sof/pages/depenses/ControlesAvances"));
const SofDepensesCorrespondants = lazy(
  () => import("@/portails/Sof/pages/depenses/Correspondants"),
);
const SofManDette = lazy(() => import("@/portails/Sof/pages/depenses/manuelles/DettePublique"));
const SofManTitres = lazy(() => import("@/portails/Sof/pages/depenses/manuelles/BtaOta"));
const SofManFacilites = lazy(
  () => import("@/portails/Sof/pages/depenses/manuelles/FacilitesAgios"),
);
const SofManAgios = lazy(
  () => import("@/portails/Sof/pages/depenses/manuelles/Agios"),
);
const SofManCovid = lazy(() => import("@/portails/Sof/pages/depenses/manuelles/FondsCovid"));
const SofManPersonnel = lazy(() => import("@/portails/Sof/pages/depenses/manuelles/Personnel"));
const SofTraitementRetenues = lazy(() => import("@/portails/Sof/pages/recettes/TraitementRetenues"));
const SofRetenuesSrot = lazy(() => import("@/portails/Sof/pages/recettes/RetenuesSrot"));
const SofControlesRetenues = lazy(() => import("@/portails/Sof/pages/recettes/ControlesRetenues"));
const SofManImputations = lazy(
  () => import("@/portails/Sof/pages/depenses/manuelles/Imputations"),
);
const SofSrotRecettes = lazy(() => import("@/portails/Sof/pages/srot/RecettesConsolidees"));
const SofSrotDepenses = lazy(() => import("@/portails/Sof/pages/srot/DepensesConsolidees"));
const SofSrotSituation = lazy(chargerSofSrotSituation);
const SofSrotResume = lazy(() => import("@/portails/Sof/pages/srot/ResumeSrot"));
const SofSrotEquilibre = lazy(() => import("@/portails/Sof/pages/srot/Equilibre"));
const SofSrotSoldes = lazy(() => import("@/portails/Sof/pages/srot/SoldesGestion"));
const SofSrotDepots = lazy(() => import("@/portails/Sof/pages/srot/FicheDepotsCut"));
const SofSrotCloture = lazy(() => import("@/portails/Sof/pages/srot/ValidationCloture"));
const SofSrotPublications = lazy(() => import("@/portails/Sof/pages/srot/Publications"));
const SofAnaRecBudgetaires = lazy(
  () => import("@/portails/Sof/pages/srot/analyses/RecettesBudgetaires"),
);
const SofAnaRecMensualisees = lazy(
  () => import("@/portails/Sof/pages/srot/analyses/RecettesMensualisees"),
);
const SofAnaComparaisonN1 = lazy(
  () => import("@/portails/Sof/pages/srot/analyses/ComparaisonN1"),
);
const SofAnaHorsExceptionnelles = lazy(
  () => import("@/portails/Sof/pages/srot/analyses/HorsExceptionnelles"),
);
const SofAnaRecAffectees = lazy(
  () => import("@/portails/Sof/pages/srot/analyses/RecettesAffectees"),
);
const SofAnaDepFinancement = lazy(
  () => import("@/portails/Sof/pages/srot/analyses/DepensesFinancement"),
);
const SofAnaTirages = lazy(() => import("@/portails/Sof/pages/srot/analyses/Tirages"));
const SofAnaAutresRecettes = lazy(
  () => import("@/portails/Sof/pages/srot/analyses/AutresRecettes"),
);
const SofExeSituationRap = lazy(() => import("@/portails/Sof/pages/execution/SituationRap"));
const SofExeProductionRap = lazy(() => import("@/portails/Sof/pages/execution/ProductionRap"));
const SofParametresRap = lazy(() => import("@/portails/Sof/pages/parametrage/ParametresRap"));
const SofExeDepenses = lazy(chargerSofExeDepenses);
const SofExeResume = lazy(() => import("@/portails/Sof/pages/execution/ResumeExecution"));
const SofExeAnalyseRap = lazy(() => import("@/portails/Sof/pages/execution/AnalyseRap"));
const SofRptTdb = lazy(() => import("@/portails/Sof/pages/rapports/TableauDeBord"));
const SofRptFiche = lazy(() => import("@/portails/Sof/pages/rapports/FicheSrot"));
const SofRptDgbfip = lazy(() => import("@/portails/Sof/pages/rapports/ExecutionDgbfip"));
const SofRptPublications = lazy(() => import("@/portails/Sof/pages/rapports/Publications"));

const SpPage = lazy(() => import("@/portails/Sp/layout/SpLayout"));
const SpDashboard = lazy(() => import("@/portails/Sp/pages/Dashboard"));
const SpFicheMatinale = lazy(() => import("@/portails/Sp/pages/FicheMatinale"));
const SpFicheBleue = lazy(() => import("@/portails/Sp/pages/FicheBleue"));
const SpFicheDepots = lazy(() => import("@/portails/Sp/pages/FicheDepots"));
const SpJourneesTresorerie = lazy(() => import("@/portails/Sp/pages/JourneesTresorerie"));
const SpFicheExecutionConso = lazy(() => import("@/portails/Sp/pages/FicheExecutionConso"));
const SpAuditJournalier = lazy(() => import("@/portails/Sp/pages/AuditJournalier"));
const SpJourneeTresorerie = lazy(() => import("@/portails/Sp/pages/JourneeTresoreriePage"));
const SpRapprochement = lazy(() => import("@/portails/Sp/pages/Rapprochement"));
const SpParametres = lazy(() => import("@/portails/Sp/pages/Parametres"));
const SpUtilisateurs = lazy(() => import("@/portails/Sp/pages/Utilisateurs"));
const SpAuditConnexions = lazy(() => import("@/portails/Sp/pages/AuditConnexions"));
const SpAuditActions = lazy(() => import("@/portails/Sp/pages/AuditActions"));
const SpMesActions = lazy(() => import("@/portails/Sp/pages/MesActions"));
const SpProfile = lazy(() => import("@/portails/Sp/pages/Profile"));

const SrPage = lazy(() => import("@/portails/Sr/layout/SrLayout"));
const Generation = lazy(() => import("@/portails/Sr/pages/Generation"));
const GenererFiche = lazy(() => import("@/portails/Sr/pages/GenererFiche"));
const FicheDetail = lazy(() => import("@/portails/Sr/pages/FicheDetail"));
const ListeFichesDepot = lazy(() => import("@/portails/Sr/pages/ListeFichesDepot"));
const Profile = lazy(() => import("@/portails/Sr/pages/Profile"));
const UtilisateursSR = lazy(() => import("@/portails/Sr/pages/UtilisateursSR"));
const SrAuditConnexions = lazy(() => import("@/portails/Sr/pages/AuditConnexions"));
const SrAuditActions = lazy(() => import("@/portails/Sr/pages/AuditActions"));
const SrMesActions = lazy(() => import("@/portails/Sr/pages/MesActions"));
const Historique = lazy(() => import("@/portails/Sr/pages/Historique"));

const AdminPage = lazy(() => import("@/portails/Admin/layout/AdminLayout"));
const AdminDashboard = lazy(() => import("@/portails/Admin/pages/Dashboard"));
const AdminUtilisateurs = lazy(() => import("@/portails/Admin/pages/Utilisateurs"));
const AdminAuditConnexions = lazy(() => import("@/portails/Admin/pages/AuditConnexions"));
const AdminAuditActions = lazy(() => import("@/portails/Admin/pages/AuditActions"));
const AdminMesActions = lazy(() => import("@/portails/Admin/pages/MesActions"));
const AdminProfile = lazy(() => import("@/portails/Admin/pages/Profile"));

function FicheDetailRoute() {
  const { reference } = useParams();
  return <FicheDetail key={reference} />;
}

function ProtectedRoute({ children }: { children: ReactNode }) {
  const { isAuthenticated, loading } = useAuth();
  if (loading) {
    return (
      <GespofLoaderOverlay
        mode="fixe"
        fond="clair"
        taille="md"
        message="Chargement…"
      />
    );
  }
  return isAuthenticated ? <>{children}</> : <Navigate to="/" replace />;
}

function ChargementPage() {
  return (
    <GespofLoaderOverlay
      mode="fixe"
      fond="clair"
      taille="md"
      message="Chargement de la page…"
    />
  );
}

export function AppRoutes() {
  return (
    <Suspense fallback={<ChargementPage />}>
      <Routes>
        <Route path="/" element={<Login />} />
        <Route path="/mot-de-passe-oublie" element={<MotDePasseOublie />} />
        <Route
          path="/portail"
          element={<ProtectedRoute><PortailSelection /></ProtectedRoute>}
        />
        <Route
          path="/sof"
          element={<ProtectedRoute><SofPage /></ProtectedRoute>}
        >
          <Route index element={<SofDashboard />} />
          <Route path="utilisateurs" element={<SofUtilisateurs />} />
          <Route path="audit-connexions" element={<SofAuditConnexions />} />
          <Route path="audit-actions" element={<SofAuditActions />} />
          <Route path="mes-actions" element={<SofMesActions />} />
          <Route path="profile" element={<SofProfile />} />
          {/* Configuration › Référentiels — pages métier (design maquette inchangé) */}
          <Route path="referentiels/nomenclature/rubriques-budgetaires" element={<SofRubriquesBudgetaires />} />
          <Route path="referentiels/codes-tofe" element={<SofCodesTofe />} />
          <Route path="referentiels/regles-flechage" element={<SofReglesFlechage />} />
          <Route
            path="referentiels/comptes"
            element={<Navigate to="/sof/referentiels/comptes-extraction" replace />}
          />
          <Route path="referentiels/comptes-extraction" element={<SofComptesExtraction />} />
          <Route
            path="referentiels/comptes-douanes-petrole"
            element={<Navigate to="/sof/referentiels/comptes-extraction" replace />}
          />
          <Route path="referentiels/recettes-petrolieres" element={<SofReferentielPetrole />} />
          <Route path="referentiels/recettes-douanes" element={<SofReferentielDouane />} />
          <Route
            path="referentiels/recette-petrole"
            element={<Navigate to="/sof/referentiels/recettes-petrolieres" replace />}
          />
          <Route
            path="referentiels/societes-petrolieres"
            element={<Navigate to="/sof/referentiels/recettes-petrolieres?onglet=societes" replace />}
          />
          <Route path="referentiels/postes-comptables" element={<SofPostesComptables />} />
          <Route path="referentiels/recettes-fiscales" element={<SofReferentielFiscal />} />
          <Route path="referentiels/remboursements-tva" element={<SofReferentielTva />} />
          <Route path="referentiels/correspondants" element={<SofReferentielCorrespondants />} />
          <Route path="referentiels/retenues" element={<SofReferentielRetenues />} />
          <Route path="referentiels/appuis-emprunts" element={<SofReferentielAppuisEmprunts />} />
          <Route path="referentiels/reglements-ordonnances" element={<SofReferentielReglements />} />
          <Route path="referentiels/credits-delegues" element={<SofReferentielCreditsDelegues />} />
          <Route path="referentiels/avances-budget" element={<SofReferentielAvancesBudget />} />
          <Route
            path="referentiels/tables-fiscales"
            element={<Navigate to="/sof/referentiels/recettes-fiscales" replace />}
          />
          <Route path="referentiels/exclusions-rap" element={<SofExclusionsRap />} />
          {/* Éditeur générique des référentiels paramétrables (hors menu Configuration) */}
          <Route path="referentiels/parametrables" element={<SofListeReferentielsParam />} />
          <Route path="referentiels/parametrables/:code" element={<SofDetailReferentielParam />} />
          <Route path="referentiels" element={<Navigate to="/sof/referentiels/nomenclature/rubriques-budgetaires" replace />} />
          <Route path="imports/extractions" element={<SofExtractions />} />
          <Route
            path="imports/dc/reglements"
            element={
              <Navigate
                to="/sof/imports/extractions?onglet=dc-reglements&preset=dc-xrgv"
                replace
              />
            }
          />
          <Route
            path="imports/dc/ordonnances"
            element={
              <Navigate
                to="/sof/imports/extractions?onglet=dc-ordonnances&preset=dc-xlop"
                replace
              />
            }
          />
          <Route
            path="imports/dc/rap-bop"
            element={
              <Navigate
                to="/sof/imports/extractions?onglet=dc-rap&preset=dc-xrav"
                replace
              />
            }
          />
          <Route
            path="imports/dc/rap-avant-bop"
            element={
              <Navigate
                to="/sof/imports/extractions?onglet=dc-rap&preset=dc-rap-avant-bop"
                replace
              />
            }
          />
          <Route
            path="imports/dc/credits-delegues"
            element={
              <Navigate
                to="/sof/imports/extractions?onglet=dc-ordonnances&preset=dc-cdel"
                replace
              />
            }
          />
          <Route
            path="imports/dc/reglements-tva"
            element={
              <Navigate
                to="/sof/imports/extractions?onglet=dc-reglements&preset=dc-xrgm-tva"
                replace
              />
            }
          />
          <Route
            path="imports/dc/rap-tva"
            element={
              <Navigate
                to="/sof/imports/extractions?onglet=dc-rap&preset=dc-xram-tva"
                replace
              />
            }
          />
          <Route
            path="imports/ig/credits-delegues"
            element={
              <Navigate
                to="/sof/imports/extractions?onglet=ig-operations&preset=ig-cdel-4742"
                replace
              />
            }
          />
          <Route
            path="imports/ig/avances"
            element={
              <Navigate
                to="/sof/imports/extractions?onglet=ig-operations&preset=ig-avances-etat"
                replace
              />
            }
          />
          <Route
            path="imports/ig/reglements-tva"
            element={
              <Navigate
                to="/sof/imports/extractions?onglet=ig-operations&preset=ig-tva"
                replace
              />
            }
          />
          <Route
            path="imports/ig/fiscales"
            element={
              <Navigate
                to="/sof/imports/extractions?onglet=ig-operations&preset=ig-recettes-fiscales"
                replace
              />
            }
          />
          <Route
            path="imports/ig/deversements"
            element={
              <Navigate
                to="/sof/imports/extractions?onglet=ig-recaps&preset=ig-rcdd"
                replace
              />
            }
          />
          <Route
            path="imports/ig/petrole"
            element={
              <Navigate
                to="/sof/imports/extractions?onglet=ig-operations&preset=ig-petrole-1812-201"
                replace
              />
            }
          />
          <Route
            path="imports/ig/douanes"
            element={
              <Navigate
                to="/sof/imports/extractions?onglet=ig-operations&preset=ig-douanes"
                replace
              />
            }
          />
          <Route
            path="imports/services/correspondants"
            element={<SofCorrespondantsDsi />}
          />
          <Route
            path="imports/services/mouvements"
            element={
              <Navigate
                to="/sof/imports/extractions?onglet=ig-operations&preset=ig-mvm-fe"
                replace
              />
            }
          />
          <Route path="imports/services/dette" element={<SofDetteTdp />} />
          <Route path="imports/services/titres" element={<SofEmissionsTitresSmc />} />
          <Route path="imports/services/facilites" element={<SofFacilitesAgiosScr />} />
          <Route path="imports/services/covid" element={<SofFondsCovidImport />} />
          <Route path="imports/services/liquidatifs" element={<SofEtatsLiquidatifsImport />} />
          <Route path="imports/services/fiches-comptes" element={<SofFichesComptesImport />} />
          <Route path="imports/comptabilite/balance" element={<SofBalanceGenerale />} />
          <Route path="recettes/tva/traitement" element={<SofTraitementTva />} />
          <Route path="recettes/tva/remboursements" element={<SofRemboursementsTva />} />
          <Route path="recettes/tva/tofe" element={<SofRapTofeTva />} />
          {/* Anciennes adresses de la TVA. */}
          <Route path="recettes/tva/rapprochement" element={<Navigate to="/sof/recettes/tva/traitement?onglet=appariement" replace />} />
          <Route path="recettes/tva/rap" element={<Navigate to="/sof/recettes/tva/tofe?onglet=rap" replace />} />
          <Route path="recettes/correspondants/traitement" element={<SofTraitementCorrespondants />} />
          <Route path="recettes/correspondants/srot" element={<SofCorrespondantsSrot />} />
          <Route path="recettes/correspondants/controle-dsi" element={<SofControleDsiCorrespondants />} />
          {/* Ancienne adresse des correspondants. */}
          <Route path="recettes/correspondants" element={<Navigate to="/sof/recettes/correspondants/traitement" replace />} />
          <Route path="recettes/fiscales/traitement" element={<SofTraitementFiscal />} />
          <Route path="recettes/fiscales/impots" element={<SofFeuilleImpots />} />
          <Route path="recettes/fiscales/rapprochement" element={<SofRapprochementDgi />} />
          {/* Anciennes adresses des recettes fiscales. */}
          <Route path="recettes/impots" element={<Navigate to="/sof/recettes/fiscales/impots" replace />} />
          <Route path="recettes/dgi/drhp" element={<Navigate to="/sof/recettes/fiscales/rapprochement?onglet=drhp" replace />} />
          <Route path="recettes/fiscales/mode" element={<Navigate to="/sof/recettes/fiscales/rapprochement?onglet=mode" replace />} />
          <Route path="recettes/fiscales/appariement" element={<Navigate to="/sof/recettes/fiscales/traitement?onglet=appariement" replace />} />
          <Route path="recettes/fiscales/nature" element={<Navigate to="/sof/recettes/fiscales/impots?onglet=nature" replace />} />
          <Route path="recettes/appuis-avances-emprunts/traitement" element={<SofTraitementAppuisEmprunts />} />
          <Route path="recettes/appuis-avances-emprunts/srot" element={<SofAppuisEmpruntsSrot />} />
          <Route path="recettes/appuis-avances-emprunts/controles" element={<SofControlesAppuisEmprunts />} />
          {/* Ancienne page des appuis, avances et emprunts. */}
          <Route path="recettes/appuis-avances-emprunts" element={<Navigate to="/sof/recettes/appuis-avances-emprunts/traitement" replace />} />
          <Route path="recettes/retenues/traitement" element={<SofTraitementRetenues />} />
          <Route path="recettes/retenues/srot" element={<SofRetenuesSrot />} />
          <Route path="recettes/retenues/controles" element={<SofControlesRetenues />} />
          {/* Anciennes adresses des retenues (grille de saisie des dépenses manuelles). */}
          <Route path="recettes/retenues" element={<Navigate to="/sof/recettes/retenues/traitement" replace />} />
          <Route path="recettes/petrolieres/traitement" element={<SofTraitementPetrole />} />
          {/* Anciennes pages réunies dans « Traitement du mois ». */}
          <Route
            path="recettes/petrolieres/beac"
            element={<Navigate to="/sof/recettes/petrolieres/rd-model?onglet=controle-beac" replace />}
          />
          <Route
            path="recettes/petrolieres/transferts"
            element={<Navigate to="/sof/recettes/petrolieres/traitement?onglet=transferts" replace />}
          />
          <Route
            path="recettes/petrolieres/consolidation"
            element={<Navigate to="/sof/recettes/petrolieres/traitement?onglet=synthese" replace />}
          />
          <Route path="recettes/petrolieres/rd-model" element={<SofRdModelPetrole />} />
          {/* « Détail par société » est remplacé par le RD Model (recettes par société et par type). */}
          <Route
            path="recettes/petrolieres/societes"
            element={<Navigate to="/sof/recettes/petrolieres/rd-model" replace />}
          />
          <Route
            path="recettes/petrolieres/rapprochement"
            element={<SofRapprochementSrpDrap />}
          />
          <Route path="recettes/douanieres/traitement" element={<SofTraitementDouane />} />
          <Route path="recettes/douanieres/rd-model" element={<SofRdModelDouane />} />
          <Route path="recettes/douanieres/rapprochement" element={<SofRapprochementSrdDrhp />} />
          {/* Anciennes pages, absorbées : le rapprochement du mois et la vue annuelle. */}
          <Route
            path="recettes/douanieres/mois"
            element={<Navigate to="/sof/recettes/douanieres/rapprochement" replace />}
          />
          <Route
            path="recettes/douanieres/annuelle"
            element={<Navigate to="/sof/recettes/douanieres/rd-model?onglet=annuelle" replace />}
          />
          <Route
            path="recettes/douanieres"
            element={<Navigate to="/sof/recettes/douanieres/traitement" replace />}
          />
          <Route path="parametrage/exercice" element={<SofExercice />} />
          <Route path="parametrage/ouverture" element={<SofAssistantOuverture />} />
          <Route path="parametrage/loi-finances" element={<SofLoiFinances />} />
          <Route path="parametrage/plans-tresorerie" element={<SofPlansTresorerie />} />
          <Route path="parametrage/dette" element={<SofServiceDette />} />
          <Route path="parametrage/titres" element={<SofProgrammeTitres />} />
          <Route path="parametrage/execution-n1" element={<SofExecutionN1 />} />
          <Route path="parametrage/rap-anterieurs" element={<SofRapAnterieurs />} />
          <Route path="parametrage/rap-parametres" element={<SofParametresRap />} />
          <Route
            path="referentiels/cadre-budgetaire/exercices"
            element={<Navigate to="/sof/parametrage/exercice" replace />}
          />
          <Route path="ajustements-manuels" element={<SofAjustementsManuels />} />
          <Route path="srot-recettes/douanieres" element={<SofRecettesDouanieres />} />
          <Route path="srot-recettes/petrolieres" element={<SofRecettesPetrolieres />} />
          <Route path="depenses/reglements" element={<Navigate to="/sof/depenses/reglements/traitement" replace />} />
          <Route path="depenses/reglements/traitement" element={<SofTraitementReglements />} />
          <Route path="depenses/reglements/srot" element={<SofReglementsSrot />} />
          <Route path="depenses/reglements/controles" element={<SofControlesReglements />} />
          <Route path="depenses/credits-delegues" element={<Navigate to="/sof/depenses/credits-delegues/traitement" replace />} />
          <Route path="depenses/credits-delegues/traitement" element={<SofTraitementCreditsDelegues />} />
          <Route path="depenses/credits-delegues/srot" element={<SofCreditsDeleguesSrot />} />
          <Route path="depenses/credits-delegues/controles" element={<SofControlesCreditsDelegues />} />
          <Route path="depenses/avances" element={<Navigate to="/sof/depenses/avances/traitement" replace />} />
          <Route path="depenses/avances/traitement" element={<SofTraitementAvances />} />
          <Route path="depenses/avances/srot" element={<SofAvancesSrot />} />
          <Route path="depenses/avances/controles" element={<SofControlesAvances />} />
          <Route
            path="srot-depenses/avances"
            element={<Navigate to="/sof/depenses/avances/traitement" replace />}
          />
          <Route path="srot-depenses/etats-liquidation" element={<SofEtatsLiquidation />} />
          <Route
            path="srot-depenses/reglements"
            element={<Navigate to="/sof/depenses/reglements/traitement" replace />}
          />
          <Route
            path="srot-depenses/credits"
            element={<Navigate to="/sof/depenses/credits-delegues/traitement" replace />}
          />
          <Route path="depenses/correspondants" element={<SofDepensesCorrespondants />} />
          <Route path="depenses/manuelles/dette" element={<SofManDette />} />
          <Route path="depenses/manuelles/titres" element={<SofManTitres />} />
          <Route path="depenses/manuelles/facilites" element={<SofManFacilites />} />
          <Route path="depenses/manuelles/agios" element={<SofManAgios />} />
          <Route path="depenses/manuelles/covid" element={<SofManCovid />} />
          <Route path="depenses/manuelles/personnel" element={<SofManPersonnel />} />
          <Route
            path="depenses/manuelles/retenues"
            element={<Navigate to="/sof/recettes/retenues/traitement" replace />}
          />
          <Route path="depenses/manuelles/imputations" element={<SofManImputations />} />
          <Route path="srot/recettes" element={<SofSrotRecettes />} />
          <Route path="srot/depenses" element={<SofSrotDepenses />} />
          <Route path="srot/situation" element={<SofSrotSituation />} />
          <Route path="srot/resume" element={<SofSrotResume />} />
          <Route path="srot/equilibre" element={<SofSrotEquilibre />} />
          <Route path="srot/soldes" element={<SofSrotSoldes />} />
          <Route path="srot/depots" element={<SofSrotDepots />} />
          <Route path="srot/validation-cloture" element={<SofSrotCloture />} />
          <Route path="srot/publications" element={<SofSrotPublications />} />
          <Route path="srot/analyses/recettes-budgetaires" element={<SofAnaRecBudgetaires />} />
          <Route path="srot/analyses/recettes-mensualisees" element={<SofAnaRecMensualisees />} />
          <Route path="srot/analyses/comparaison-n1" element={<SofAnaComparaisonN1 />} />
          <Route path="srot/analyses/hors-exceptionnelles" element={<SofAnaHorsExceptionnelles />} />
          <Route path="srot/analyses/recettes-affectees" element={<SofAnaRecAffectees />} />
          <Route path="srot/analyses/depenses-financement" element={<SofAnaDepFinancement />} />
          <Route path="srot/analyses/tirages" element={<SofAnaTirages />} />
          <Route path="srot/analyses/autres-recettes" element={<SofAnaAutresRecettes />} />
          <Route path="execution/rap" element={<SofExeSituationRap />} />
          <Route path="execution/rap/production" element={<SofExeProductionRap />} />
          <Route path="execution/depenses" element={<SofExeDepenses />} />
          <Route
            path="execution/depenses/titres"
            element={<Navigate to="/sof/execution/depenses?onglet=titres" replace />}
          />
          <Route
            path="execution/depenses/titres-natures"
            element={
              <Navigate to="/sof/execution/depenses?onglet=titres-natures" replace />
            }
          />
          <Route
            path="execution/depenses/missions"
            element={<Navigate to="/sof/execution/depenses?onglet=missions" replace />}
          />
          <Route
            path="execution/depenses/hors-ordonnances"
            element={
              <Navigate to="/sof/execution/depenses?onglet=hors-ordonnances" replace />
            }
          />
          <Route path="execution/resume" element={<SofExeResume />} />
          <Route path="execution/analyse-rap" element={<SofExeAnalyseRap />} />
          <Route path="rapports/tableau-de-bord" element={<SofRptTdb />} />
          <Route path="rapports/fiche-srot" element={<SofRptFiche />} />
          <Route path="rapports/dgbfip" element={<SofRptDgbfip />} />
          <Route path="rapports/publications" element={<SofRptPublications />} />
          {/* Pages SOF inconnues → tableau de bord */}
          <Route path="*" element={<Navigate to="/sof" replace />} />
        </Route>
        <Route
          path="/sp"
          element={<ProtectedRoute><SpPage /></ProtectedRoute>}
        >
          <Route index element={<SpDashboard />} />
          <Route path="fiche-matinale" element={<SpFicheMatinale />} />
          <Route path="fiche-matinale/journee/:reference" element={<SpJourneeTresorerie />} />
          <Route path="fiche-matinale/rapprochement-recettes/:reference" element={<SpRapprochement key="recette" type="recette" />} />
          <Route path="fiche-matinale/rapprochement-depenses/:reference" element={<SpRapprochement key="depense" type="depense" />} />
          <Route path="fiche-bleu" element={<SpFicheBleue />} />
          <Route path="fiche-depots" element={<SpFicheDepots />} />
          <Route path="journees-tresorerie" element={<SpJourneesTresorerie />} />
          {/* Ancienne adresse « Archives » : liens et favoris existants. */}
          <Route path="archives" element={<Navigate to="/sp/journees-tresorerie" replace />} />
          <Route path="fiche-execution-conso" element={<SpFicheExecutionConso />} />
          <Route path="audit-journalier" element={<SpAuditJournalier />} />
          <Route path="parametres" element={<SpParametres />} />
          <Route path="utilisateurs" element={<SpUtilisateurs />} />
          <Route path="audit-connexions" element={<SpAuditConnexions />} />
          <Route path="audit-actions" element={<SpAuditActions />} />
          <Route path="mes-actions" element={<SpMesActions />} />
          <Route path="profile" element={<SpProfile />} />
          {/* Pages SP pas encore implémentées → tableau de bord */}
          <Route path="*" element={<Navigate to="/sp" replace />} />
        </Route>
        <Route
          path="/sr"
          element={<ProtectedRoute><SrPage /></ProtectedRoute>}
        >
          <Route index element={<Navigate to="/sr/tableau-de-bord" replace />} />
          <Route path="tableau-de-bord" element={<Generation />} />
          <Route path="generer"    element={<GenererFiche />} />
          <Route path="fiche/:reference" element={<FicheDetailRoute />} />
          <Route path="fiches-depenses" element={<ListeFichesDepot />} />
          <Route path="historique" element={<Historique />} />
          <Route path="profile"    element={<Profile />} />
          <Route path="utilisateurs" element={<UtilisateursSR />} />
          <Route path="audit-connexions" element={<SrAuditConnexions />} />
          <Route path="audit-actions" element={<SrAuditActions />} />
          <Route path="mes-actions" element={<SrMesActions />} />
        </Route>
        <Route
          path="/admin"
          element={<ProtectedRoute><AdminPage /></ProtectedRoute>}
        >
          <Route index element={<AdminDashboard />} />
          <Route path="utilisateurs" element={<AdminUtilisateurs />} />
          <Route path="audit-connexions" element={<AdminAuditConnexions />} />
          <Route path="audit-actions" element={<AdminAuditActions />} />
          <Route path="mes-actions" element={<AdminMesActions />} />
          <Route path="profile" element={<AdminProfile />} />
        </Route>
        <Route path="*" element={<NotFound />} />
      </Routes>
    </Suspense>
  );
}
