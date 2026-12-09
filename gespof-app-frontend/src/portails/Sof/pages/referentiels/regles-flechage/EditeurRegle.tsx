import { useEffect, useMemo, useState, type ReactNode } from "react";
import { useQuery } from "@tanstack/react-query";
import { Loader2 } from "lucide-react";
import { toast } from "sonner";
import type { ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";
import { optionsValeursFlechage, useMutationsBrouillonFlechage } from "@/portails/Sof/api/referentiels/queries";
import { simulerBrouillon } from "@/portails/Sof/api/referentiels/regles-flechage";
import type {
  ArbreFlechageVue,
  EffetFlechage,
  RegleFlechageSimple,
  SaisieRegleFlechage,
  SensFlechage,
  TypeOperationCode,
} from "@/portails/Sof/types/regles-flechage.interface";
import { Dialog, DialogContent, DialogHeader, DialogTitle } from "@/shared/components/ui/dialog";
import { cn } from "@/shared/lib/utils";
import { lignesChoisissables } from "./arbre-srot";
import { EffetModification } from "./EffetModification";
import { TITRES, TYPES, typesDuSens } from "./libelles";
import { BOUTON, BOUTON_PRINCIPAL, CHAMP, MONO } from "./styles";

export type EditeurOuvert =
  | { mode: "ajout"; saisie: Partial<SaisieRegleFlechage> }
  | { mode: "ligne"; regle: RegleFlechageSimple };

type TypeAjout = Exclude<TypeOperationCode, "CDEL_CODE">;

type Formulaire = {
  type: TypeAjout;
  exercice: "exercice" | "anterieur";
  titre: number;
  naturesMode: "toutes" | "commencant" | "exactes";
  natures: string;
  naturesIg: string;
  categorie: string;
  compte: string;
  code: string;
  note: string;
};

function formulaireInitial(sens: SensFlechage, saisie: Partial<SaisieRegleFlechage>): Formulaire {
  const types = typesDuSens(sens).filter((t): t is TypeAjout => t !== "CDEL_CODE");
  return {
    type: saisie.type && types.includes(saisie.type) ? saisie.type : types[0],
    exercice: saisie.exercice ?? "exercice",
    titre: saisie.titre ?? 3,
    naturesMode: saisie.natures?.mode ?? "commencant",
    natures: saisie.natures?.valeurs ?? "",
    naturesIg: saisie.natures_ig ?? "",
    categorie: saisie.categorie ?? "",
    compte: saisie.compte ?? "",
    code: saisie.code ?? "",
    note: saisie.note ?? "",
  };
}

/** Saisie envoyée au serveur (qui la traduit en cellules). */
export function saisieDepuisFormulaire(f: Formulaire): SaisieRegleFlechage {
  const base = { type: f.type, code: f.code, note: f.note.trim() || undefined };
  switch (f.type) {
    case "REGLEMENTS":
      return {
        ...base,
        exercice: f.exercice,
        titre: f.titre,
        natures: { mode: f.naturesMode, valeurs: f.naturesMode === "toutes" ? "" : f.natures },
      };
    case "ABCD":
      return { ...base, exercice: f.exercice, natures_ig: f.naturesIg };
    case "CORR_DEPENSES":
      return { ...base, categorie: f.categorie, compte: f.compte.trim() || undefined };
    case "CORR_RECETTES":
      return { ...base, categorie: f.categorie };
  }
}

function useDiffere<T>(valeur: T, delai = 300): T {
  const [v, setV] = useState(valeur);
  useEffect(() => {
    const t = window.setTimeout(() => setV(valeur), delai);
    return () => window.clearTimeout(t);
  }, [valeur, delai]);
  return v;
}

/**
 * Éditeur guidé (Chef SOF) : questions en mots métier selon le type d'opération, ligne SROT
 * choisie parmi les lignes de la nomenclature, aperçu en clair, effet, puis ajout au brouillon.
 * « Changer de ligne » : seuls la ligne SROT et la note se modifient.
 */
export function EditeurRegle({
  ouvert,
  onFermer,
  sens,
  arbre,
  contexte,
}: {
  ouvert: EditeurOuvert | null;
  onFermer: () => void;
  sens: SensFlechage;
  arbre: ArbreFlechageVue | undefined;
  contexte: ContexteRequetesSof;
}) {
  return (
    <Dialog open={ouvert !== null} onOpenChange={(o) => (o ? null : onFermer())}>
      <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-[760px]">
        {ouvert ? (
          <ContenuEditeur key={JSON.stringify(ouvert)} ouvert={ouvert} onFermer={onFermer} sens={sens} arbre={arbre} contexte={contexte} />
        ) : null}
      </DialogContent>
    </Dialog>
  );
}

function ContenuEditeur({
  ouvert,
  onFermer,
  sens,
  arbre,
  contexte,
}: {
  ouvert: EditeurOuvert;
  onFermer: () => void;
  sens: SensFlechage;
  arbre: ArbreFlechageVue | undefined;
  contexte: ContexteRequetesSof;
}) {
  const changement = ouvert.mode === "ligne" ? ouvert.regle : null;
  const [f, setF] = useState<Formulaire>(() =>
    formulaireInitial(sens, ouvert.mode === "ajout" ? ouvert.saisie : {}),
  );
  const [code, setCode] = useState(changement ? changement.code : f.code);
  const [note, setNote] = useState(changement?.note ?? f.note);
  const [rechercheLigne, setRechercheLigne] = useState("");
  const [effet, setEffet] = useState<EffetFlechage | null>(null);
  const [calculEffet, setCalculEffet] = useState(false);
  const mutations = useMutationsBrouillonFlechage(contexte);
  const ref = { periodeId: contexte.periodeId, date: contexte.fin };

  const formulaire = { ...f, code, note };
  const saisie = changement ? null : saisieDepuisFormulaire(formulaire);
  const saisieDifferee = useDiffere(saisie ? JSON.stringify({ ...saisie, note: undefined }) : null);

  const apercu = useQuery({
    queryKey: ["sof", "referentiels", "flechage", contexte, "apercu", saisieDifferee],
    queryFn: ({ signal }) =>
      simulerBrouillon({ saisie: JSON.parse(saisieDifferee as string) as SaisieRegleFlechage, effet: false }, ref, { signal }),
    enabled: saisieDifferee !== null,
    retry: false,
    staleTime: 60_000,
  });

  const domaineCategorie = f.type === "CORR_RECETTES" ? "corresp_recette" : "corresp_depense";
  const categories = useQuery({
    ...optionsValeursFlechage(contexte, "CATEGORIE", domaineCategorie),
    enabled: !changement && (f.type === "CORR_DEPENSES" || f.type === "CORR_RECETTES"),
  });

  const sensRegle: SensFlechage = changement ? (changement.table === "CORR_RECETTES" ? "R" : "D") : TYPES[f.type].sens;
  const lignes = useMemo(() => lignesChoisissables(arbre?.noeuds ?? []), [arbre]);
  const lignesFiltrees = useMemo(() => {
    const q = rechercheLigne.trim().toLowerCase();
    return q ? lignes.filter((l) => `${l.code} ${l.libelle}`.toLowerCase().includes(q)) : lignes;
  }, [lignes, rechercheLigne]);
  const ligneChoisie = lignes.find((l) => l.code === code) ?? null;
  const typesAjout = typesDuSens(sens).filter((t): t is TypeAjout => t !== "CDEL_CODE");

  function maj(p: Partial<Formulaire>) {
    setF((avant) => ({ ...avant, ...p }));
    setEffet(null);
  }

  async function voirEffet() {
    setCalculEffet(true);
    try {
      const res = changement
        ? await simulerBrouillon({ modification: { table: changement.table, cle: changement.cle, code }, effet: true }, ref)
        : await simulerBrouillon({ saisie: saisie!, effet: true }, ref);
      setEffet(res.effet ?? null);
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Effet impossible à calculer.");
    } finally {
      setCalculEffet(false);
    }
  }

  async function enregistrer() {
    try {
      if (changement) {
        await mutations.modifier.mutateAsync({ table: changement.table, cle: changement.cle, code, note });
      } else {
        await mutations.ajouter.mutateAsync(saisie!);
      }
      toast.success("Ajouté au brouillon. Rien ne change dans les états tant que ce n'est pas publié.");
      onFermer();
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Enregistrement impossible.");
    }
  }

  const enCours = mutations.ajouter.isPending || mutations.modifier.isPending;
  const libelleLigne = ligneChoisie ? `${ligneChoisie.code} · ${ligneChoisie.libelle}` : "(ligne à choisir)";
  const enClair = changement
    ? `${changement.phrase} → ${libelleLigne}`
    : apercu.data?.phrase
      ? `${apercu.data.phrase} → ${libelleLigne}`
      : null;
  const numero = (n: number) => (changement ? "" : `${n}. `);
  const nbQuestions = f.type === "CORR_RECETTES" ? 2 : f.type === "ABCD" ? 3 : f.type === "CORR_DEPENSES" ? 3 : 4;

  return (
    <>
      <DialogHeader>
        <DialogTitle>{changement ? "Changer la ligne SROT de cette règle" : "Envoyer des opérations vers une ligne SROT"}</DialogTitle>
      </DialogHeader>

      {changement ? (
        <p className="text-[14.5px]">
          Règle : <strong>{changement.phrase}</strong>
        </p>
      ) : (
        <>
          <Question titre="1. Quel type d'opération ?">
            <Choix
              nom="type"
              valeur={f.type}
              options={typesAjout.map((t) => ({ valeur: t, libelle: TYPES[t].libelle }))}
              onChange={(v) => {
                maj({ type: v as TypeAjout });
                setCode("");
              }}
            />
          </Question>

          {f.type === "REGLEMENTS" || f.type === "ABCD" ? (
            <Question titre="2. De quel exercice ?">
              <Choix
                nom="exercice"
                valeur={f.exercice}
                options={[
                  { valeur: "exercice", libelle: "De l'exercice" },
                  { valeur: "anterieur", libelle: "D'un exercice antérieur" },
                ]}
                onChange={(v) => maj({ exercice: v as Formulaire["exercice"] })}
              />
            </Question>
          ) : null}

          {f.type === "REGLEMENTS" ? (
            <>
              <Question titre="3. Quel titre budgétaire ?" pour="editeur-titre">
                <select id="editeur-titre" className={CHAMP} value={f.titre} onChange={(e) => maj({ titre: Number(e.target.value) })}>
                  {TITRES.map((t) => (
                    <option key={t.valeur} value={t.valeur}>
                      {t.libelle}
                    </option>
                  ))}
                </select>
              </Question>
              <Question titre="4. Quelles natures ?">
                <Choix
                  nom="natures"
                  valeur={f.naturesMode}
                  options={[
                    { valeur: "toutes", libelle: "Toutes" },
                    { valeur: "commencant", libelle: "Commençant par…" },
                    { valeur: "exactes", libelle: "Exactement…" },
                  ]}
                  onChange={(v) => maj({ naturesMode: v as Formulaire["naturesMode"] })}
                />
                {f.naturesMode !== "toutes" ? (
                  <>
                    <input
                      aria-label="Natures"
                      className={cn(CHAMP, "mt-2")}
                      value={f.natures}
                      placeholder={f.naturesMode === "commencant" ? "ex. 611 ou 6451" : "ex. 661901, 661902"}
                      onChange={(e) => maj({ natures: e.target.value })}
                    />
                    <span className="mt-1 block text-[13px] text-[#64748b]">
                      {f.naturesMode === "commencant"
                        ? "3 ou 4 chiffres. Plusieurs : séparez par des virgules."
                        : "Natures à 6 chiffres, séparées par des virgules."}
                    </span>
                  </>
                ) : null}
              </Question>
            </>
          ) : null}

          {f.type === "ABCD" ? (
            <Question titre="3. Quelle nature IG (2 chiffres) ?" pour="editeur-nature-ig">
              <input
                id="editeur-nature-ig"
                className={CHAMP}
                value={f.naturesIg}
                placeholder="ex. 51 ou 54, 55"
                onChange={(e) => maj({ naturesIg: e.target.value })}
              />
            </Question>
          ) : null}

          {f.type === "CORR_DEPENSES" || f.type === "CORR_RECETTES" ? (
            <>
              <Question titre="2. Quelle catégorie de correspondant ?" pour="editeur-categorie">
                <input
                  id="editeur-categorie"
                  className={CHAMP}
                  list="editeur-categories"
                  value={f.categorie}
                  placeholder="Choisir ou saisir une catégorie"
                  onChange={(e) => maj({ categorie: e.target.value })}
                />
                <datalist id="editeur-categories">
                  {(categories.data?.valeurs ?? []).map((v) => (
                    <option key={v.valeur} value={v.valeur} />
                  ))}
                </datalist>
                <span className="mt-1 block text-[13px] text-[#64748b]">Le libellé doit être celui du lot DSI, à l'identique.</span>
              </Question>
              {f.type === "CORR_DEPENSES" ? (
                <Question titre="3. Seulement pour un compte ? (facultatif)" pour="editeur-compte">
                  <input
                    id="editeur-compte"
                    className={CHAMP}
                    value={f.compte}
                    placeholder="ex. 4663-278"
                    onChange={(e) => maj({ compte: e.target.value })}
                  />
                </Question>
              ) : null}
            </>
          ) : null}
        </>
      )}

      <Question titre={`${numero(nbQuestions + 1)}Vers quelle ligne SROT ?`} pour="editeur-ligne">
        <input
          id="editeur-ligne"
          className={CHAMP}
          value={rechercheLigne}
          placeholder="Chercher par code ou libellé (ex. locations)"
          onChange={(e) => setRechercheLigne(e.target.value)}
        />
        <div role="listbox" aria-label="Lignes SROT" className="mt-1.5 max-h-[220px] overflow-auto rounded-md border border-[#e2e8f0]">
          {lignesFiltrees.map((l) => (
            <button
              key={l.code}
              type="button"
              role="option"
              aria-selected={l.code === code}
              onClick={() => {
                setCode(l.code);
                setEffet(null);
              }}
              className={cn(
                "block w-full border-b border-[#e2e8f0] px-2.5 py-1.5 text-left text-[14px] hover:bg-[#f6f8f7]",
                l.code === code && "bg-[#fde68a]",
              )}
            >
              <span className="font-semibold text-[#1e6650]" style={{ fontFamily: MONO }}>
                {l.code}
              </span>{" "}
              {l.libelle}
              {l.regroupement ? <span className="text-[12px] text-[#64748b]"> · {l.regroupement}</span> : null}
            </button>
          ))}
        </div>
        {sensRegle !== arbre?.sens ? (
          <span className="mt-1 block text-[13px] text-[#b4441f]">Affichez le bon sens (Dépenses / Recettes) pour choisir la ligne.</span>
        ) : null}
      </Question>

      <Question titre="Note (facultatif)" pour="editeur-note">
        <input
          id="editeur-note"
          className={CHAMP}
          value={note}
          placeholder="Pourquoi cette règle ? Visible par tous"
          onChange={(e) => setNote(e.target.value)}
        />
      </Question>

      <div className="rounded-[10px] bg-[#f6f8f7] p-3 text-[15px]" aria-live="polite">
        <strong>En clair :</strong>{" "}
        {enClair ?? (apercu.error instanceof Error ? <span className="text-[#b4441f]">{apercu.error.message}</span> : "…")}
        {!changement && apercu.data?.placee_avant ? (
          <span className="mt-1 block text-[13.5px] text-[#64748b]">
            Placée avant : « {apercu.data.placee_avant.phrase} »{apercu.data.placee_avant.plus_generale ? " (plus générale)" : ""}.
          </span>
        ) : null}
      </div>

      <div className="flex flex-wrap gap-2">
        <button type="button" className={BOUTON} onClick={() => void voirEffet()} disabled={!code || calculEffet || (!changement && !apercu.data)}>
          {calculEffet ? <Loader2 size={15} className="animate-spin" /> : null}
          Voir l'effet
        </button>
        <button type="button" className={BOUTON_PRINCIPAL} onClick={() => void enregistrer()} disabled={!code || enCours || (!changement && !apercu.data)}>
          {enCours ? <Loader2 size={15} className="animate-spin" /> : null}
          {changement ? "Enregistrer dans le brouillon" : "Ajouter au brouillon"}
        </button>
        <button type="button" className={BOUTON} onClick={onFermer}>
          Annuler
        </button>
      </div>

      {effet ? <EffetModification effet={effet} /> : null}
    </>
  );
}

function Question({ titre, pour, children }: { titre: string; pour?: string; children: ReactNode }) {
  return (
    <div>
      {pour ? (
        <label htmlFor={pour} className="mb-1.5 block font-semibold">
          {titre}
        </label>
      ) : (
        <span className="mb-1.5 block font-semibold">{titre}</span>
      )}
      {children}
    </div>
  );
}

function Choix({
  nom,
  valeur,
  options,
  onChange,
}: {
  nom: string;
  valeur: string;
  options: { valeur: string; libelle: string }[];
  onChange: (v: string) => void;
}) {
  return (
    <div className="flex flex-wrap gap-1.5" role="radiogroup">
      {options.map((o) => (
        <label
          key={o.valeur}
          className={cn(
            "flex min-h-[40px] cursor-pointer items-center gap-1.5 rounded-full border border-[#e2e8f0] px-3 text-[14.5px]",
            o.valeur === valeur && "border-[#2a7f62] bg-[#e7f3ee]",
          )}
        >
          <input
            type="radio"
            name={`editeur-${nom}`}
            className="accent-[#2a7f62]"
            checked={o.valeur === valeur}
            onChange={() => onChange(o.valeur)}
          />
          {o.libelle}
        </label>
      ))}
    </div>
  );
}
