import { useState, type ReactNode } from "react";
import { Link } from "react-router-dom";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { FlaskConical, Loader2, Pencil, Plus, Trash2 } from "lucide-react";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { BarreOnglets, Chargement, DialogConfirmation, Section, Vide } from "@/portails/Sof/components/traitement-recettes/elements";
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
  apiReferentielAvancesBudget,
  clesReferentielAvancesBudget,
  type CoteNatureAvance,
  type ExerciceAvance,
  type NatureAvance,
  type ReferentielAvancesBudget as Referentiel,
  type ResultatTestAvance,
  type SaisieNatureAvance,
  type TitreGrandeNature,
} from "@/portails/Sof/api/referentiels/referentielAvancesBudget";
import { useContexteRequetesSof } from "@/portails/Sof/hooks/useContexteRequetesSof";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/shared/components/ui/dialog";
import { useAuth } from "@/shared/hooks/use-auth";
import { cn } from "@/shared/lib/utils";

type Onglet = "exercice" | "natures2" | "natures6" | "titre";

const ONGLETS: Array<{ id: Onglet; libelle: string }> = [
  { id: "exercice", libelle: "Exercice de l’avance" },
  { id: "natures2", libelle: "Natures à 2 chiffres" },
  { id: "natures6", libelle: "Natures à 6 chiffres" },
  { id: "titre", libelle: "Titre budgétaire" },
];

const PAGE_REGLEMENTS = "/sof/referentiels/reglements-ordonnances";
const CHAMP_LARGE = cn(CHAMP, "w-full normal-case tracking-normal");
const LIBELLES_FAMILLES: Record<string, string> = { "4701-5": "avances de l’État", "4706-1": "avances des postes comptables" };

function PastilleCode({ code }: { code: string }) {
  return (
    <span className="inline-block rounded border border-[#b7dcc9] bg-[#e3f1ea] px-1.5 text-[12px] font-semibold whitespace-nowrap text-[#1e6650]" style={MONO}>
      {code}
    </span>
  );
}

function HorsSrot({ motif }: { motif: string | null }) {
  return (
    <span className="inline-flex flex-wrap items-center gap-1.5">
      <span className="rounded-full bg-[#efefec] px-2 py-0.5 text-[11.5px] font-semibold whitespace-nowrap text-[#6b7078]">Hors SROT</span>
      <span className="text-[12.5px] text-[#6b7078] italic">{motif}</span>
    </span>
  );
}

function Cote({ cote }: { cote: CoteNatureAvance }) {
  return cote.code_srot ? (
    <span title={cote.libelle_srot ?? undefined}>
      <PastilleCode code={cote.code_srot} />
    </span>
  ) : (
    <HorsSrot motif={cote.motif} />
  );
}

function Erreur({ message }: { message?: string }) {
  return message ? <span className="text-[12px] font-normal tracking-normal text-[#b91c1c] normal-case">{message}</span> : null;
}

function ChampFormulaire({ libelle, erreur, children }: { libelle: string; erreur?: string; children: ReactNode }) {
  return (
    <label className={ETIQUETTE}>
      {libelle}
      {children}
      <Erreur message={erreur} />
    </label>
  );
}

/** Dialogue générique : enregistre, garde les erreurs de champ, se ferme en cas de succès. */
function DialogFormulaire({
  titre,
  description,
  onEnregistrer,
  onFermer,
  children,
}: {
  titre: string;
  description: string;
  onEnregistrer: () => Promise<unknown>;
  onFermer: () => void;
  children: (erreurs: Record<string, string>) => ReactNode;
}) {
  const [erreurs, setErreurs] = useState<Record<string, string>>({});
  const [erreur, setErreur] = useState<string | null>(null);
  const [enCours, setEnCours] = useState(false);

  async function enregistrer() {
    setEnCours(true);
    setErreurs({});
    setErreur(null);
    try {
      await onEnregistrer();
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
            <DialogTitle>{titre}</DialogTitle>
            <DialogDescription>{description}</DialogDescription>
          </DialogHeader>
          {children(erreurs)}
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

/** Choix d'une ligne SROT, ou hors SROT avec un motif, pour un exercice d'avance. */
function ChoixCote({
  libelle,
  code,
  motif,
  erreurCode,
  erreurMotif,
  options,
  onCode,
  onMotif,
}: {
  libelle: string;
  code: string;
  motif: string;
  erreurCode?: string;
  erreurMotif?: string;
  options: Referentiel["options"];
  onCode: (v: string) => void;
  onMotif: (v: string) => void;
}) {
  return (
    <div className="flex flex-col gap-2 rounded-md border border-[#e2e8f0] p-3">
      <ChampFormulaire libelle={libelle} erreur={erreurCode}>
        <select aria-label={libelle} className={CHAMP_LARGE} value={code} onChange={(e) => onCode(e.target.value)}>
          <option value="">Hors SROT</option>
          {options.lignes_srot.map((l) => (
            <option key={l.code} value={l.code}>
              {l.code} · {l.libelle}
            </option>
          ))}
        </select>
      </ChampFormulaire>
      {code === "" ? (
        <ChampFormulaire libelle="Motif hors SROT (obligatoire)" erreur={erreurMotif}>
          <input aria-label={`Motif · ${libelle}`} className={CHAMP_LARGE} value={motif} onChange={(e) => onMotif(e.target.value)} />
        </ChampFormulaire>
      ) : null}
    </div>
  );
}

function DialogNature({
  nature,
  options,
  onEnregistrer,
  onFermer,
}: {
  nature: NatureAvance | null;
  options: Referentiel["options"];
  onEnregistrer: (saisie: SaisieNatureAvance) => Promise<unknown>;
  onFermer: () => void;
}) {
  const [natures, setNatures] = useState(nature?.natures.join(", ") ?? "");
  const [codeEx, setCodeEx] = useState(nature?.exercice.code_srot ?? "");
  const [motifEx, setMotifEx] = useState(nature?.exercice.motif ?? "");
  const [codeAnt, setCodeAnt] = useState(nature?.anterieure.code_srot ?? "");
  const [motifAnt, setMotifAnt] = useState(nature?.anterieure.motif ?? "");
  const [titre, setTitre] = useState(nature?.titre_budgetaire ?? 0);
  const [actif, setActif] = useState(nature?.actif ?? true);
  return (
    <DialogFormulaire
      titre={nature ? `Modifier la nature ${nature.libelle}` : "Nouvelle nature à 2 chiffres"}
      description="Ligne SROT selon l’exercice de l’avance, ou hors SROT avec un motif. Laissez la nature vide pour les règlements sans nature."
      onEnregistrer={() =>
        onEnregistrer({ natures, code_exercice: codeEx, motif_exercice: motifEx, code_anterieure: codeAnt, motif_anterieure: motifAnt, titre_budgetaire: titre, actif })
      }
      onFermer={onFermer}
    >
      {(erreurs) => (
        <div className="flex flex-col gap-3">
          <ChampFormulaire libelle="Natures (2 chiffres, séparées par des virgules)" erreur={erreurs.natures}>
            <input aria-label="Natures" className={CHAMP_LARGE} placeholder="ex. 54, 55 ; vide : nature absente" value={natures} onChange={(e) => setNatures(e.target.value)} />
          </ChampFormulaire>
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <ChoixCote
              libelle="Avance de l’exercice"
              code={codeEx}
              motif={motifEx}
              erreurCode={erreurs.code_exercice}
              erreurMotif={erreurs.motif_exercice}
              options={options}
              onCode={setCodeEx}
              onMotif={setMotifEx}
            />
            <ChoixCote
              libelle="Avance antérieure"
              code={codeAnt}
              motif={motifAnt}
              erreurCode={erreurs.code_anterieure}
              erreurMotif={erreurs.motif_anterieure}
              options={options}
              onCode={setCodeAnt}
              onMotif={setMotifAnt}
            />
          </div>
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <ChampFormulaire libelle="Titre budgétaire (si le titre vaut 0)" erreur={erreurs.titre_budgetaire}>
              <select aria-label="Titre budgétaire" className={CHAMP_LARGE} value={titre} onChange={(e) => setTitre(Number(e.target.value))}>
                {options.titres.map((t) => (
                  <option key={t.code} value={t.code}>
                    {t.code} · {t.libelle}
                  </option>
                ))}
              </select>
            </ChampFormulaire>
            <label className="flex items-center gap-2 self-end pb-2 text-[13px] text-[#334155]">
              <input type="checkbox" className="size-4 accent-[#1e6650]" checked={actif} onChange={(e) => setActif(e.target.checked)} />
              Active
            </label>
          </div>
        </div>
      )}
    </DialogFormulaire>
  );
}

function DialogTitre({
  titre,
  options,
  onEnregistrer,
  onFermer,
}: {
  titre: TitreGrandeNature;
  options: Referentiel["options"];
  onEnregistrer: (saisie: { titre_avance: number; titre_credit_delegue: number }) => Promise<unknown>;
  onFermer: () => void;
}) {
  const [avance, setAvance] = useState(titre.titre_avance.code);
  const [cdel, setCdel] = useState(titre.titre_credit_delegue.code);
  const liste = (valeur: number, onChange: (v: number) => void, libelle: string) => (
    <select aria-label={libelle} className={CHAMP_LARGE} value={valeur} onChange={(e) => onChange(Number(e.target.value))}>
      {options.titres.map((t) => (
        <option key={t.code} value={t.code}>
          {t.code} · {t.libelle}
        </option>
      ))}
    </select>
  );
  return (
    <DialogFormulaire
      titre={`Grande nature ${titre.libelle}`}
      description="Titre budgétaire d’une avance et d’un crédit délégué pour cette grande nature."
      onEnregistrer={() => onEnregistrer({ titre_avance: avance, titre_credit_delegue: cdel })}
      onFermer={onFermer}
    >
      {(erreurs) => (
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <ChampFormulaire libelle="Titre (avance)" erreur={erreurs.titre_avance}>
            {liste(avance, setAvance, "Titre (avance)")}
          </ChampFormulaire>
          <ChampFormulaire libelle="Titre (crédit délégué)" erreur={erreurs.titre_credit_delegue}>
            {liste(cdel, setCdel, "Titre (crédit délégué)")}
          </ChampFormulaire>
        </div>
      )}
    </DialogFormulaire>
  );
}

function OngletExercice({ ref_ }: { ref_: Referentiel }) {
  const ex = ref_.exercice;
  return (
    <div className="flex flex-col gap-[18px]">
      <div className="rounded-lg border border-[#e3d47a] bg-[#fff8c5] px-4 py-3 text-[13.5px] text-[#1f2328]" data-testid="regle-exercice">
        {ex ? (
          <span>
            Exercice <b>{ex.annee}</b> : une avance est <b>de l’exercice</b> si son compte finit par <b style={MONO}>{ex.deux_chiffres}</b> (4701-5{ex.deux_chiffres}). Sinon, elle est
            antérieure.
          </span>
        ) : (
          <span>Aucun exercice pour la période de la barre du haut.</span>
        )}
      </div>
      <Section titre="Familles de comptes lues" sousTitre="Deux lots IG, réunis avant le calcul. Lecture seule : comptes d’extraction.">
        <table className={TABLE}>
          <thead className={ENTETE}>
            <tr>
              <th className={cn(TH, "text-left")}>Famille de comptes</th>
              <th className={cn(TH, "text-left")}>Extraction</th>
              <th className={cn(TH, "text-left")}>Lot</th>
            </tr>
          </thead>
          <tbody>
            {ref_.familles.map((f) => (
              <tr key={f.compte} className={LIGNE_SURVOL}>
                <td className={TD}>
                  <span style={MONO}>{f.prefixe}</span> · {LIBELLES_FAMILLES[f.compte] ?? f.compte}
                </td>
                <td className={TD}>IG · dépenses · numéraire et bancaire</td>
                <td className={TD} style={MONO}>
                  {f.lot}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </Section>
    </div>
  );
}

function OngletNatures2({
  ref_,
  peutModifier,
  onAjouter,
  onModifier,
  onSupprimer,
}: {
  ref_: Referentiel;
  peutModifier: boolean;
  onAjouter: () => void;
  onModifier: (n: NatureAvance) => void;
  onSupprimer: (n: NatureAvance) => void;
}) {
  return (
    <Section
      titre="Natures à 2 chiffres"
      sousTitre="Ligne SROT selon l’exercice de l’avance. Une nature à 2 chiffres absente d’ici est « à classer »."
      outils={
        peutModifier ? (
          <button type="button" className={BOUTON_VERT} onClick={onAjouter}>
            <Plus size={16} />
            Ajouter
          </button>
        ) : null
      }
    >
      <table className={TABLE}>
        <thead className={ENTETE}>
          <tr>
            <th className={cn(TH, "text-left")}>Nature</th>
            <th className={cn(TH, "text-left")}>Avance de l’exercice</th>
            <th className={cn(TH, "text-left")}>Avance antérieure</th>
            <th className={cn(TH, "text-left")}>Titre budgétaire</th>
            {peutModifier ? <th className={cn(TH, "text-left")}>Actions</th> : null}
          </tr>
        </thead>
        <tbody>
          {ref_.natures.map((n) => (
            <tr key={n.id} className={cn(LIGNE_SURVOL, !n.actif && "opacity-60")} data-testid="nature-avance">
              <td className={TD} style={MONO}>
                {n.libelle}
                {!n.actif ? <span className="ml-1.5 text-[11.5px] text-[#92400e]">(inactive)</span> : null}
              </td>
              <td className={TD}>
                <Cote cote={n.exercice} />
              </td>
              <td className={TD}>
                <Cote cote={n.anterieure} />
              </td>
              <td className={TD}>{n.titre_budgetaire === 0 ? "—" : n.titre_budgetaire}</td>
              {peutModifier ? (
                <td className={TD}>
                  <div className="flex gap-1.5">
                    <button type="button" className={PETIT_BOUTON} onClick={() => onModifier(n)} aria-label={`Modifier la nature ${n.libelle}`}>
                      <Pencil size={13} /> Modifier
                    </button>
                    <button type="button" className={cn(PETIT_BOUTON, "text-[#b91c1c]")} onClick={() => onSupprimer(n)} aria-label={`Supprimer la nature ${n.libelle}`}>
                      <Trash2 size={13} />
                    </button>
                  </div>
                </td>
              ) : null}
            </tr>
          ))}
        </tbody>
      </table>
      <p className="m-0 border-t border-[#e2e8f0] px-4 py-2 text-[12.5px] text-[#64748b]">
        Les natures à 6 chiffres de la macro (653104, 611102, 619101, 613201, 613209) ne sont pas reprises : une nature à 6 chiffres passe par les règles des règlements, elles
        n’étaient jamais atteintes. Ainsi 653104 (AK1 dans la macro) irait en AK2 (titre 6).
      </p>
    </Section>
  );
}

function OngletNatures6({ ref_ }: { ref_: Referentiel }) {
  const [exercice, setExercice] = useState<ExerciceAvance>("ANTERIEURE");
  const [nature, setNature] = useState("");
  const [resultat, setResultat] = useState<ResultatTestAvance | null>(null);
  const [erreur, setErreur] = useState<string | null>(null);
  const [enCours, setEnCours] = useState(false);

  async function tester() {
    setEnCours(true);
    setErreur(null);
    try {
      setResultat(await apiReferentielAvancesBudget.tester(exercice, nature));
    } catch (e) {
      setResultat(null);
      setErreur(Object.values(erreursChamps(e))[0] ?? messageErreur(e));
    } finally {
      setEnCours(false);
    }
  }

  return (
    <div className="flex flex-col gap-[18px]">
      <p className="m-0 text-[13.5px] text-[#334155]">
        Une nature à 6 chiffres est classée par les règles des <b>Règlements sur ordonnances</b> (catégorie REG), avec l’exercice de l’avance et le titre de l’onglet « Titre
        budgétaire ».{" "}
        <Link className="font-semibold text-[#1e6650] underline" to={PAGE_REGLEMENTS}>
          Ouvrir le référentiel
        </Link>
      </p>
      <Section titre="Tester une nature" sousTitre="Titre, règle appliquée et ligne SROT.">
        <div className="flex flex-wrap items-end gap-3 px-4 py-3">
          <label className={ETIQUETTE}>
            Exercice de l’avance
            <select aria-label="Exercice de l’avance" className={CHAMP} value={exercice} onChange={(e) => setExercice(e.target.value as ExerciceAvance)}>
              {ref_.options.exercices.map((o) => (
                <option key={o.code} value={o.code}>
                  {o.libelle}
                </option>
              ))}
            </select>
          </label>
          <label className={ETIQUETTE}>
            Nature
            <input aria-label="Nature à tester" className={CHAMP} inputMode="numeric" placeholder="ex. 602504" value={nature} onChange={(e) => setNature(e.target.value)} />
          </label>
          <button type="button" className={BOUTON_VERT} disabled={enCours} onClick={() => void tester()}>
            {enCours ? <Loader2 size={16} className="animate-spin" /> : <FlaskConical size={16} />}
            Tester
          </button>
        </div>
        {erreur ? (
          <p role="alert" className="m-0 border-t border-[#e2e8f0] px-4 py-2 text-[13px] text-[#b91c1c]">
            {erreur}
          </p>
        ) : null}
        {resultat ? (
          <dl className="m-0 grid grid-cols-[180px_1fr] gap-x-4 gap-y-1.5 border-t border-[#e2e8f0] px-4 py-3 text-[13px]" data-testid="resultat-test">
            <dt className="text-[#64748b]">Titre</dt>
            <dd className="m-0">
              Grande nature {String(resultat.grande_nature).padStart(2, "0")} → {resultat.titre.code} · {resultat.titre.libelle}
            </dd>
            <dt className="text-[#64748b]">Règle</dt>
            <dd className="m-0">
              {resultat.source === "NATURES" ? "Natures à 2 chiffres" : resultat.regle ? `Règle ${resultat.regle.ordre} : ${resultat.regle.phrase}` : "Aucune règle des règlements"}
            </dd>
            <dt className="text-[#64748b]">Résultat</dt>
            <dd className="m-0">
              {resultat.code_srot ? (
                <span className="inline-flex items-center gap-1.5">
                  <PastilleCode code={resultat.code_srot} /> {resultat.libelle_srot}
                </span>
              ) : resultat.a_classer ? (
                <span className="font-semibold text-[#92400e]">À classer · {resultat.motif}</span>
              ) : (
                <HorsSrot motif={resultat.motif} />
              )}
            </dd>
            <dt className="text-[#64748b]">Titre budgétaire</dt>
            <dd className="m-0">{resultat.titre_budgetaire}</dd>
          </dl>
        ) : null}
      </Section>
    </div>
  );
}

function OngletTitre({ ref_, peutModifier, onModifier }: { ref_: Referentiel; peutModifier: boolean; onModifier: (t: TitreGrandeNature) => void }) {
  return (
    <Section titre="Titre budgétaire selon la grande nature" sousTitre="Seule grille de titre de GESPOF : le référentiel « Crédits délégués » l’affiche en lecture seule.">
      <table className={TABLE}>
        <thead className={ENTETE}>
          <tr>
            <th className={cn(TH, "text-left")}>Grande nature</th>
            <th className={cn(TH, "text-left")}>Titre (avance)</th>
            <th className={cn(TH, "text-left")}>Titre (crédit délégué)</th>
            {peutModifier ? <th className={cn(TH, "text-left")}>Action</th> : null}
          </tr>
        </thead>
        <tbody>
          {ref_.titres.map((t) => (
            <tr key={t.id} className={LIGNE_SURVOL} data-testid="titre-grande-nature">
              <td className={TD} style={MONO}>
                {t.libelle}
              </td>
              <td className={cn(TD, t.titre_avance.code !== t.titre_credit_delegue.code && "font-semibold")}>
                {t.titre_avance.code} · {t.titre_avance.libelle}
              </td>
              <td className={cn(TD, t.titre_avance.code !== t.titre_credit_delegue.code && "font-semibold")}>
                {t.titre_credit_delegue.code} · {t.titre_credit_delegue.libelle}
              </td>
              {peutModifier ? (
                <td className={TD}>
                  <button type="button" className={PETIT_BOUTON} onClick={() => onModifier(t)} aria-label={`Modifier la grande nature ${t.libelle}`}>
                    <Pencil size={13} /> Modifier
                  </button>
                </td>
              ) : null}
            </tr>
          ))}
        </tbody>
      </table>
    </Section>
  );
}

/**
 * Configuration › Référentiels › Avances au budget : exercice d'une avance, natures à 2 chiffres,
 * natures à 6 chiffres (règles des règlements, « Tester »), grille du titre budgétaire.
 */
export default function ReferentielAvancesBudget() {
  const { hasAnyRole } = useAuth();
  const peutModifier = hasAnyRole(["CHEF_SOF"]);
  const contexte = useContexteRequetesSof();
  const annee = contexte.fin ? Number(contexte.fin.slice(0, 4)) : null;
  const queryClient = useQueryClient();
  const [onglet, setOnglet] = useState<Onglet>("exercice");
  const [nature, setNature] = useState<NatureAvance | "nouvelle" | null>(null);
  const [aSupprimer, setASupprimer] = useState<NatureAvance | null>(null);
  const [titre, setTitre] = useState<TitreGrandeNature | null>(null);

  const requete = useQuery({ queryKey: clesReferentielAvancesBudget.tout(annee), queryFn: ({ signal }) => apiReferentielAvancesBudget.obtenir(annee, signal) });
  const donnees = requete.data;
  const rafraichir = () => queryClient.invalidateQueries({ queryKey: clesReferentielAvancesBudget.racine });

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        title="Avances au budget"
        description="Exercice d’une avance (2 derniers chiffres du compte), natures à 2 chiffres, natures à 6 chiffres (règles des règlements) et grille du titre budgétaire."
        onglets={<BarreOnglets nom="Avances au budget" onglets={ONGLETS} actif={onglet} onChange={setOnglet} />}
      />
      <div role="tabpanel">
        {requete.isPending ? (
          <Chargement />
        ) : !donnees ? (
          <Vide>{requete.error ? messageErreur(requete.error) : "Référentiel indisponible."}</Vide>
        ) : onglet === "exercice" ? (
          <OngletExercice ref_={donnees} />
        ) : onglet === "natures2" ? (
          <OngletNatures2 ref_={donnees} peutModifier={peutModifier} onAjouter={() => setNature("nouvelle")} onModifier={setNature} onSupprimer={setASupprimer} />
        ) : onglet === "natures6" ? (
          <OngletNatures6 ref_={donnees} />
        ) : (
          <OngletTitre ref_={donnees} peutModifier={peutModifier} onModifier={setTitre} />
        )}
      </div>
      {nature !== null && donnees ? (
        <DialogNature
          nature={nature === "nouvelle" ? null : nature}
          options={donnees.options}
          onEnregistrer={async (saisie) => {
            if (nature === "nouvelle") await apiReferentielAvancesBudget.creerNature(saisie);
            else await apiReferentielAvancesBudget.modifierNature(nature.id, saisie);
            await rafraichir();
          }}
          onFermer={() => setNature(null)}
        />
      ) : null}
      {titre !== null && donnees ? (
        <DialogTitre
          titre={titre}
          options={donnees.options}
          onEnregistrer={async (saisie) => {
            await apiReferentielAvancesBudget.modifierTitre(titre.id, saisie);
            await rafraichir();
          }}
          onFermer={() => setTitre(null)}
        />
      ) : null}
      {aSupprimer ? (
        <DialogConfirmation
          titre={`Supprimer la nature ${aSupprimer.libelle}`}
          description="Les avances de cette nature seront « à classer »."
          bouton="Supprimer"
          onConfirmer={async () => {
            await apiReferentielAvancesBudget.supprimerNature(aSupprimer.id);
            await rafraichir();
          }}
          onFermer={() => setASupprimer(null)}
        />
      ) : null}
    </div>
  );
}
