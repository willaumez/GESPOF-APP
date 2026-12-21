import { useCallback, useState } from "react";
import { useQuery } from "@tanstack/react-query";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/shared/components/ui/dialog";
import { cn } from "@/shared/lib/utils";
import { formaterSelonUnite, libelleUniteCourt, type UniteMontant } from "@/portails/Sof/lib/unite-montant";
import type { ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";
import { optionsRestesTva, type FiltresTva, type PageRestesTva, type TotauxRestesTva } from "@/portails/Sof/api/recettes/traitement-tva";
import { Chargement, Liste, Pagination, Recherche, Section, Vide } from "@/portails/Sof/components/traitement-recettes/elements";
import {
  BOUTON,
  ENTETE,
  LIGNE_SURVOL,
  LIGNE_TOTAL,
  MONO,
  TABLE,
  TD,
  TH,
  dateFr,
  messageErreur,
} from "@/portails/Sof/components/traitement-recettes/styles";

/**
 * Restes à payer à la date de fin : totaux par date d'émission, de la plus récente à la plus
 * ancienne. Une ligne ouvre ses mandats ; la ligne Total, tous les mandats.
 */
export function RestesAPayerTva({ contexte, unite }: { contexte: ContexteRequetesSof; unite: UniteMontant }) {
  const [pagination, setPagination] = useState({ page: 1, parPage: 25 });
  /** Émission ouverte dans le dialogue ; « » : toutes. */
  const [ouverte, setOuverte] = useState<string | null>(null);
  // Les totaux sont complets dans chaque réponse : la première page de mandats suffit.
  const requete = useQuery(optionsRestesTva(contexte, { page: 1, par_page: 10 }));

  if (requete.isPending) return <Chargement />;
  if (requete.isError) return <Vide>{messageErreur(requete.error)}</Vide>;
  const { totaux } = requete.data;
  const emissions = duPlusRecent(requete.data.par_emission);
  const pages = Math.ceil(emissions.length / pagination.parPage);
  const page = Math.min(pagination.page, Math.max(1, pages));
  const visibles = emissions.slice((page - 1) * pagination.parPage, page * pagination.parPage);

  const ligne = (emission: string, libelle: string, t: TotauxRestesTva, total = false) => (
    <tr key={emission} className={cn("cursor-pointer", total ? LIGNE_TOTAL : LIGNE_SURVOL)} onClick={() => setOuverte(emission)}>
      <td className={TD}>
        {/* Le clic remonte à la ligne ; le bouton la rend accessible au clavier. */}
        <button type="button" aria-haspopup="dialog" className={cn("text-left text-[#1e6650] hover:underline", !total && "font-medium")}>
          {libelle}
        </button>
      </td>
      <td className={cn(TD, "text-right")} style={MONO}>
        {t.nombre.toLocaleString("fr-FR")}
      </td>
      {[t.petrole, t.hors_petrole, t.total].map((m, i) => (
        <td key={i} className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
          {formaterSelonUnite(m, unite)}
        </td>
      ))}
    </tr>
  );

  return (
    <>
      <Section
        titre={`Restes à payer au ${dateFr(contexte.fin)}`}
        sousTitre="Mandats émis jusqu’à cette date et pas encore réglés ce jour-là. Cliquez une ligne pour voir ses mandats."
      >
        <div className="overflow-x-auto">
          <table className={TABLE}>
            <thead>
              <tr className={ENTETE}>
                <th className={cn(TH, "text-left")}>Émission</th>
                <th className={cn(TH, "text-right")}>Mandats</th>
                <th className={cn(TH, "text-right")}>Pétrole</th>
                <th className={cn(TH, "text-right")}>Hors pétrole</th>
                <th className={cn(TH, "text-right")}>Total</th>
              </tr>
            </thead>
            <tbody>
              {visibles.map((g) => ligne(g.emission, g.libelle, g))}
              {ligne("", "Total", totaux, true)}
            </tbody>
          </table>
        </div>
        <Pagination
          page={page}
          pages={pages}
          total={emissions.length}
          parPage={pagination.parPage}
          chargement={false}
          libelle="date(s) d’émission"
          onPage={(p) => setPagination((a) => ({ ...a, page: p }))}
          onParPage={(parPage) => setPagination({ page: 1, parPage })}
        />
      </Section>
      {ouverte !== null ? (
        <DialogMandats contexte={contexte} unite={unite} emission={ouverte || undefined} emissions={emissions} onFermer={() => setOuverte(null)} />
      ) : null}
    </>
  );
}

type Emission = PageRestesTva["par_emission"][number];

/** Mois « AAAA-MM » de l'exercice, puis années « AAAA » : l'ordre du texte est celui des dates. */
const duPlusRecent = (emissions: Emission[]): Emission[] => [...emissions].sort((a, b) => (a.emission < b.emission ? 1 : -1));

/** Mandats restant à payer d'une date d'émission, du plus récent au plus ancien. */
function DialogMandats({
  contexte,
  unite,
  emission,
  emissions,
  onFermer,
}: {
  contexte: ContexteRequetesSof;
  unite: UniteMontant;
  emission: string | undefined;
  emissions: Emission[];
  onFermer: () => void;
}) {
  const [filtres, setFiltres] = useState<FiltresTva>({ emission, tri: "date", ordre: "desc", page: 1, par_page: 25 });
  const requete = useQuery(optionsRestesTva(contexte, filtres));
  const changer = useCallback((f: FiltresTva) => setFiltres((a) => ({ ...a, ...f, page: 1 })), []);
  const rechercher = useCallback((recherche: string | undefined) => changer({ recherche }), [changer]);
  const montant = (m: string) => formaterSelonUnite(m, unite);

  return (
    <Dialog open onOpenChange={(o) => (o ? undefined : onFermer())}>
      <DialogContent className="flex max-h-[calc(100dvh-2rem)] w-full max-w-[calc(100%-2rem)] flex-col gap-0 overflow-hidden p-0 sm:max-w-[min(1320px,calc(100vw-2rem))]">
        <div className="flex shrink-0 flex-wrap items-end justify-between gap-x-6 gap-y-3 border-b border-[#e2e8f0] bg-white py-3 pr-12 pl-5">
          <DialogHeader className="min-w-0 gap-1 text-left">
            <DialogTitle>Restes à payer · {emissions.find((g) => g.emission === filtres.emission)?.libelle ?? "toutes les émissions"}</DialogTitle>
            <DialogDescription>
              Mandats pas encore réglés au {dateFr(contexte.fin)}. Montants en {libelleUniteCourt(unite)}.
            </DialogDescription>
          </DialogHeader>
          <div className="flex flex-wrap items-end gap-x-3.5 gap-y-3">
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
              options={emissions.map((g) => ({ valeur: g.emission, libelle: g.libelle }))}
              tous="Toutes"
              onChange={(emission) => changer({ emission })}
            />
          </div>
        </div>

        <div className={cn("min-h-0 flex-1 overflow-auto px-5 py-3", requete.isPlaceholderData && "opacity-60")}>
          {requete.isPending ? (
            <Chargement compact />
          ) : requete.isError ? (
            <Vide>{messageErreur(requete.error)}</Vide>
          ) : (
            <table className={cn(TABLE, "min-w-[860px]")}>
              <thead className="sticky top-0 z-[1]">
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
                {requete.data.lignes.length === 0 ? (
                  <tr>
                    <td colSpan={6} className={cn(TD, "py-8 text-center text-[#64748b]")}>
                      Aucun reste à payer pour ces critères.
                    </td>
                  </tr>
                ) : (
                  requete.data.lignes.map((l) => (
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
          )}
        </div>

        <div className="flex shrink-0 flex-wrap items-center gap-x-6 gap-y-2 border-t border-[#e2e8f0] bg-[#f8fafc] px-5 py-2.5">
          {requete.data ? (
            <Pagination
              className="min-w-0 flex-1 border-t-0 bg-transparent p-0"
              page={requete.data.page}
              pages={requete.data.pages}
              total={requete.data.total}
              parPage={requete.data.par_page}
              chargement={requete.isFetching}
              libelle={<>mandat(s) · {montant(requete.data.montant)}</>}
              onPage={(page) => setFiltres((a) => ({ ...a, page }))}
              onParPage={(par_page) => changer({ par_page })}
            />
          ) : (
            <span className="flex-1" />
          )}
          <button type="button" className={BOUTON} onClick={onFermer}>
            Fermer
          </button>
        </div>
      </DialogContent>
    </Dialog>
  );
}
