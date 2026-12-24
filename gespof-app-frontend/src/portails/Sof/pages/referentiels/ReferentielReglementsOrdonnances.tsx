import { useState, type ReactNode } from "react";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { FlaskConical, Loader2, Pencil, Plus, Power, Trash2 } from "lucide-react";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { BarreOnglets, Chargement, DialogConfirmation, Section, Vide } from "@/portails/Sof/components/traitement-recettes/elements";
import { MenuAutresActions } from "@/portails/Sof/components/traitement-recettes/MenuAutresActions";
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
  MONO,
  PETIT_BOUTON,
  TABLE,
  TD,
  TH,
  erreursChamps,
  messageErreur,
} from "@/portails/Sof/components/traitement-recettes/styles";
import {
  apiReferentielReglements,
  clesReferentielReglements,
  type ReferentielReglements,
  type RegleReglement,
  type ResultatTestReglement,
  type SaisieRegleReglement,
} from "@/portails/Sof/api/referentiels/referentielReglements";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/shared/components/ui/dialog";
import { useAuth } from "@/shared/hooks/use-auth";
import { cn } from "@/shared/lib/utils";

type Onglet = "regles" | "doublons";

const HORS = "HORS";
const LIGNE = "LIGNE";

function PastilleCode({ code }: { code: string }) {
  return (
    <span className="inline-block rounded border border-[#b7dcc9] bg-[#e3f1ea] px-1.5 text-[12px] font-semibold whitespace-nowrap text-[#1e6650]" style={MONO}>
      {code}
    </span>
  );
}

function PastilleHors() {
  return <span className="inline-block rounded-full bg-[#eef0ef] px-2 text-[11.5px] font-semibold whitespace-nowrap text-[#6b7078]">Hors SROT</span>;
}

/** Condition sur la nature, la catégorie et le mode, lue comme une phrase courte. */
function conditionNature(r: RegleReglement): string {
  const morceaux: string[] = [];
  if (r.nature_condition.code === "COMMENCE") morceaux.push(`Commence par ${r.natures.join(", ")}`);
  else if (r.nature_condition.code === "LISTE") morceaux.push(`Est l’une de : ${r.natures.join(", ")}`);
  else morceaux.push("Toutes");
  if (r.categorie_autre_que.length > 0) morceaux.push(`catégorie autre que ${r.categorie_autre_que.join(" ou ")}`);
  if (r.mode_minimum !== null) morceaux.push(`mode de règlement ${r.mode_minimum} et plus`);
  return morceaux.join(" · ");
}

function Resultat({ r }: { r: Pick<RegleReglement, "code_srot" | "libelle_srot" | "motif_hors"> }) {
  return r.code_srot !== null ? (
    <span className="inline-flex items-center gap-1.5">
      <PastilleCode code={r.code_srot} />
      <span>{r.libelle_srot}</span>
    </span>
  ) : (
    <span className="inline-flex items-center gap-1.5">
      <PastilleHors />
      <span>{r.motif_hors}</span>
    </span>
  );
}

function TableRegles({
  regles,
  peutModifier,
  onModifier,
  onBasculer,
  onSupprimer,
}: {
  regles: RegleReglement[];
  peutModifier: boolean;
  onModifier: (r: RegleReglement) => void;
  onBasculer: (r: RegleReglement) => void;
  onSupprimer: (r: RegleReglement) => void;
}) {
  return (
    <div className="overflow-x-auto">
      <table className={TABLE}>
        <thead className={ENTETE}>
          <tr>
            <th className={cn(TH, "w-[70px] text-right")}>Ordre</th>
            <th className={cn(TH, "text-left")}>Exercice</th>
            <th className={cn(TH, "text-left")}>Titre</th>
            <th className={cn(TH, "text-left")}>Nature</th>
            <th className={cn(TH, "text-left")}>Résultat</th>
            <th className={cn(TH, "text-left")}>Note</th>
            <th className={cn(TH, "text-left")}>Statut</th>
            {peutModifier ? <th className={cn(TH, "w-[150px] text-left")}>Actions</th> : null}
          </tr>
        </thead>
        <tbody>
          {regles.map((r) => (
            <tr key={r.id} className={cn(LIGNE_SURVOL, !r.actif && "text-[#8a8f96]")} title={r.phrase}>
              <td className={cn(TD, "text-right")} style={MONO}>
                {r.ordre}
              </td>
              <td className={TD}>{r.exercice.libelle}</td>
              <td className={TD}>{r.titre.libelle}</td>
              <td className={TD}>{conditionNature(r)}</td>
              <td className={TD}>
                <Resultat r={r} />
              </td>
              <td className={cn(TD, "text-[12.5px] text-[#475569]")}>{r.note}</td>
              <td className={TD}>
                {r.actif ? <span className="text-[12px] font-semibold text-[#2e7d4f]">Actif</span> : <span className="text-[12px] text-[#6b7078]">Inactif</span>}
              </td>
              {peutModifier ? (
                <td className={TD}>
                  <div className="flex items-center gap-1.5">
                    <button type="button" className={PETIT_BOUTON} onClick={() => onModifier(r)} aria-label={`Modifier la règle ${r.ordre}`}>
                      <Pencil size={13} />
                      Modifier
                    </button>
                    <MenuAutresActions
                      libelle={`règle ${r.ordre}`}
                      actions={[
                        { id: "basculer", libelle: r.actif ? "Désactiver" : "Activer", icone: Power, executer: () => onBasculer(r) },
                        { id: "supprimer", libelle: "Supprimer", icone: Trash2, executer: () => onSupprimer(r) },
                      ]}
                    />
                  </div>
                </td>
              ) : null}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

function Erreur({ message }: { message: string | null | undefined }) {
  return message ? <span className="text-[12px] font-normal tracking-normal text-[#b91c1c] normal-case">{message}</span> : null;
}

function ChampFormulaire({ libelle, erreur, children, className }: { libelle: string; erreur?: string; children: ReactNode; className?: string }) {
  return (
    <label className={cn(ETIQUETTE, className)}>
      {libelle}
      {children}
      <Erreur message={erreur} />
    </label>
  );
}

const CHAMP_LARGE = cn(CHAMP, "w-full normal-case tracking-normal");

type Formulaire = {
  ordre: string;
  exercice: string;
  titre: string;
  nature_condition: string;
  natures: string;
  categorieFiltre: boolean;
  categorie_autre_que: string;
  modeFiltre: boolean;
  mode_minimum: string;
  resultat: string;
  code_srot: string;
  motif_hors: string;
  note: string;
  actif: boolean;
};

function formulaireDe(r: RegleReglement | null): Formulaire {
  return {
    ordre: r ? String(r.ordre) : "",
    exercice: r?.exercice.code ?? "TOUS",
    titre: r?.titre.code ?? "TOUS",
    nature_condition: r?.nature_condition.code ?? "TOUTES",
    natures: r?.natures.join(", ") ?? "",
    categorieFiltre: (r?.categorie_autre_que.length ?? 0) > 0,
    categorie_autre_que: r?.categorie_autre_que.join(", ") ?? "",
    modeFiltre: r?.mode_minimum != null,
    mode_minimum: r?.mode_minimum != null ? String(r.mode_minimum) : "",
    resultat: r && r.code_srot === null ? HORS : LIGNE,
    code_srot: r?.code_srot ?? "",
    motif_hors: r?.motif_hors ?? "",
    note: r?.note ?? "",
    actif: r?.actif ?? true,
  };
}

function saisieDe(f: Formulaire): SaisieRegleReglement {
  return {
    ordre: f.ordre,
    exercice: f.exercice,
    titre: f.titre,
    nature_condition: f.nature_condition,
    natures: f.nature_condition === "TOUTES" ? "" : f.natures,
    categorie_autre_que: f.categorieFiltre ? f.categorie_autre_que : "",
    mode_minimum: f.modeFiltre ? f.mode_minimum : "",
    code_srot: f.resultat === LIGNE ? f.code_srot : "",
    motif_hors: f.resultat === HORS ? f.motif_hors : "",
    note: f.note,
    actif: f.actif,
  };
}

function DialogRegle({
  regle,
  options,
  onEnregistrer,
  onFermer,
}: {
  regle: RegleReglement | null;
  options: ReferentielReglements["options"];
  onEnregistrer: (saisie: SaisieRegleReglement) => Promise<unknown>;
  onFermer: () => void;
}) {
  const [f, setF] = useState<Formulaire>(() => formulaireDe(regle));
  const [erreurs, setErreurs] = useState<Record<string, string>>({});
  const [erreur, setErreur] = useState<string | null>(null);
  const [enCours, setEnCours] = useState(false);
  const maj = (champ: Partial<Formulaire>) => setF((avant) => ({ ...avant, ...champ }));

  async function enregistrer() {
    setEnCours(true);
    setErreur(null);
    setErreurs({});
    try {
      await onEnregistrer(saisieDe(f));
      onFermer();
    } catch (e) {
      const parChamp = erreursChamps(e);
      setErreurs(parChamp);
      if (Object.keys(parChamp).length === 0) setErreur(messageErreur(e));
      setEnCours(false);
    }
  }

  return (
    <Dialog open onOpenChange={(o) => (o || enCours ? undefined : onFermer())}>
      <DialogContent className={DIALOG}>
        <div className={DIALOG_CORPS}>
          <DialogHeader>
            <DialogTitle>{regle ? `Modifier la règle ${regle.ordre}` : "Nouvelle règle"}</DialogTitle>
            <DialogDescription>Les règles actives sont lues dans l’ordre : la première qui s’applique donne le résultat.</DialogDescription>
          </DialogHeader>
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <ChampFormulaire libelle="Ordre" erreur={erreurs.ordre}>
              <input aria-label="Ordre" className={CHAMP_LARGE} inputMode="numeric" value={f.ordre} onChange={(e) => maj({ ordre: e.target.value })} />
            </ChampFormulaire>
            <ChampFormulaire libelle="Exercice" erreur={erreurs.exercice}>
              <select aria-label="Exercice" className={CHAMP_LARGE} value={f.exercice} onChange={(e) => maj({ exercice: e.target.value })}>
                {options.exercices.map((o) => (
                  <option key={o.code} value={o.code}>
                    {o.libelle}
                  </option>
                ))}
              </select>
            </ChampFormulaire>
            <ChampFormulaire libelle="Titre" erreur={erreurs.titre}>
              <select aria-label="Titre" className={CHAMP_LARGE} value={f.titre} onChange={(e) => maj({ titre: e.target.value })}>
                {options.titres.map((o) => (
                  <option key={o.code} value={o.code}>
                    {o.libelle}
                  </option>
                ))}
              </select>
            </ChampFormulaire>
          </div>
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <ChampFormulaire libelle="Nature" erreur={erreurs.nature_condition}>
              <select aria-label="Condition sur la nature" className={CHAMP_LARGE} value={f.nature_condition} onChange={(e) => maj({ nature_condition: e.target.value })}>
                {options.conditions_nature.map((o) => (
                  <option key={o.code} value={o.code}>
                    {o.libelle}
                  </option>
                ))}
              </select>
            </ChampFormulaire>
            {f.nature_condition !== "TOUTES" ? (
              <ChampFormulaire libelle="Natures (séparées par des virgules)" erreur={erreurs.natures} className="sm:col-span-2">
                <input aria-label="Natures" className={CHAMP_LARGE} placeholder="ex. 661 ou 669101, 664905" value={f.natures} onChange={(e) => maj({ natures: e.target.value })} />
              </ChampFormulaire>
            ) : null}
          </div>
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <ChampFormulaire libelle="Catégorie" erreur={erreurs.categorie_autre_que}>
              <div className="flex gap-2">
                <select
                  aria-label="Condition sur la catégorie"
                  className={cn(CHAMP, "normal-case tracking-normal")}
                  value={f.categorieFiltre ? "AUTRE" : "TOUTES"}
                  onChange={(e) => maj({ categorieFiltre: e.target.value === "AUTRE" })}
                >
                  <option value="TOUTES">Toutes</option>
                  <option value="AUTRE">Autre que</option>
                </select>
                {f.categorieFiltre ? (
                  <input aria-label="Catégories exclues" className={CHAMP_LARGE} placeholder="ex. REG, TPG" value={f.categorie_autre_que} onChange={(e) => maj({ categorie_autre_que: e.target.value })} />
                ) : null}
              </div>
            </ChampFormulaire>
            <ChampFormulaire libelle="Mode de règlement" erreur={erreurs.mode_minimum}>
              <div className="flex gap-2">
                <select
                  aria-label="Condition sur le mode"
                  className={cn(CHAMP, "normal-case tracking-normal")}
                  value={f.modeFiltre ? "MIN" : "TOUS"}
                  onChange={(e) => maj({ modeFiltre: e.target.value === "MIN" })}
                >
                  <option value="TOUS">Tous</option>
                  <option value="MIN">À partir de</option>
                </select>
                {f.modeFiltre ? (
                  <input aria-label="Mode minimum" className={CHAMP_LARGE} inputMode="numeric" placeholder="ex. 700" value={f.mode_minimum} onChange={(e) => maj({ mode_minimum: e.target.value })} />
                ) : null}
              </div>
            </ChampFormulaire>
          </div>
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <ChampFormulaire libelle="Résultat">
              <select aria-label="Résultat" className={CHAMP_LARGE} value={f.resultat} onChange={(e) => maj({ resultat: e.target.value })}>
                <option value={LIGNE}>Ligne SROT</option>
                <option value={HORS}>Hors SROT</option>
              </select>
            </ChampFormulaire>
            {f.resultat === LIGNE ? (
              <ChampFormulaire libelle="Ligne SROT de dépenses" erreur={erreurs.code_srot} className="sm:col-span-2">
                <select aria-label="Ligne SROT" className={CHAMP_LARGE} value={f.code_srot} onChange={(e) => maj({ code_srot: e.target.value })}>
                  <option value="">Choisir…</option>
                  {options.lignes_srot.map((l) => (
                    <option key={l.code} value={l.code}>
                      {l.code} · {l.libelle}
                    </option>
                  ))}
                </select>
              </ChampFormulaire>
            ) : (
              <ChampFormulaire libelle="Motif (obligatoire)" erreur={erreurs.motif_hors} className="sm:col-span-2">
                <input aria-label="Motif hors SROT" className={CHAMP_LARGE} list="motifs-hors-srot" value={f.motif_hors} onChange={(e) => maj({ motif_hors: e.target.value })} />
                <datalist id="motifs-hors-srot">
                  {options.motifs.map((m) => (
                    <option key={m} value={m} />
                  ))}
                </datalist>
              </ChampFormulaire>
            )}
          </div>
          <ChampFormulaire libelle="Note" erreur={erreurs.note}>
            <input aria-label="Note" className={CHAMP_LARGE} placeholder="ex. Testée avant la règle 120" value={f.note} onChange={(e) => maj({ note: e.target.value })} />
          </ChampFormulaire>
          <label className="flex cursor-pointer items-center gap-2.5 text-[13px] font-semibold text-[#334155]">
            <input type="checkbox" className="size-4 accent-[#1e6650]" checked={f.actif} onChange={(e) => maj({ actif: e.target.checked })} />
            Règle active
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

function ResultatTest({ resultat }: { resultat: ResultatTestReglement }) {
  if (resultat.statut === "A_CLASSER" || resultat.regle === null) {
    return (
      <div className="rounded-md border border-[#efbcb7] bg-[#fbe6e4] px-3 py-2 text-[13px] text-[#a3302a]">
        <b>À classer.</b> {resultat.motif}
      </div>
    );
  }
  return (
    <div className="flex flex-col gap-1 rounded-md border border-[#bfe0cb] bg-[#e5f3ea] px-3 py-2 text-[13px] text-[#0f172a]">
      <span className="inline-flex flex-wrap items-center gap-1.5">
        <b>Règle {resultat.regle.ordre}</b> →
        <Resultat r={resultat.regle} />
      </span>
      <span className="text-[12.5px] text-[#475569]">{resultat.regle.phrase}</span>
      {resultat.regle.note ? <span className="text-[12.5px] text-[#475569]">{resultat.regle.note}</span> : null}
    </div>
  );
}

function DialogTester({ categorieParDefaut, onFermer }: { categorieParDefaut: string; onFermer: () => void }) {
  const [ligne, setLigne] = useState({ exercice: "ANT", titre: "", nature: "", categorie: categorieParDefaut, mode: "" });
  const [resultat, setResultat] = useState<ResultatTestReglement | null>(null);
  const [erreur, setErreur] = useState<string | null>(null);
  const [enCours, setEnCours] = useState(false);
  const maj = (champ: Partial<typeof ligne>) => setLigne((avant) => ({ ...avant, ...champ }));

  async function tester() {
    setEnCours(true);
    setErreur(null);
    try {
      setResultat(await apiReferentielReglements.tester(ligne));
    } catch (e) {
      setResultat(null);
      setErreur(messageErreur(e));
    } finally {
      setEnCours(false);
    }
  }

  return (
    <Dialog open onOpenChange={(o) => (o ? undefined : onFermer())}>
      <DialogContent className={DIALOG}>
        <div className={DIALOG_CORPS}>
          <DialogHeader>
            <DialogTitle>Tester une ligne</DialogTitle>
            <DialogDescription>Classe un règlement saisi avec les règles enregistrées et montre la règle qui s’applique.</DialogDescription>
          </DialogHeader>
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <ChampFormulaire libelle="Exercice">
              <select aria-label="Exercice du règlement" className={CHAMP_LARGE} value={ligne.exercice} onChange={(e) => maj({ exercice: e.target.value })}>
                <option value="ANT">Antérieur</option>
                <option value="COURANT">Courant</option>
              </select>
            </ChampFormulaire>
            <ChampFormulaire libelle="Titre">
              <input aria-label="Titre du règlement" className={CHAMP_LARGE} inputMode="numeric" value={ligne.titre} onChange={(e) => maj({ titre: e.target.value })} />
            </ChampFormulaire>
            <ChampFormulaire libelle="Nature">
              <input aria-label="Nature du règlement" className={CHAMP_LARGE} inputMode="numeric" placeholder="ex. 661901" value={ligne.nature} onChange={(e) => maj({ nature: e.target.value })} />
            </ChampFormulaire>
            <ChampFormulaire libelle="Catégorie">
              <input aria-label="Catégorie du règlement" className={CHAMP_LARGE} value={ligne.categorie} onChange={(e) => maj({ categorie: e.target.value })} />
            </ChampFormulaire>
            <ChampFormulaire libelle="Mode de règlement">
              <input aria-label="Mode du règlement" className={CHAMP_LARGE} inputMode="numeric" value={ligne.mode} onChange={(e) => maj({ mode: e.target.value })} />
            </ChampFormulaire>
          </div>
          {resultat ? <ResultatTest resultat={resultat} /> : null}
          {erreur ? (
            <p role="alert" className="m-0 rounded-md border border-[#fecaca] bg-[#fef2f2] px-3 py-2 text-[13px] text-[#b91c1c]">
              {erreur}
            </p>
          ) : null}
        </div>
        <DialogFooter className={DIALOG_PIED}>
          <button type="button" className={BOUTON} onClick={onFermer}>
            Fermer
          </button>
          <button type="button" className={BOUTON_VERT} disabled={enCours} onClick={() => void tester()}>
            {enCours ? <Loader2 size={16} className="animate-spin" /> : <FlaskConical size={16} />}
            Tester
          </button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

function Doublons({ colonnes }: { colonnes: string[] }) {
  return (
    <Section titre="Colonnes comparées" sousTitre="Lecture seule">
      <div className="flex flex-col gap-3 px-4 py-4 text-[13.5px] text-[#334155]">
        <p className="m-0">
          Deux règlements identiques sur ces {colonnes.length} colonnes n’en font qu’un. Le lot importé garde toutes les lignes : la chaîne du mois compte la première et montre les autres
          comme doublons.
        </p>
        <div className="flex flex-wrap gap-1.5">
          {colonnes.map((c) => (
            <span key={c} className="rounded border border-[#d6d6d2] bg-[#fbfbf9] px-2 py-0.5 text-[12px]" style={MONO}>
              {c}
            </span>
          ))}
        </div>
        <p className="m-0 text-[12.5px] text-[#64748b]">Le mode de règlement ne fait pas partie de la liste.</p>
      </div>
    </Section>
  );
}

/**
 * Configuration › Référentiels › Règlements sur ordonnances : règles de classement d'un règlement
 * (la première règle active qui s'applique donne la ligne SROT, ou Hors SROT) et colonnes des doublons.
 */
export default function ReferentielReglementsOrdonnances() {
  const { hasAnyRole } = useAuth();
  const peutModifier = hasAnyRole(["CHEF_SOF"]);
  const queryClient = useQueryClient();
  const [onglet, setOnglet] = useState<Onglet>("regles");
  const [edition, setEdition] = useState<RegleReglement | "nouvelle" | null>(null);
  const [aSupprimer, setASupprimer] = useState<RegleReglement | null>(null);
  const [test, setTest] = useState(false);
  const [erreurAction, setErreurAction] = useState<string | null>(null);

  const requete = useQuery({ queryKey: clesReferentielReglements.tout(), queryFn: ({ signal }) => apiReferentielReglements.obtenir(signal) });
  const donnees = requete.data;
  const rafraichir = () => queryClient.invalidateQueries({ queryKey: clesReferentielReglements.racine });

  async function basculer(r: RegleReglement) {
    setErreurAction(null);
    try {
      await apiReferentielReglements.modifier(r.id, { actif: !r.actif });
      await rafraichir();
    } catch (e) {
      setErreurAction(messageErreur(e));
    }
  }

  // Catégorie proposée dans le testeur : la première catégorie retenue par les règles.
  const categorieParDefaut = donnees?.regles.find((r) => r.categorie_autre_que.length > 0)?.categorie_autre_que[0] ?? "";

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        title="Règlements sur ordonnances"
        description="Règles de classement d’un règlement sur ordonnance, lues dans l’ordre : la première règle active qui s’applique donne la ligne SROT de dépenses, ou Hors SROT avec son motif. Les avances au budget lisent les mêmes règles pour leurs natures budgétaires."
        actions={
          <>
            <button type="button" className={BOUTON} onClick={() => setTest(true)}>
              <FlaskConical size={16} />
              Tester une ligne
            </button>
            {peutModifier ? (
              <button type="button" className={BOUTON_VERT} onClick={() => setEdition("nouvelle")}>
                <Plus size={16} />
                Ajouter
              </button>
            ) : null}
          </>
        }
        onglets={
          <BarreOnglets
            nom="Règlements sur ordonnances"
            onglets={[
              { id: "regles", libelle: donnees ? `Règles de classement (${donnees.regles.length})` : "Règles de classement" },
              { id: "doublons", libelle: "Doublons" },
            ]}
            actif={onglet}
            onChange={setOnglet}
          />
        }
      />
      {erreurAction ? (
        <p role="alert" className="m-0 rounded-md border border-[#fecaca] bg-[#fef2f2] px-3 py-2 text-[13px] text-[#b91c1c]">
          {erreurAction}
        </p>
      ) : null}
      <div role="tabpanel">
        {requete.isPending ? (
          <Chargement />
        ) : !donnees ? (
          <Vide>{requete.error ? messageErreur(requete.error) : "Référentiel indisponible."}</Vide>
        ) : onglet === "regles" ? (
          <Section titre="Règles de classement" sousTitre="Survolez une règle pour la lire comme une phrase. Une règle inactive est grisée et ne s’applique pas.">
            <TableRegles
              regles={donnees.regles}
              peutModifier={peutModifier}
              onModifier={(r) => setEdition(r)}
              onBasculer={(r) => void basculer(r)}
              onSupprimer={(r) => setASupprimer(r)}
            />
          </Section>
        ) : (
          <Doublons colonnes={donnees.doublons.colonnes} />
        )}
      </div>
      {edition !== null && donnees ? (
        <DialogRegle
          regle={edition === "nouvelle" ? null : edition}
          options={donnees.options}
          onEnregistrer={async (saisie) => {
            if (edition === "nouvelle") await apiReferentielReglements.creer(saisie);
            else await apiReferentielReglements.modifier(edition.id, saisie);
            await rafraichir();
          }}
          onFermer={() => setEdition(null)}
        />
      ) : null}
      {aSupprimer ? (
        <DialogConfirmation
          titre={`Supprimer la règle ${aSupprimer.ordre}`}
          description={`${aSupprimer.phrase}. Pour la garder sans qu’elle s’applique, désactivez-la plutôt.`}
          bouton="Supprimer"
          onConfirmer={async () => {
            await apiReferentielReglements.supprimer(aSupprimer.id);
            await rafraichir();
          }}
          onFermer={() => setASupprimer(null)}
        />
      ) : null}
      {test ? <DialogTester categorieParDefaut={categorieParDefaut} onFermer={() => setTest(false)} /> : null}
    </div>
  );
}
