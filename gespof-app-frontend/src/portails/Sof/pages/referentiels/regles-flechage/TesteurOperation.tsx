import { useMemo, useState } from "react";
import { useQuery } from "@tanstack/react-query";
import { Loader2 } from "lucide-react";
import { toast } from "sonner";
import type { ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";
import { optionsValeursFlechage } from "@/portails/Sof/api/referentiels/queries";
import { testerFlechage } from "@/portails/Sof/api/referentiels/regles-flechage";
import type {
  ArbreFlechageVue,
  ResultatTestFlechage,
  SensFlechage,
  TypeOperationCode,
  TypeOperationVue,
} from "@/portails/Sof/types/regles-flechage.interface";
import { cn } from "@/shared/lib/utils";
import { trouverLigne } from "./arbre-srot";
import { TEXTES, TYPES, typesDuSens } from "./libelles";
import { CHAMPS, entreesTest, lireResultat, SAISIES_DEFAUT } from "./testeur-operation";
import { BOUTON_PRINCIPAL, CHAMP, MONO } from "./styles";

/**
 * Onglet « Tester une opération » : on décrit une opération en mots métier, on voit sa ligne
 * SROT et la règle appliquée. Sur le brouillon s'il est affiché, sinon sur les règles en vigueur.
 */
export function TesteurOperation({
  sens,
  contexte,
  types,
  arbre,
  surBrouillon,
}: {
  sens: SensFlechage;
  contexte: ContexteRequetesSof;
  types: TypeOperationVue[];
  arbre: ArbreFlechageVue | undefined;
  surBrouillon: boolean;
}) {
  const disponibles = typesDuSens(sens);
  const [type, setType] = useState<TypeOperationCode>(disponibles[0]);
  const typeActif = disponibles.includes(type) ? type : disponibles[0];
  const [saisies, setSaisies] = useState(SAISIES_DEFAUT);
  const saisie = saisies[typeActif];
  const [resultat, setResultat] = useState<ResultatTestFlechage | null>(null);
  const [enCours, setEnCours] = useState(false);

  const domaine = TYPES[typeActif].domaine;
  const avecCategorie = CHAMPS[typeActif].some((c) => c.suggestions === "CATEGORIE");
  const categories = useQuery({
    ...optionsValeursFlechage(contexte, "CATEGORIE", domaine),
    enabled: avecCategorie,
  });

  const lecture = useMemo(() => (resultat ? lireResultat(resultat, types) : null), [resultat, types]);
  const annee = Number((contexte.fin ?? "").slice(0, 4)) || new Date().getFullYear();

  async function tester() {
    setEnCours(true);
    try {
      const res = await testerFlechage({
        domaine,
        entrees: entreesTest(typeActif, saisie, annee),
        ...(contexte.periodeId != null ? { periode_id: contexte.periodeId } : contexte.fin ? { date: contexte.fin } : {}),
        brouillon: surBrouillon,
      });
      setResultat(res.resultat);
    } catch (e) {
      toast.error(e instanceof Error ? e.message : "Test impossible.");
    } finally {
      setEnCours(false);
    }
  }

  const chemin = lecture?.genre === "ligne" ? (trouverLigne(arbre?.noeuds ?? [], lecture.code)?.chemin ?? []) : [];

  return (
    <div>
      <fieldset className="mb-3.5">
        <legend className="mb-1.5 font-semibold">Type d'opération</legend>
        <div className="flex flex-wrap gap-1.5">
          {disponibles.map((t) => (
            <label
              key={t}
              className={cn(
                "flex min-h-[40px] cursor-pointer items-center gap-1.5 rounded-full border border-[#e2e8f0] px-3 text-[14.5px]",
                t === typeActif && "border-[#2a7f62] bg-[#e7f3ee]",
              )}
            >
              <input
                type="radio"
                name="type-test"
                className="accent-[#2a7f62]"
                checked={t === typeActif}
                onChange={() => {
                  setType(t);
                  setResultat(null);
                }}
              />
              {TYPES[t].libelle}
            </label>
          ))}
        </div>
      </fieldset>

      <div className="mb-3 grid gap-3 [grid-template-columns:repeat(auto-fit,minmax(200px,1fr))]">
        {CHAMPS[typeActif].map((c) => (
          <label key={c.cle} className="block">
            <span className="mb-1 block font-semibold">{c.libelle}</span>
            {c.options ? (
              <select
                className={CHAMP}
                value={saisie[c.cle] ?? ""}
                onChange={(e) => setSaisies({ ...saisies, [typeActif]: { ...saisie, [c.cle]: e.target.value } })}
              >
                {c.options.map((o) => (
                  <option key={o.valeur} value={o.valeur}>
                    {o.libelle}
                  </option>
                ))}
              </select>
            ) : (
              <input
                className={CHAMP}
                list={c.suggestions ? `test-${c.cle}` : undefined}
                value={saisie[c.cle] ?? ""}
                onChange={(e) => setSaisies({ ...saisies, [typeActif]: { ...saisie, [c.cle]: e.target.value } })}
              />
            )}
            {c.suggestions ? (
              <datalist id={`test-${c.cle}`}>
                {(categories.data?.valeurs ?? []).map((v) => (
                  <option key={v.valeur} value={v.valeur} />
                ))}
              </datalist>
            ) : null}
            {c.aide ? <span className="mt-1 block text-[12.5px] text-[#64748b]">{c.aide}</span> : null}
          </label>
        ))}
      </div>

      <div className="mb-3.5 flex flex-wrap items-center gap-2.5">
        <button type="button" className={BOUTON_PRINCIPAL} onClick={() => void tester()} disabled={enCours}>
          {enCours ? <Loader2 size={15} className="animate-spin" /> : null}
          Tester
        </button>
        <span className="text-[14px] text-[#64748b]">{surBrouillon ? TEXTES.testeBrouillon : TEXTES.testeEnVigueur}</span>
      </div>

      {lecture ? (
        <section
          aria-label="Résultat du test"
          className={cn(
            "rounded-xl border-2 bg-white p-3.5",
            lecture.genre === "ligne" ? "border-[#2a7f62]" : "border-[#b4441f]",
          )}
        >
          {lecture.genre === "ligne" ? (
            <>
              {chemin.length > 0 ? (
                <div className="mb-1 text-[13px] text-[#64748b]">{chemin.join(" › ")}</div>
              ) : null}
              <div className="mb-2 flex items-center gap-3">
                <span className="rounded-[10px] bg-[#2a7f62] px-3 py-0.5 text-[26px] font-semibold text-white" style={{ fontFamily: MONO }}>
                  {lecture.code}
                </span>
                <h3 className="text-[20px] font-semibold">{lecture.libelle ?? lecture.code}</h3>
              </div>
            </>
          ) : (
            <div className="mb-2 flex items-center gap-3">
              <span className="rounded-[10px] bg-[#b4441f] px-3 py-0.5 text-[26px] font-semibold text-white" style={{ fontFamily: MONO }}>
                {lecture.genre === "a-traiter" ? "?" : "×"}
              </span>
              <h3 className="text-[20px] font-semibold">
                {lecture.genre === "a-traiter" ? TEXTES.aTraiter : TEXTES.jamaisCompte}
              </h3>
            </div>
          )}
          <p className="text-[14.5px]">
            {TEXTES.regleAppliquee} <strong>{lecture.regle?.phrase ?? "aucune"}</strong>
            {lecture.regle?.raison ? <span className="text-[#64748b]"> ({lecture.regle.raison})</span> : null}.
          </p>
        </section>
      ) : null}
    </div>
  );
}
