import { useState, type ReactNode } from "react";
import { Link, useSearchParams } from "react-router-dom";
import { useQuery } from "@tanstack/react-query";
import { FileSpreadsheet, Upload } from "lucide-react";
import { toast } from "sonner";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { SofUniteSeg } from "@/portails/Sof/components/SofUniteSeg";
import { ExportExcel } from "@/portails/Sof/components/export/ExportExcel";
import { useContexteRequetesSof } from "@/portails/Sof/hooks/useContexteRequetesSof";
import { useAuth } from "@/shared/hooks/use-auth";
import { cn } from "@/shared/lib/utils";
import { formaterSelonUnite, UNITE_MONTANT_DEFAUT, type UniteMontant } from "@/portails/Sof/lib/unite-montant";
import { PRESENCES, feuilleCategoriesDsi, feuilleEcartsComptes, feuilleEcartsLignes } from "@/portails/Sof/lib/export-correspondants";
import type { ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";
import { optionsControleDsi, useDeciderCorrespondants, type ControleDsi, type SensCompte } from "@/portails/Sof/api/recettes/traitement-correspondants";
import { DialogImportDsi } from "@/portails/Sof/components/recettes-correspondants/DialogImportDsi";
import { MOIS, SENS, libelleSens, nomMois } from "@/portails/Sof/components/recettes-correspondants/commun";
import { BarreOnglets, Chargement, DialogConfirmation, Liste, Pagination, Section, Vide } from "@/portails/Sof/components/traitement-recettes/elements";
import {
  BOUTON,
  ENTETE,
  LIGNE_SURVOL,
  MONO,
  PETIT_BOUTON,
  TABLE,
  TD,
  TH,
  dateHeureFr,
  messageErreur,
  nul,
} from "@/portails/Sof/components/traitement-recettes/styles";

type Onglet = "lignes" | "comptes" | "categories";
type CategorieDifferente = ControleDsi["categories"][number];

const COULEUR_ECART = "font-semibold text-[#b45309]";

/**
 * Recettes › Correspondants › Contrôle fichier DSI : la chaîne comparée au dernier fichier DSI importé
 * de l'exercice. Contrôle seulement : rien n'est bloqué, et rien n'est corrigé sans une décision.
 */
export default function ControleDsiCorrespondants() {
  const contexte = useContexteRequetesSof();
  const { hasAnyRole } = useAuth();
  const [importOuvert, setImportOuvert] = useState(false);
  const [parametres, setParametres] = useSearchParams();
  const [unite, setUnite] = useState<UniteMontant>(UNITE_MONTANT_DEFAUT);
  const [sens, setSens] = useState<SensCompte>();
  const [mois, setMois] = useState<number>();
  const requete = useQuery(optionsControleDsi(contexte));
  const donnees = requete.data && requete.data.message === null ? requete.data : null;

  const onglets: Array<{ id: Onglet; libelle: string }> = [
    { id: "lignes", libelle: "Par ligne SROT" },
    { id: "comptes", libelle: `Comptes en écart (${donnees?.comptes.length ?? 0})` },
    { id: "categories", libelle: `Catégories différentes (${donnees?.categories.length ?? 0})` },
  ];
  const onglet = onglets.find((o) => o.id === parametres.get("onglet"))?.id ?? "lignes";

  const garder = <T extends { sens: SensCompte; mois: number }>(lignes: T[]) =>
    lignes.filter((l) => (sens === undefined || l.sens === sens) && (mois === undefined || l.mois === mois));
  /** Un autre filtre remonte la liste, à sa première page. */
  const cle = `${sens}|${mois}`;
  const filtres = (
    <>
      <Liste libelle="Sens" valeur={sens} options={SENS} onChange={(s) => setSens(s as SensCompte | undefined)} />
      <Liste
        libelle="Mois"
        valeur={mois ? String(mois) : undefined}
        options={MOIS.slice(0, donnees?.mois ?? 12).map((m, i) => ({ valeur: String(i + 1), libelle: m }))}
        onChange={(m) => setMois(m ? Number(m) : undefined)}
      />
    </>
  );

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        title="Contrôle fichier DSI"
        description={`Exercice ${requete.data?.annee ?? "…"} : montants de GESPOF comparés au fichier des correspondants de la DSI.`}
        actions={
          <div className="flex flex-wrap items-end gap-3">
            <Link className={BOUTON} to="/sof/imports/services/correspondants">
              <FileSpreadsheet size={16} />
              Fichiers importés
            </Link>
            {hasAnyRole(["CHEF_SOF"]) ? (
              <button type="button" className={BOUTON} disabled={contexte.periodeId === null} onClick={() => setImportOuvert(true)}>
                <Upload size={16} />
                Importer
              </button>
            ) : null}
            <ExportExcel
              titre="Contrôle fichier DSI"
              fichier={`Controle-DSI-Correspondants-${donnees?.annee ?? ""}`}
              note="Montants en FCFA. Écart = chaîne moins fichier DSI."
              feuilles={
                donnees
                  ? [
                      { id: "lignes", libelle: "Par ligne SROT", lignes: () => feuilleEcartsLignes(donnees) },
                      { id: "comptes", libelle: "Comptes en écart", lignes: () => feuilleEcartsComptes(donnees) },
                      { id: "categories", libelle: "Catégories différentes", lignes: () => feuilleCategoriesDsi(donnees) },
                    ]
                  : []
              }
            />
          </div>
        }
        onglets={
          donnees ? (
            <BarreOnglets
              nom="Contrôle du fichier DSI"
              onglets={onglets}
              actif={onglet}
              onChange={(id) => {
                const p = new URLSearchParams(parametres);
                p.set("onglet", id);
                setParametres(p, { replace: true });
              }}
              fin={<SofUniteSeg value={unite} onChange={setUnite} />}
            />
          ) : undefined
        }
      />

      {requete.data && requete.data.fichiers.length > 0 ? (
        <div className="flex flex-wrap items-center gap-x-5 gap-y-1 rounded-lg border border-[#e2e8f0] bg-white px-4 py-2.5 text-[12.5px] text-[#475569]">
          {requete.data.fichiers.map((f) => (
            <span key={f.sens}>
              <span className="font-semibold text-[#0f172a]">{libelleSens(f.sens)}</span> : {f.fichier ?? "fichier sans nom"}, importé le{" "}
              {dateHeureFr(f.importe_le)}
            </span>
          ))}
        </div>
      ) : null}

      {requete.isPending ? (
        <Chargement />
      ) : requete.isError ? (
        <Vide>{messageErreur(requete.error)}</Vide>
      ) : !donnees ? (
        <Vide>{requete.data.message}</Vide>
      ) : (
        <div role="tabpanel">
          {onglet === "lignes" ? (
            <EcartsLignes key={cle} lignes={garder(donnees.lignes)} unite={unite} filtres={filtres} />
          ) : onglet === "comptes" ? (
            <EcartsComptes key={cle} lignes={garder(donnees.comptes)} identiques={donnees.comptes_identiques ?? 0} unite={unite} filtres={filtres} />
          ) : (
            <CategoriesDifferentes contexte={contexte} lignes={donnees.categories} />
          )}
        </div>
      )}

      {importOuvert && contexte.periodeId !== null ? (
        <DialogImportDsi
          periodeId={contexte.periodeId}
          mois={`${nomMois(Number(contexte.periode?.slice(5, 7)))} ${contexte.periode?.slice(0, 4)}`}
          onFermer={() => setImportOuvert(false)}
        />
      ) : null}
    </div>
  );
}

/** Tranche d'une liste déjà chargée, et sa barre de pagination. */
function usePages<T>(lignes: T[], libelle: string) {
  const [page, setPage] = useState(1);
  const [parPage, setParPage] = useState(25);
  const pages = Math.max(1, Math.ceil(lignes.length / parPage));
  const courante = Math.min(page, pages);
  return {
    tranche: lignes.slice((courante - 1) * parPage, courante * parPage),
    barre: (
      <Pagination
        page={courante}
        pages={pages}
        total={lignes.length}
        parPage={parPage}
        chargement={false}
        libelle={libelle}
        onPage={setPage}
        onParPage={(n) => {
          setParPage(n);
          setPage(1);
        }}
      />
    ),
  };
}

function EcartsLignes({ lignes, unite, filtres }: { lignes: ControleDsi["lignes"]; unite: UniteMontant; filtres: ReactNode }) {
  const [tout, setTout] = useState(false);
  const { tranche, barre } = usePages(tout ? lignes : lignes.filter((l) => !nul(l.ecart)), "ligne(s)");
  return (
    <Section
      titre="Par ligne SROT et par mois"
      sousTitre="Écart = chaîne moins fichier DSI."
      outils={
        <>
          <label className="flex h-[34px] cursor-pointer items-center gap-2 text-[13px] text-[#334155]">
            <input type="checkbox" className="size-4 accent-[#1e6650]" checked={tout} onChange={(e) => setTout(e.target.checked)} />
            Montrer aussi les lignes sans écart
          </label>
          {filtres}
        </>
      }
    >
      <Tableau
        entetes={["Sens", "Ligne SROT", "Mois", "Chaîne", "Fichier DSI", "Écart"]}
        droite={[3, 4, 5]}
        vide={lignes.length === 0 ? "Aucun montant à comparer." : "Aucun écart : la chaîne et le fichier DSI sont d’accord."}
      >
        {tranche.map((l) => (
          <tr key={`${l.sens}|${l.ligne_srot}|${l.mois}`} className={LIGNE_SURVOL}>
            <td className={TD}>{libelleSens(l.sens)}</td>
            <td className={cn(TD, "font-semibold text-[#1e6650]")}>{l.ligne_srot}</td>
            <td className={TD}>{MOIS[l.mois - 1]}</td>
            <Montant valeur={l.chaine} unite={unite} />
            <Montant valeur={l.dsi} unite={unite} />
            <Montant valeur={l.ecart} unite={unite} className={nul(l.ecart) ? undefined : COULEUR_ECART} />
          </tr>
        ))}
      </Tableau>
      {barre}
    </Section>
  );
}

function EcartsComptes({
  lignes,
  identiques,
  unite,
  filtres,
}: {
  lignes: ControleDsi["comptes"];
  identiques: number;
  unite: UniteMontant;
  filtres: ReactNode;
}) {
  const { tranche, barre } = usePages(lignes, "écart(s)");
  return (
    <Section
      titre="Comptes en écart"
      sousTitre={`${identiques.toLocaleString("fr-FR")} montant(s) identique(s) dans l’exercice, non listés.`}
      outils={filtres}
    >
      <Tableau
        entetes={["Sens", "Compte", "Mois", "Chaîne", "Fichier DSI", "Écart", "Raison"]}
        droite={[3, 4, 5]}
        vide="Aucun compte en écart."
      >
        {tranche.map((c) => (
          <tr key={`${c.sens}|${c.compte}|${c.mois}`} className={LIGNE_SURVOL}>
            <td className={TD}>{libelleSens(c.sens)}</td>
            <td className={TD} style={MONO}>
              {c.compte}
            </td>
            <td className={TD}>{MOIS[c.mois - 1]}</td>
            <Montant valeur={c.chaine} unite={unite} />
            <Montant valeur={c.dsi} unite={unite} />
            <Montant valeur={c.ecart} unite={unite} className={COULEUR_ECART} />
            <td className={TD}>{PRESENCES[c.presence]}</td>
          </tr>
        ))}
      </Tableau>
      {barre}
    </Section>
  );
}

/** Comptes dont la catégorie n'est pas celle du fichier DSI : le chef SOF peut prendre celle du fichier. */
function CategoriesDifferentes({ contexte, lignes }: { contexte: ContexteRequetesSof; lignes: CategorieDifferente[] }) {
  const { hasAnyRole } = useAuth();
  const estChef = hasAnyRole(["CHEF_SOF"]);
  const decider = useDeciderCorrespondants(contexte);
  const [choisie, setChoisie] = useState<CategorieDifferente | null>(null);
  const { tranche, barre } = usePages(lignes, "compte(s)");
  return (
    <Section titre="Catégories différentes" sousTitre="Catégorie du référentiel et catégorie du fichier DSI, pour un même compte.">
      <Tableau entetes={["Compte", "Référentiel", "Fichier DSI", ...(estChef ? ["Action"] : [])]} vide="Toutes les catégories sont identiques.">
        {tranche.map((c) => (
          <tr key={c.compte} className={LIGNE_SURVOL}>
            <td className={TD} style={MONO}>
              {c.compte}
            </td>
            <td className={TD}>{c.referentiel ?? <span className="text-[#b45309]">Absent du référentiel</span>}</td>
            <td className={TD}>{c.dsi}</td>
            {estChef ? (
              <td className={TD}>
                <button
                  type="button"
                  aria-label={`Prendre la catégorie DSI pour ${c.compte}`}
                  className={PETIT_BOUTON}
                  disabled={decider.isPending}
                  onClick={() => setChoisie(c)}
                >
                  Prendre la catégorie DSI
                </button>
              </td>
            ) : null}
          </tr>
        ))}
      </Tableau>
      {barre}
      {choisie ? (
        <DialogConfirmation
          titre={`Passer ${choisie.compte} dans « ${choisie.dsi} » ?`}
          description={`${choisie.referentiel ? `Le référentiel le classe aujourd’hui dans « ${choisie.referentiel} ».` : "Le compte sera ajouté au référentiel."} Sa ligne SROT peut changer pour les mois non clôturés.`}
          bouton="Prendre la catégorie DSI"
          onConfirmer={async () => {
            toast.success((await decider.mutateAsync({ action: "categorie_dsi", compte: choisie.compte, categorie: choisie.dsi })).message);
          }}
          onFermer={() => setChoisie(null)}
        />
      ) : null}
    </Section>
  );
}

function Tableau({ entetes, droite = [], vide, children }: { entetes: string[]; droite?: number[]; vide: string; children: ReactNode[] }) {
  return (
    <div className="overflow-x-auto">
      <table className={cn(TABLE, "min-w-[760px]")}>
        <thead>
          <tr className={ENTETE}>
            {entetes.map((titre, i) => (
              <th key={titre} className={cn(TH, droite.includes(i) ? "text-right" : "text-left")}>
                {titre}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {children.length > 0 ? (
            children
          ) : (
            <tr>
              <td colSpan={entetes.length} className={cn(TD, "py-8 text-center text-[#64748b]")}>
                {vide}
              </td>
            </tr>
          )}
        </tbody>
      </table>
    </div>
  );
}

function Montant({ valeur, unite, className }: { valeur: string | null; unite: UniteMontant; className?: string }) {
  return (
    <td className={cn(TD, "text-right whitespace-nowrap", className)} style={MONO}>
      {valeur === null ? <span className="text-[#94a3b8]">—</span> : formaterSelonUnite(valeur, unite)}
    </td>
  );
}
