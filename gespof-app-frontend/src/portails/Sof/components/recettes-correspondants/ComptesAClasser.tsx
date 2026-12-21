import { useCallback, useState } from "react";
import { useQuery } from "@tanstack/react-query";
import { Loader2 } from "lucide-react";
import { toast } from "sonner";
import { cn } from "@/shared/lib/utils";
import { formaterSelonUnite, type UniteMontant } from "@/portails/Sof/lib/unite-montant";
import type { ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";
import { optionsComptesAClasser, useDeciderCorrespondants, type CompteAClasser } from "@/portails/Sof/api/recettes/traitement-correspondants";
import { Chargement, Pagination, Recherche, Section, Vide } from "@/portails/Sof/components/traitement-recettes/elements";
import { CHAMP, ENTETE, LIGNE_SURVOL, MONO, PETIT_BOUTON, TABLE, TD, TH, messageErreur } from "@/portails/Sof/components/traitement-recettes/styles";
import { afficher } from "./commun";

const normaliser = (texte: string) =>
  texte
    .normalize("NFD")
    .replace(/\p{Diacritic}/gu, "")
    .toLowerCase();

/** Comptes nouveaux sous une racine surveillée : « Classer » les ajoute au référentiel. */
export function ListeComptesAClasser({ contexte, unite, modifiable }: { contexte: ContexteRequetesSof; unite: UniteMontant; modifiable: boolean }) {
  const requete = useQuery(optionsComptesAClasser(contexte));
  const decider = useDeciderCorrespondants(contexte);
  const [recherche, setRecherche] = useState<string>();
  const [page, setPage] = useState(1);
  const [parPage, setParPage] = useState(25);
  /** Catégories choisies à la place de celle proposée. */
  const [choix, setChoix] = useState<Record<string, string>>({});
  const rechercher = useCallback((q: string | undefined) => {
    setRecherche(q);
    setPage(1);
  }, []);

  if (requete.isPending) return <Chargement />;
  if (requete.isError) return <Vide>{messageErreur(requete.error)}</Vide>;
  const { categories } = requete.data;
  const q = normaliser(recherche ?? "");
  const lignes = requete.data.lignes.filter((l) => normaliser(`${l.compte} ${l.libelle} ${l.categorie_proposee?.libelle ?? ""}`).includes(q));
  const pages = Math.max(1, Math.ceil(lignes.length / parPage));
  const courante = Math.min(page, pages);
  const enCours = decider.isPending && decider.variables.action === "classer" ? decider.variables.compte : null;

  async function classer(ligne: CompteAClasser, categorie: string) {
    try {
      toast.success((await decider.mutateAsync({ action: "classer", compte: ligne.compte, categorie: Number(categorie) })).message);
    } catch (e) {
      toast.error(messageErreur(e));
    }
  }

  return (
    <Section
      titre="Comptes à classer"
      sousTitre="Comptes trouvés sous une racine surveillée, absents du référentiel. Leurs montants ne sont pas encore dans la SROT."
      outils={<Recherche valeur={recherche} onChange={rechercher} placeholder="Compte, libellé, catégorie…" />}
    >
      <div className="overflow-x-auto">
        <table className={cn(TABLE, "min-w-[860px]")}>
          <thead>
            <tr className={ENTETE}>
              <th className={cn(TH, "text-left")}>Compte</th>
              <th className={cn(TH, "text-left")}>Libellé Oracle</th>
              <th className={cn(TH, "text-right")}>Recettes</th>
              <th className={cn(TH, "text-right")}>Dépenses</th>
              <th className={cn(TH, "text-left")}>Catégorie</th>
            </tr>
          </thead>
          <tbody>
            {lignes.length === 0 ? (
              <tr>
                <td colSpan={5} className={cn(TD, "py-8 text-center text-[#64748b]")}>
                  {recherche ? "Aucun compte pour cette recherche." : "Tous les comptes sont classés."}
                </td>
              </tr>
            ) : (
              lignes.slice((courante - 1) * parPage, courante * parPage).map((l) => {
                const categorie = choix[l.compte] ?? String(l.categorie_proposee?.id ?? "");
                return (
                  <tr key={l.compte} className={LIGNE_SURVOL}>
                    <td className={TD}>
                      <span style={MONO}>{l.compte}</span>
                      <span className="block text-[11.5px] text-[#64748b]">Racine {l.racine}</span>
                    </td>
                    <td className={TD}>{l.libelle || "Sans libellé"}</td>
                    <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                      {afficher(l.recettes, unite)}
                    </td>
                    <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                      {afficher(l.depenses, unite)}
                    </td>
                    <td className={TD}>
                      {modifiable ? (
                        <span className="flex items-center gap-2">
                          <select
                            aria-label={`Catégorie du compte ${l.compte}`}
                            className={cn(CHAMP, "w-[220px]")}
                            value={categorie}
                            disabled={decider.isPending}
                            onChange={(e) => setChoix((c) => ({ ...c, [l.compte]: e.target.value }))}
                          >
                            <option value="">Choisir…</option>
                            {categories.map((c) => (
                              <option key={c.id} value={c.id}>
                                {c.libelle}
                              </option>
                            ))}
                          </select>
                          <button
                            type="button"
                            aria-label={`Classer ${l.compte}`}
                            className={PETIT_BOUTON}
                            disabled={categorie === "" || decider.isPending}
                            onClick={() => void classer(l, categorie)}
                          >
                            {enCours === l.compte ? <Loader2 size={13} className="animate-spin" /> : null}
                            Classer
                          </button>
                        </span>
                      ) : (
                        (l.categorie_proposee?.libelle ?? "—")
                      )}
                    </td>
                  </tr>
                );
              })
            )}
          </tbody>
        </table>
      </div>
      <Pagination
        page={courante}
        pages={pages}
        total={lignes.length}
        parPage={parPage}
        chargement={requete.isFetching}
        libelle={
          <>
            compte(s) · recettes {formaterSelonUnite(somme(lignes.map((l) => l.recettes)), unite)} · dépenses{" "}
            {formaterSelonUnite(somme(lignes.map((l) => l.depenses)), unite)}
          </>
        }
        onPage={setPage}
        onParPage={(n) => {
          setParPage(n);
          setPage(1);
        }}
      />
    </Section>
  );
}

const somme = (montants: string[]) => montants.reduce((s, m) => s + Number(m), 0);
