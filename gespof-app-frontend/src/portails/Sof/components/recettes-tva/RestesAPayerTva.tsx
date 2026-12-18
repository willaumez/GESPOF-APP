import { useCallback, useState } from "react";
import { useQuery } from "@tanstack/react-query";
import { cn } from "@/shared/lib/utils";
import { formaterSelonUnite, type UniteMontant } from "@/portails/Sof/lib/unite-montant";
import type { ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";
import { optionsRestesTva, type FiltresTva } from "@/portails/Sof/api/recettes/traitement-tva";
import { Chargement, Liste, Pagination, Recherche, Section, Vide } from "@/portails/Sof/components/traitement-recettes/elements";
import { ENTETE, LIGNE_SURVOL, LIGNE_TOTAL, MONO, TABLE, TD, TH, dateFr, messageErreur } from "@/portails/Sof/components/traitement-recettes/styles";

/** Restes à payer à la date de fin : totaux par date d'émission, puis la liste des mandats. */
export function RestesAPayerTva({ contexte, unite }: { contexte: ContexteRequetesSof; unite: UniteMontant }) {
  const [filtres, setFiltres] = useState<FiltresTva>({ page: 1, par_page: 25 });
  const requete = useQuery(optionsRestesTva(contexte, filtres));
  const changer = useCallback((f: FiltresTva) => setFiltres((a) => ({ ...a, ...f, page: 1 })), []);
  const rechercher = useCallback((recherche: string | undefined) => changer({ recherche }), [changer]);

  if (requete.isPending) return <Chargement />;
  if (requete.isError) return <Vide>{messageErreur(requete.error)}</Vide>;
  const { par_emission, totaux, lignes } = requete.data;
  const montant = (m: string) => formaterSelonUnite(m, unite);

  return (
    <div className="flex flex-col gap-[18px]">
      <Section
        titre={`Restes à payer au ${dateFr(contexte.fin)}`}
        sousTitre="Mandats émis jusqu’à cette date et pas encore réglés ce jour-là. Cliquez une ligne pour filtrer la liste."
      >
        <div className="max-h-[420px] overflow-auto">
          <table className={TABLE}>
            <thead className="sticky top-0 z-[1]">
              <tr className={ENTETE}>
                <th className={cn(TH, "text-left")}>Émission</th>
                <th className={cn(TH, "text-right")}>Mandats</th>
                <th className={cn(TH, "text-right")}>Pétrole</th>
                <th className={cn(TH, "text-right")}>Hors pétrole</th>
                <th className={cn(TH, "text-right")}>Total</th>
              </tr>
            </thead>
            <tbody>
              {par_emission.map((g) => (
                <tr key={g.emission} className={cn(LIGNE_SURVOL, filtres.emission === g.emission && "font-semibold [&>td]:bg-[#f0f8f4]")}>
                  <td className={TD}>
                    <button
                      type="button"
                      aria-pressed={filtres.emission === g.emission}
                      className="text-left font-medium text-[#1e6650] hover:underline"
                      onClick={() => changer({ emission: filtres.emission === g.emission ? undefined : g.emission })}
                    >
                      {g.libelle}
                    </button>
                  </td>
                  <td className={cn(TD, "text-right")} style={MONO}>
                    {g.nombre.toLocaleString("fr-FR")}
                  </td>
                  {[g.petrole, g.hors_petrole, g.total].map((m, i) => (
                    <td key={i} className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                      {montant(m)}
                    </td>
                  ))}
                </tr>
              ))}
              <tr className={LIGNE_TOTAL}>
                <td className={TD}>Total</td>
                <td className={cn(TD, "text-right")} style={MONO}>
                  {totaux.nombre.toLocaleString("fr-FR")}
                </td>
                {[totaux.petrole, totaux.hors_petrole, totaux.total].map((m, i) => (
                  <td key={i} className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                    {montant(m)}
                  </td>
                ))}
              </tr>
            </tbody>
          </table>
        </div>
      </Section>

      <section className="min-w-0 overflow-hidden rounded-lg border border-[#e2e8f0] bg-white">
        <div className="flex flex-wrap items-end gap-x-3.5 gap-y-3 border-b border-[#e2e8f0] px-4 py-3">
          <Recherche valeur={filtres.recherche} onChange={rechercher} placeholder="N° d’émission, matricule, bénéficiaire, objet, montant…" />
          <Liste
            libelle="Société"
            valeur={filtres.petrole}
            options={[
              { valeur: "oui", libelle: "Pétrole" },
              { valeur: "non", libelle: "Hors pétrole" },
            ]}
            tous="Toutes"
            onChange={(petrole) => changer({ petrole })}
          />
          <Liste
            libelle="Émission"
            valeur={filtres.emission}
            options={par_emission.map((g) => ({ valeur: g.emission, libelle: g.libelle }))}
            tous="Toutes"
            onChange={(emission) => changer({ emission })}
          />
        </div>
        <div className={cn("overflow-x-auto", requete.isPlaceholderData && "opacity-60")}>
          <table className={cn(TABLE, "min-w-[860px]")}>
            <thead>
              <tr className={ENTETE}>
                <th className={cn(TH, "text-left")}>N° d’émission</th>
                <th className={cn(TH, "text-left")}>Émis le</th>
                <th className={cn(TH, "text-left")}>Bénéficiaire</th>
                <th className={cn(TH, "text-left")}>Objet</th>
                <th className={cn(TH, "text-left")}>Situation</th>
                <th className={cn(TH, "text-right")}>Reste à payer</th>
              </tr>
            </thead>
            <tbody>
              {lignes.length === 0 ? (
                <tr>
                  <td colSpan={6} className={cn(TD, "py-8 text-center text-[#64748b]")}>
                    Aucun reste à payer pour ces critères.
                  </td>
                </tr>
              ) : (
                lignes.map((l) => (
                  <tr key={l.ref} className={LIGNE_SURVOL}>
                    <td className={TD} style={MONO}>
                      {l.n_emis}
                      {l.n_regl ? ` / ${l.n_regl}` : ""}
                    </td>
                    <td className={TD} style={MONO}>
                      {dateFr(l.d_emis)}
                    </td>
                    <td className={cn(TD, "max-w-[240px]")}>
                      <span className="block truncate" title={l.beneficiaire ?? undefined}>
                        {l.beneficiaire ?? "—"}
                      </span>
                      <span className="text-[11.5px] text-[#64748b]">
                        <span style={MONO}>{l.matricule ?? ""}</span> · {l.petrole ? "Pétrole" : "Hors pétrole"}
                      </span>
                    </td>
                    <td className={cn(TD, "max-w-[260px]")}>
                      <span className="block truncate" title={l.objet ?? undefined}>
                        {l.objet ?? "—"}
                      </span>
                    </td>
                    <td className={TD}>
                      {l.genre === "PAYE_APRES" ? `Réglé le ${dateFr(l.d_regl)}` : l.genre_libelle}
                      {l.blocage ? <span className="block text-[11.5px] font-semibold text-[#b45309]">Bloqué : {l.blocage}</span> : null}
                    </td>
                    <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                      {montant(l.montant)}
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
        <Pagination
          page={requete.data.page}
          pages={requete.data.pages}
          total={requete.data.total}
          parPage={requete.data.par_page}
          chargement={requete.isFetching}
          libelle={<>mandat(s) · {montant(requete.data.montant)}</>}
          onPage={(page) => setFiltres((a) => ({ ...a, page }))}
          onParPage={(par_page) => changer({ par_page })}
        />
      </section>
    </div>
  );
}
