import { useCallback, useState } from "react";
import { useQuery, type UseQueryResult } from "@tanstack/react-query";
import { AlertTriangle, ArrowDown, ArrowUp, Loader2, Undo2, XCircle } from "lucide-react";
import { toast } from "sonner";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/shared/components/ui/dialog";
import { cn } from "@/shared/lib/utils";
import { formaterSelonUnite, type UniteMontant } from "@/portails/Sof/lib/unite-montant";
import type { ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";
import {
  aDesOperations,
  optionsMontantsCorrespondants,
  optionsOperationsCompte,
  useDeciderCorrespondants,
  type DecisionCorrespondants,
  type FiltresMontants,
  type MontantCompte,
  type PageOperations,
} from "@/portails/Sof/api/recettes/traitement-correspondants";
import { Champ, Chargement, Liste, Pagination, Recherche, SaisieMotif, Vide } from "@/portails/Sof/components/traitement-recettes/elements";
import {
  BOUTON,
  BOUTON_VERT,
  DIALOG_CORPS,
  DIALOG_PIED,
  ENTETE,
  LIGNE_SURVOL,
  MONO,
  TABLE,
  TD,
  TH,
  dateFr,
  erreursChamps,
  messageErreur,
} from "@/portails/Sof/components/traitement-recettes/styles";
import { COULEURS_STATUT, MOIS, SENS, libelleSens, nomMois } from "./commun";

const DIALOG_LARGE =
  "flex max-h-[calc(100dvh-2rem)] w-full max-w-[calc(100%-2rem)] flex-col gap-0 overflow-hidden p-0 sm:max-w-[min(980px,calc(100vw-2rem))]";

function BadgeStatut({ m }: { m: MontantCompte }) {
  return (
    <span className={cn("inline-block rounded-full px-2 py-0.5 text-[11.5px] font-semibold whitespace-nowrap", COULEURS_STATUT[m.statut.code])}>
      {m.statut.libelle}
    </span>
  );
}

/**
 * Montants par compte, mois et sens : filtres, tri, pagination serveur. Une ligne ouvre les opérations
 * Oracle du compte et les décisions. Avec `fixes`, la liste est limitée à ces filtres et ne propose que
 * la recherche.
 */
export function ListeMontantsCorrespondants({
  contexte,
  unite,
  modifiable,
  filtresInitiaux = {},
  fixes,
}: {
  contexte: ContexteRequetesSof;
  unite: UniteMontant;
  modifiable: boolean;
  filtresInitiaux?: FiltresMontants;
  fixes?: FiltresMontants;
}) {
  const [filtres, setFiltres] = useState<FiltresMontants>({ tri: "montant", ordre: "desc", ...filtresInitiaux, page: 1, par_page: 25 });
  const [detail, setDetail] = useState<MontantCompte | null>(null);
  const requete = useQuery(optionsMontantsCorrespondants(contexte, { ...filtres, ...fixes }));
  const changer = useCallback((f: FiltresMontants) => setFiltres((a) => ({ ...a, ...f, page: 1 })), []);
  const rechercher = useCallback((q: string | undefined) => changer({ q }), [changer]);
  const options = requete.data?.options;
  // Un même code désigne deux lignes différentes selon le sens : la liste attend ce choix.
  const lignesSrot = filtres.sens === "RECETTE" ? options?.lignes_recettes : filtres.sens === "DEPENSE" ? options?.lignes_depenses : undefined;

  const entete = (titre: string, tri: string, droite = false) => (
    <th
      className={cn(TH, droite ? "text-right" : "text-left")}
      aria-sort={filtres.tri === tri ? (filtres.ordre === "desc" ? "descending" : "ascending") : undefined}
    >
      <button
        type="button"
        className="inline-flex items-center gap-1 uppercase hover:underline"
        onClick={() => changer({ tri, ordre: filtres.tri === tri && filtres.ordre === "desc" ? "asc" : "desc" })}
      >
        {titre}
        {filtres.tri === tri ? filtres.ordre === "desc" ? <ArrowDown size={12} /> : <ArrowUp size={12} /> : null}
      </button>
    </th>
  );

  return (
    <>
      <section className="min-w-0 overflow-hidden rounded-lg border border-[#e2e8f0] bg-white">
        <div className="flex flex-wrap items-end gap-x-3.5 gap-y-3 border-b border-[#e2e8f0] px-4 py-3">
          <Recherche valeur={filtres.q} onChange={rechercher} placeholder="Compte, libellé, catégorie…" />
          {fixes ? null : (
            <>
              <Liste libelle="Sens" valeur={filtres.sens} options={SENS} onChange={(sens) => changer({ sens, ligne_srot: undefined })} />
              <Liste libelle="Statut" valeur={filtres.statut} options={options?.statuts ?? []} onChange={(statut) => changer({ statut })} />
              <Liste
                libelle="Catégorie"
                valeur={filtres.categorie}
                options={(options?.categories ?? []).map((c) => ({ valeur: c, libelle: c }))}
                tous="Toutes"
                onChange={(categorie) => changer({ categorie })}
              />
              <Liste
                libelle="Ligne SROT"
                valeur={filtres.ligne_srot}
                options={(lignesSrot ?? []).map((l) => ({ valeur: l.code, libelle: `${l.code} · ${l.libelle}` }))}
                tous={filtres.sens ? "Toutes" : "Choisir d’abord le sens"}
                onChange={(ligne_srot) => changer({ ligne_srot })}
              />
              <Liste
                libelle="Mois"
                valeur={filtres.mois ? String(filtres.mois) : undefined}
                options={MOIS.slice(0, Number(contexte.fin?.slice(5, 7) ?? 12)).map((m, i) => ({ valeur: String(i + 1), libelle: m }))}
                onChange={(mois) => changer({ mois: mois ? Number(mois) : undefined })}
              />
            </>
          )}
        </div>
        {requete.isPending ? (
          <Chargement compact />
        ) : requete.isError ? (
          <Vide>{messageErreur(requete.error)}</Vide>
        ) : (
          <>
            <div className={cn("overflow-x-auto", requete.isPlaceholderData && "opacity-60")}>
              <table className={cn(TABLE, "min-w-[980px]")}>
                <thead>
                  <tr className={ENTETE}>
                    {entete("Sens", "sens")}
                    {entete("Compte", "compte")}
                    {entete("Catégorie", "categorie")}
                    {entete("Mois", "mois")}
                    {entete("Montant", "montant", true)}
                    {entete("Ligne SROT", "ligne_srot")}
                    {entete("Statut", "statut")}
                  </tr>
                </thead>
                <tbody>
                  {requete.data.lignes.length === 0 ? (
                    <tr>
                      <td colSpan={7} className={cn(TD, "py-8 text-center text-[#64748b]")}>
                        Aucun montant pour ces critères.
                      </td>
                    </tr>
                  ) : (
                    requete.data.lignes.map((m) => (
                      <tr
                        key={m.id}
                        role="button"
                        tabIndex={0}
                        aria-label={`Détail du compte ${m.compte}, ${libelleSens(m.sens).toLowerCase()} de ${nomMois(m.mois)}`}
                        className={cn(LIGNE_SURVOL, "cursor-pointer")}
                        onClick={() => setDetail(m)}
                        onKeyDown={(e) => {
                          if (e.key === "Enter" || e.key === " ") {
                            e.preventDefault();
                            setDetail(m);
                          }
                        }}
                      >
                        <td className={TD}>{libelleSens(m.sens)}</td>
                        <td className={cn(TD, "max-w-[280px]")}>
                          <span style={MONO}>{m.compte}</span>
                          <span className="block truncate text-[11.5px] text-[#64748b]" title={m.libelle}>
                            {m.libelle || "Sans libellé"}
                          </span>
                        </td>
                        <td className={TD}>{m.categorie ?? "—"}</td>
                        <td className={TD}>{MOIS[m.mois - 1]}</td>
                        <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                          {formaterSelonUnite(m.montant, unite)}
                        </td>
                        <td className={TD}>
                          {m.ligne_srot ? (
                            <span title={m.ligne_srot.libelle}>
                              <span className="font-semibold text-[#1e6650]" style={MONO}>
                                {m.ligne_srot.code}
                              </span>{" "}
                              {m.ligne_srot.libelle}
                            </span>
                          ) : (
                            <span className="text-[#94a3b8]">—</span>
                          )}
                        </td>
                        <td className={TD}>
                          <BadgeStatut m={m} />
                          {m.motif_ecart || m.explication ? (
                            <span className="block text-[11.5px] text-[#64748b]">{m.motif_ecart ?? m.explication}</span>
                          ) : null}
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
              libelle={<>montant(s) · {formaterSelonUnite(requete.data.montant, unite)}</>}
              onPage={(page) => setFiltres((a) => ({ ...a, page }))}
              onParPage={(par_page) => changer({ par_page })}
            />
          </>
        )}
      </section>
      {detail ? (
        <DialogMontant m={detail} contexte={contexte} unite={unite} modifiable={modifiable && !detail.cloture} onFermer={() => setDetail(null)} />
      ) : null}
    </>
  );
}

/** Montant d'un compte : ses opérations Oracle, et la décision de l'écarter. */
function DialogMontant({
  m,
  contexte,
  unite,
  modifiable,
  onFermer,
}: {
  m: MontantCompte;
  contexte: ContexteRequetesSof;
  unite: UniteMontant;
  modifiable: boolean;
  onFermer: () => void;
}) {
  const decider = useDeciderCorrespondants(contexte);
  const [ecart, setEcart] = useState(false);
  const [motif, setMotif] = useState("");
  const [erreur, setErreur] = useState<string>();
  const [page, setPage] = useState(1);
  const [parPage, setParPage] = useState(10);
  // Lue ici : sa pagination va dans le pied du dialogue, avec les boutons.
  const operations = useQuery(optionsOperationsCompte(contexte, { compte: m.compte, mois: m.mois, sens: m.sens, page, par_page: parPage }));

  async function lancer(decision: DecisionCorrespondants) {
    setErreur(undefined);
    try {
      toast.success((await decider.mutateAsync(decision)).message);
      onFermer();
    } catch (e) {
      setErreur(erreursChamps(e).motif ?? messageErreur(e));
    }
  }

  return (
    <Dialog open onOpenChange={(ouvert) => (ouvert || decider.isPending ? undefined : onFermer())}>
      <DialogContent className={DIALOG_LARGE}>
        <div className={DIALOG_CORPS}>
          <DialogHeader className="flex-row flex-wrap items-baseline gap-x-3 gap-y-1 pr-8">
            <DialogTitle>Compte {m.compte}</DialogTitle>
            <DialogDescription>
              {m.libelle || "Sans libellé"} · {libelleSens(m.sens)} de {nomMois(m.mois)} {contexte.fin?.slice(0, 4)}
            </DialogDescription>
          </DialogHeader>
          <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <Champ libelle="Montant">
              <span style={MONO}>{formaterSelonUnite(m.montant, unite)}</span>
            </Champ>
            <Champ libelle="Catégorie">{m.categorie ?? "—"}</Champ>
            <Champ libelle="Ligne SROT">{m.ligne_srot ? `${m.ligne_srot.code} · ${m.ligne_srot.libelle}` : "Aucune"}</Champ>
            <Champ libelle="Statut">
              <BadgeStatut m={m} />
            </Champ>
          </div>
          {m.explication ? <p className="m-0 text-[12.5px] text-[#475569]">{m.explication}</p> : null}
          {m.motif_ecart ? (
            <p className="m-0 rounded-md border border-[#fde68a] bg-[#fffbeb] px-3 py-2 text-[12.5px] text-[#92400e]">
              Écarté : {m.motif_ecart}
              {m.decide_par ? ` · ${m.decide_par}` : ""}
            </p>
          ) : null}

          <OperationsCompte m={m} requete={operations} unite={unite} />

          {ecart ? <SaisieMotif valeur={motif} onChange={setMotif} erreur={erreur} /> : null}
          {erreur && !ecart ? (
            <p role="alert" className="m-0 text-[13px] text-[#b91c1c]">
              {erreur}
            </p>
          ) : null}
          {m.cloture ? <p className="m-0 text-[12.5px] text-[#64748b]">Mois clôturé : ce montant ne se modifie plus.</p> : null}
        </div>
        <DialogFooter className={cn(DIALOG_PIED, "flex-wrap items-center bg-[#f8fafc] sm:flex-wrap")}>
          {aDesOperations(m.compte) && operations.data ? (
            <Pagination
              className="mr-auto min-w-0 flex-1 border-t-0 bg-transparent p-0"
              page={operations.data.page}
              pages={operations.data.pages}
              total={operations.data.total}
              parPage={operations.data.par_page}
              chargement={operations.isFetching}
              libelle={<>opération(s) · {formaterSelonUnite(operations.data.montant, unite)}</>}
              onPage={setPage}
              onParPage={(n) => {
                setParPage(n);
                setPage(1);
              }}
            />
          ) : null}
          {ecart ? (
            <button type="button" className={BOUTON} disabled={decider.isPending} onClick={() => setEcart(false)}>
              Retour
            </button>
          ) : null}
          {modifiable && m.motif_ecart ? (
            <button type="button" className={BOUTON} disabled={decider.isPending} onClick={() => void lancer({ action: "annuler", ids: [m.id] })}>
              <Undo2 size={16} />
              Annuler l’écart
            </button>
          ) : null}
          {modifiable && !m.motif_ecart && !ecart ? (
            <button type="button" className={BOUTON} onClick={() => setEcart(true)}>
              <XCircle size={16} />
              Écarter avec motif
            </button>
          ) : null}
          {ecart ? (
            <button
              type="button"
              className={BOUTON_VERT}
              disabled={decider.isPending || motif.trim() === ""}
              onClick={() => void lancer({ action: "ecarter", ids: [m.id], motif: motif.trim() })}
            >
              {decider.isPending ? <Loader2 size={16} className="animate-spin" /> : null}
              Écarter
            </button>
          ) : (
            <button type="button" className={BOUTON} disabled={decider.isPending} onClick={onFermer}>
              Fermer
            </button>
          )}
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

function OperationsCompte({
  m,
  requete,
  unite,
}: {
  m: MontantCompte;
  requete: UseQueryResult<PageOperations>;
  unite: UniteMontant;
}) {
  if (!aDesOperations(m.compte)) {
    return <p className="m-0 text-[13px] text-[#64748b]">Montant suivi pour toute la racine : il n’a pas d’opérations propres à afficher.</p>;
  }
  if (requete.isPending) return <Chargement compact />;
  if (requete.isError) return <Vide>{messageErreur(requete.error)}</Vide>;
  const { data } = requete;
  return (
    <div className="flex flex-col gap-2">
      {Math.abs(Number(data.montant) - Number(m.montant)) >= 0.01 ? (
        <p role="alert" className="m-0 flex items-start gap-2 rounded-md border border-[#fde68a] bg-[#fffbeb] px-3 py-2 text-[12.5px] text-[#92400e]">
          <AlertTriangle size={15} className="mt-0.5 flex-none" />
          Le total de ces opérations ({formaterSelonUnite(data.montant, unite)}) diffère du montant de la liste.
        </p>
      ) : null}
      <div className="overflow-hidden rounded-lg border border-[#e2e8f0]">
        <div className={cn("overflow-x-auto", requete.isPlaceholderData && "opacity-60")}>
          <table className={cn(TABLE, "min-w-[760px]")}>
            <thead>
              <tr className={ENTETE}>
                <th className={cn(TH, "text-left")}>Date</th>
                <th className={cn(TH, "text-left")}>Poste</th>
                <th className={cn(TH, "text-left")}>N° règlement</th>
                <th className={cn(TH, "text-left")}>Libellé</th>
                <th className={cn(TH, "text-left")}>Disponibilité</th>
                <th className={cn(TH, "text-right")}>Montant</th>
              </tr>
            </thead>
            <tbody>
              {data.lignes.length === 0 ? (
                <tr>
                  <td colSpan={6} className={cn(TD, "py-6 text-center text-[#64748b]")}>
                    Aucune opération.
                  </td>
                </tr>
              ) : (
                data.lignes.map((o, i) => (
                  <tr key={`${o.numero_reglement}-${o.ligne}-${i}`} className={LIGNE_SURVOL}>
                    <td className={TD} style={MONO}>
                      {dateFr(o.date_comptable)}
                    </td>
                    <td className={TD} style={MONO}>
                      {o.poste ?? "—"}
                    </td>
                    <td className={TD} style={MONO}>
                      {o.numero_reglement ?? "—"}
                    </td>
                    <td className={cn(TD, "max-w-[300px]")}>
                      <span className="block truncate" title={o.libelle ?? undefined}>
                        {o.libelle ?? "—"}
                      </span>
                      {o.matricule ? <span className="text-[11.5px] text-[#64748b]">{o.matricule}</span> : null}
                    </td>
                    <td className={TD} style={MONO}>
                      {o.disponibilite ?? "—"}
                    </td>
                    <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                      {formaterSelonUnite(o.montant, unite)}
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      </div>
    </div>
  );
}
