/** Total remonté par `TableReferentielPagine` (`onTotal`) : `null` pendant le premier chargement. */
export type TotalListe<R extends string> = { ressource: R; total: number | null };

/** Nombre de lignes de la liste filtrée, affiché dans l'onglet actif (fond vert). */
export function CompteurOnglet<R extends string>({ ressource, compteur }: { ressource: R; compteur: TotalListe<R> | null }) {
  return (
    <>
      {" "}
      <span
        className="ml-1 inline-block min-w-[22px] rounded-full bg-white/20 px-1.5 py-px text-center text-[11.5px] tabular-nums"
        data-testid="compteur-onglet"
      >
        {/* Le total d'un autre onglet n'est jamais montré pendant un changement d'onglet. */}
        {compteur?.ressource === ressource ? (compteur.total ?? "…") : "…"}
      </span>
    </>
  );
}
