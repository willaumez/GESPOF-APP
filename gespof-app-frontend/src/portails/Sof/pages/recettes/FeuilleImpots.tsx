import { useMemo, useState } from "react";
import { useSearchParams } from "react-router-dom";
import { useQuery } from "@tanstack/react-query";
import { Loader2 } from "lucide-react";
import { toast } from "sonner";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { ExportExcel } from "@/portails/Sof/components/export/ExportExcel";
import { SofUniteSeg } from "@/portails/Sof/components/SofUniteSeg";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/shared/components/ui/dialog";
import { useContexteRequetesSof } from "@/portails/Sof/hooks/useContexteRequetesSof";
import { useAuth } from "@/shared/hooks/use-auth";
import { cn } from "@/shared/lib/utils";
import { formaterSelonUnite, libelleUniteCourt, type UniteMontant } from "@/portails/Sof/lib/unite-montant";
import { feuilleAjustements, feuilleParNature } from "@/portails/Sof/lib/export-recettes";
import { feuilleImpots, ventilationParNature } from "@/portails/Sof/lib/feuille-impots";
import type { ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";
import { apiReferentielFiscal, clesReferentielFiscal } from "@/portails/Sof/api/referentiels/referentielFiscal";
import {
  optionsEtatImpots,
  useAjusterFiscal,
  type EtatImpots,
  type LigneImpots,
  type SaisieFiscale,
} from "@/portails/Sof/api/recettes/traitement-fiscal";
import { BarreOnglets, Chargement, DialogConfirmation, Recherche, SaisieMotif, Section, Vide } from "@/portails/Sof/components/traitement-recettes/elements";
import {
  BOUTON,
  BOUTON_VERT,
  CHAMP,
  DIALOG,
  DIALOG_CORPS,
  DIALOG_PIED,
  ENTETE,
  FOND_MOIS_PERIODE,
  LIGNE_SURVOL,
  LIGNE_TOTAL,
  MONO,
  PETIT_BOUTON,
  TABLE,
  TD,
  TH,
  TH_MOIS_PERIODE,
  dateHeureFr,
  indexMoisPeriode,
  enPhrase,
  erreursChamps,
  messageErreur,
  nul,
} from "@/portails/Sof/components/traitement-recettes/styles";

type Onglet = "feuille" | "nature" | "ajustements";

const ONGLETS: Array<{ id: Onglet; libelle: string }> = [
  { id: "feuille", libelle: "Feuille Impôts" },
  { id: "nature", libelle: "Par nature" },
  { id: "ajustements", libelle: "Ajustements" },
];

/** Première colonne figée au défilement horizontal. */
const FIGEE = "sticky left-0 z-[1]";

/** Mois couvert par une période clôturée : plus d'ajustement possible. */
function moisCloture(etat: EtatImpots, mois: number): boolean {
  const cle = `${etat.annee}-${String(mois).padStart(2, "0")}`;
  return etat.executions.some((e) => e.statut === "CLOTUREE" && e.debut.slice(0, 7) <= cle && e.fin.slice(0, 7) >= cle);
}

/**
 * Recettes fiscales › Feuille Impôts et SROT : montants de l'exercice par ligne SROT et par mois,
 * calculés par la chaîne du mois, avec les ajustements du chef SOF ; ce sont les montants reportés.
 */
export default function FeuilleImpots() {
  const contexte = useContexteRequetesSof();
  const { hasAnyRole } = useAuth();
  const estChef = hasAnyRole(["CHEF_SOF"]);
  const [parametres, setParametres] = useSearchParams();
  const onglet: Onglet = ONGLETS.find((o) => o.id === parametres.get("onglet"))?.id ?? "feuille";
  const [unite, setUnite] = useState<UniteMontant>("M");
  const etat = useQuery(optionsEtatImpots(contexte));
  const referentiel = useQuery({
    queryKey: clesReferentielFiscal.options(),
    queryFn: ({ signal }) => apiReferentielFiscal.options(signal),
  });
  const reglages = useQuery({
    queryKey: clesReferentielFiscal.parametres(),
    queryFn: ({ signal }) => apiReferentielFiscal.parametres(signal),
  });

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        title="Feuille Impôts et SROT"
        description={`Exercice ${etat.data?.annee ?? "…"} : montants reportés dans la SROT, hors pétrole et douanes.`}
        actions={
          <ExportExcel
            titre="Feuille Impôts et SROT"
            fichier={`Feuille-Impots-${etat.data?.annee ?? ""}`}
            note="Feuille « Impôts » au format du RD Model, en millions ; les autres feuilles sont en FCFA."
            feuilles={
              etat.data && referentiel.data && reglages.data
                ? [
                    {
                      id: "impots",
                      libelle: "Impôts",
                      entetes: 2,
                      largeurs: [48, 8, ...Array.from({ length: 12 }, () => 14)],
                      format: "#,##0.00",
                      lignes: () => feuilleImpots(etat.data, referentiel.data.codes_rf, reglages.data.code_rf_a_repartir),
                    },
                    { id: "nature", libelle: "Par nature", lignes: () => feuilleParNature(etat.data) },
                    { id: "ajustements", libelle: "Ajustements", lignes: () => feuilleAjustements(etat.data) },
                  ]
                : []
            }
          />
        }
        onglets={
          <BarreOnglets
            nom="Feuille Impôts et SROT"
            onglets={ONGLETS}
            actif={onglet}
            onChange={(id) => {
              const p = new URLSearchParams(parametres);
              p.set("onglet", id);
              setParametres(p, { replace: true });
            }}
            fin={<SofUniteSeg value={unite} onChange={setUnite} />}
          />
        }
      />
      <div role="tabpanel">
        {etat.isPending ? (
          <Chargement />
        ) : etat.isError ? (
          <Vide>{messageErreur(etat.error)}</Vide>
        ) : onglet === "feuille" ? (
          <OngletFeuille etat={etat.data} unite={unite} contexte={contexte} estChef={estChef} />
        ) : onglet === "nature" ? (
          <OngletNature etat={etat.data} unite={unite} courant={indexMoisPeriode(contexte.fin, etat.data.annee)} />
        ) : (
          <OngletAjustements etat={etat.data} unite={unite} contexte={contexte} estChef={estChef} />
        )}
      </div>
    </div>
  );
}

// ------------------------------------------------------------------ Feuille Impôts

const styleMois = (i: number, courant: number | null) => (i === courant ? { ...MONO, ...FOND_MOIS_PERIODE } : MONO);

function EnteteMois({ etat, premieres, courant }: { etat: EtatImpots; premieres: string[]; courant: number | null }) {
  return (
    <thead>
      <tr className={ENTETE}>
        {premieres.map((titre, i) => (
          <th key={titre} className={cn(TH, "text-left", i === 0 && `${FIGEE} z-[2]`)}>
            {titre}
          </th>
        ))}
        {etat.mois.map((m, i) => (
          <th
            key={m}
            className={cn(TH, "text-right", !etat.mois_extraits.includes(i + 1) && "text-[#a7cfbf]", i === courant && TH_MOIS_PERIODE)}
            title={etat.mois_extraits.includes(i + 1) ? undefined : "Mois non extrait"}>
            {m}
          </th>
        ))}
        <th className={cn(TH, "text-right")}>Total</th>
      </tr>
    </thead>
  );
}

function OngletFeuille({ etat, unite, contexte, estChef }: { etat: EtatImpots; unite: UniteMontant; contexte: ContexteRequetesSof; estChef: boolean }) {
  const [cellule, setCellule] = useState<{ code: string; mois: number } | null>(null);
  const lignes = useMemo(() => new Map(etat.lignes.map((l) => [l.code, l])), [etat.lignes]);
  const montant = (m: string) => (nul(m) ? "-" : formaterSelonUnite(m, unite));
  const ouverte = cellule ? lignes.get(cellule.code) : undefined;
  const courant = indexMoisPeriode(contexte.fin, etat.annee);

  return (
    <>
      <Section
        titre={`Feuille Impôts ${etat.annee}`}
        sousTitre={`Montants en ${libelleUniteCourt(unite)}. Cliquez un montant pour voir son détail${estChef ? " ou l’ajuster" : ""}.`}
        outils={
          <span className="flex flex-wrap gap-x-4 gap-y-1 pb-1 text-[12px] text-[#475569]">
            <span>
              <span className="mr-1 inline-block size-2 rounded-full bg-[#f59e0b]" />
              ajusté
            </span>
            <span>
              <span className="mr-1 inline-block size-2 rounded-full bg-[#6366f1]" />
              repris d’une saisie antérieure
            </span>
          </span>
        }
      >
        <div className="overflow-x-auto">
          <table className={cn(TABLE, "min-w-[1500px] text-[12px]")}>
            <EnteteMois etat={etat} premieres={["Ligne SROT"]} courant={courant} />
            <tbody>
              {etat.arbre.map((n) => {
                const ligne = n.code ? lignes.get(n.code) : undefined;
                return (
                  <tr key={n.ligne_rd} className={ligne ? LIGNE_SURVOL : "[&>td]:bg-[#f1f5f9] font-semibold text-[#0f172a]"}>
                    <td className={cn(TD, FIGEE, "min-w-[270px]")} style={{ paddingLeft: 10 + n.niveau * 16 }}>
                      {n.code ? (
                        <span className="mr-2 font-semibold text-[#1e6650]" style={MONO}>
                          {n.code}
                        </span>
                      ) : null}
                      {n.libelle}
                    </td>
                    {n.montants.map((m, i) => (
                      <td key={etat.mois[i]} className={cn(TD, "p-0 text-right whitespace-nowrap")} style={styleMois(i, courant)}>
                        {ligne ? (
                          <button
                            type="button"
                            aria-label={`${n.code} ${etat.mois[i]}`}
                            className="w-full px-2 py-1.5 text-right hover:bg-[#e3f1ea]"
                            onClick={() => setCellule({ code: ligne.code, mois: i + 1 })}
                          >
                            {!nul(ligne.ajustement[i]) ? <span className="mr-1.5 inline-block size-1.5 rounded-full bg-[#f59e0b] align-middle" title="Ajusté" /> : null}
                            {ligne.reprise[i] !== null ? <span className="mr-1.5 inline-block size-1.5 rounded-full bg-[#6366f1] align-middle" title="Repris d’une saisie antérieure" /> : null}
                            {montant(m)}
                          </button>
                        ) : (
                          <span className="px-2">{montant(m)}</span>
                        )}
                      </td>
                    ))}
                    <td className={cn(TD, "text-right font-semibold whitespace-nowrap")} style={MONO}>
                      {montant(n.cumul)}
                    </td>
                  </tr>
                );
              })}
              <tr className={LIGNE_TOTAL}>
                <td className={cn(TD, FIGEE)}>TOTAL DES IMPÔTS HORS PÉTROLE</td>
                {etat.total.montants.map((m, i) => (
                  <td key={etat.mois[i]} className={cn(TD, "text-right whitespace-nowrap")} style={styleMois(i, courant)}>
                    {montant(m)}
                  </td>
                ))}
                <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                  {montant(etat.total.cumul)}
                </td>
              </tr>
              {etat.non_reporte.montants.some((m) => !nul(m)) ? (
                <tr className="text-[#b45309] [&>td]:bg-[#fffbeb]">
                  <td className={cn(TD, FIGEE)}>Non reporté : natures pétrolières</td>
                  {etat.non_reporte.montants.map((m, i) => (
                    <td key={etat.mois[i]} className={cn(TD, "text-right whitespace-nowrap")} style={styleMois(i, courant)}>
                      {montant(m)}
                    </td>
                  ))}
                  <td className={TD} />
                </tr>
              ) : null}
            </tbody>
          </table>
        </div>
      </Section>
      {cellule && ouverte ? (
        <DialogCellule etat={etat} ligne={ouverte} mois={cellule.mois} unite={unite} contexte={contexte} estChef={estChef} onFermer={() => setCellule(null)} />
      ) : null}
    </>
  );
}

function DialogCellule({
  etat,
  ligne,
  mois,
  unite,
  contexte,
  estChef,
  onFermer,
}: {
  etat: EtatImpots;
  ligne: LigneImpots;
  mois: number;
  unite: UniteMontant;
  contexte: ContexteRequetesSof;
  estChef: boolean;
  onFermer: () => void;
}) {
  const i = mois - 1;
  const ajuster = useAjusterFiscal(contexte);
  const cloture = moisCloture(etat, mois);
  const aRepartir = ligne.code === etat.a_repartir.ligne_srot;
  const reprise = ligne.reprise[i] ?? null;
  const [montant, setMontant] = useState(nul(ligne.ajustement[i]) ? "" : String(Number(ligne.ajustement[i])));
  const [motif, setMotif] = useState("");
  const [erreurs, setErreurs] = useState<Record<string, string>>({});
  const details = ligne.detail.filter((d) => d.montants.some((m, k) => k === i && !nul(m)));

  async function enregistrer(levee: boolean) {
    setErreurs({});
    try {
      const commun = { annee: etat.annee, mois, ligne_srot: ligne.code, motif: motif.trim() };
      const res = await ajuster.mutateAsync(levee ? { ...commun, action: "lever_reprise" } : { ...commun, montant: montant.trim() || "0" });
      toast.success(res.message);
      onFermer();
    } catch (e) {
      const champs = erreursChamps(e);
      setErreurs(Object.keys(champs).length > 0 ? champs : { general: messageErreur(e) });
    }
  }

  const rangee = (libelle: string, valeur: string | null, gras = false) => (
    <div className={cn("flex items-center justify-between gap-3 border-b border-[#eef2f4] py-1.5 text-[13px]", gras && "font-semibold")}>
      <span>{libelle}</span>
      <span style={MONO}>{valeur === null ? "—" : formaterSelonUnite(valeur, unite)}</span>
    </div>
  );

  return (
    <Dialog open onOpenChange={(o) => (o ? undefined : onFermer())}>
      <DialogContent className={DIALOG}>
        <div className={DIALOG_CORPS}>
          <DialogHeader>
            <DialogTitle>
              {ligne.code} · {ligne.libelle}
            </DialogTitle>
            <DialogDescription>
              {etat.mois[i]} {etat.annee}, en {libelleUniteCourt(unite)}
              {cloture ? " · mois clôturé" : ""}
            </DialogDescription>
          </DialogHeader>
          <div>
            {rangee("Calculé par la chaîne", ligne.calcule[i] ?? null)}
            {aRepartir ? rangee("Montant DRHP saisi", etat.a_repartir.drhp[i] ?? null) : null}
            {reprise !== null ? rangee("Repris d’une saisie antérieure", reprise) : null}
            {rangee("Ajustement", ligne.ajustement[i] ?? null)}
            {rangee("Reporté dans la SROT", ligne.total[i] ?? null, true)}
          </div>
          {aRepartir ? <p className="m-0 text-[12.5px] text-[#64748b]">Source de cette ligne : {enPhrase(etat.a_repartir.source_libelle)} (paramètre du référentiel).</p> : null}
          {reprise !== null ? (
            <p className="m-0 rounded-md border border-[#c7d2fe] bg-[#eef2ff] px-3 py-2 text-[12.5px] text-[#3730a3]">
              Ce mois a été saisi avant la chaîne : son total est conservé. Levez la reprise pour suivre le montant calculé.
            </p>
          ) : null}

          <div>
            <h3 className="m-0 mb-1.5 text-[12px] font-semibold tracking-[0.04em] text-[#64748b] uppercase">Détail du montant calculé</h3>
            {details.length === 0 ? (
              <p className="m-0 text-[13px] text-[#64748b]">Aucune opération retenue sur cette ligne.</p>
            ) : (
              <table className={TABLE}>
                <tbody>
                  {details.flatMap((d) => [
                    <tr key={d.code_rf ?? "direct"} className="font-semibold [&>td]:bg-[#f8fafc]">
                      <td className={TD}>
                        {d.code_rf ? <span style={MONO}>{d.code_rf} </span> : null}
                        {d.libelle}
                      </td>
                      <td className={cn(TD, "text-right")} style={MONO}>
                        {formaterSelonUnite(d.montants[i] ?? "0", unite)}
                      </td>
                    </tr>,
                    ...d.natures
                      .filter((n) => !nul(n.montants[i]))
                      .map((n) => (
                        <tr key={`${d.code_rf}-${n.table}-${n.nature}`}>
                          <td className={cn(TD, "pl-7")}>
                            {n.table ? <span style={MONO}>{`${n.table}/${n.nature} `}</span> : null}
                            {n.libelle}
                          </td>
                          <td className={cn(TD, "text-right")} style={MONO}>
                            {formaterSelonUnite(n.montants[i] ?? "0", unite)}
                          </td>
                        </tr>
                      )),
                  ])}
                </tbody>
              </table>
            )}
          </div>

          {estChef && !cloture ? (
            <div className="flex flex-col gap-3 rounded-md border border-[#e2e8f0] p-3">
              <label className="flex flex-col gap-1.5 text-[13px] font-semibold text-[#334155]">
                Ajustement, en FCFA (négatif pour retrancher, 0 pour supprimer)
                <input
                  aria-label="Ajustement"
                  inputMode="decimal"
                  className={cn(CHAMP, "w-[220px] text-right font-normal")}
                  style={MONO}
                  value={montant}
                  onChange={(e) => setMontant(e.target.value)}
                />
                {erreurs.montant ? (
                  <span role="alert" className="text-[12px] font-normal text-[#be123c]">
                    {erreurs.montant}
                  </span>
                ) : null}
              </label>
              <SaisieMotif valeur={motif} onChange={setMotif} erreur={erreurs.motif} />
            </div>
          ) : null}
          {erreurs.general ?? erreurs.ligne_srot ? (
            <p role="alert" className="m-0 text-[13px] text-[#b91c1c]">
              {erreurs.general ?? erreurs.ligne_srot}
            </p>
          ) : null}
        </div>
        <DialogFooter className={DIALOG_PIED}>
          <button type="button" className={BOUTON} onClick={onFermer}>
            Fermer
          </button>
          {estChef && !cloture ? (
            <>
              {reprise !== null ? (
                <button type="button" className={BOUTON} disabled={ajuster.isPending || motif.trim() === ""} onClick={() => void enregistrer(true)}>
                  Lever la reprise
                </button>
              ) : null}
              <button type="button" className={BOUTON_VERT} disabled={ajuster.isPending || motif.trim() === ""} onClick={() => void enregistrer(false)}>
                {ajuster.isPending ? <Loader2 size={16} className="animate-spin" /> : null}
                Enregistrer l’ajustement
              </button>
            </>
          ) : null}
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

// ------------------------------------------------------------------ Par nature

function OngletNature({ etat, unite, courant }: { etat: EtatImpots; unite: UniteMontant; courant: number | null }) {
  const [recherche, setRecherche] = useState<string>();
  const natures = useMemo(() => ventilationParNature(etat), [etat]);
  const terme = (recherche ?? "").toLowerCase();
  const visibles = natures.filter((n) => `${n.table}/${n.nature} ${n.libelle} ${n.code_rf} ${n.ligne_srot}`.toLowerCase().includes(terme));
  const montant = (m: number) => (Math.abs(m) < 0.005 ? "-" : formaterSelonUnite(m, unite));

  if (natures.length === 0) return <Vide>Aucune extraction pour l’exercice {etat.annee}.</Vide>;
  return (
    <Section
      titre={`Ventilation par nature ${etat.annee}`}
      sousTitre={`Montants calculés par la chaîne, avant ajustement, en ${libelleUniteCourt(unite)}.`}
      outils={<Recherche valeur={recherche} onChange={setRecherche} placeholder="Nature (52/81), libellé, code RF, ligne…" />}
    >
      <div className="overflow-x-auto">
        <table className={cn(TABLE, "min-w-[1600px] text-[12px]")}>
          <EnteteMois etat={etat} premieres={["Nature", "Code RF", "Ligne"]} courant={courant} />
          <tbody>
            {visibles.map((n) => (
              <tr key={n.cle} className={LIGNE_SURVOL}>
                <td className={cn(TD, FIGEE, "min-w-[280px]")}>
                  {n.table ? (
                    <span className="mr-2 font-semibold" style={MONO}>
                      {n.table}/{n.nature}
                    </span>
                  ) : null}
                  {n.libelle}
                </td>
                <td className={TD} style={MONO}>
                  {n.code_rf ?? "—"}
                </td>
                <td className={cn(TD, "font-semibold text-[#1e6650]")} style={MONO}>
                  {n.ligne_srot ?? "—"}
                </td>
                {n.montants.map((m, i) => (
                  <td key={etat.mois[i]} className={cn(TD, "text-right whitespace-nowrap")} style={styleMois(i, courant)}>
                    {montant(m)}
                  </td>
                ))}
                <td className={cn(TD, "text-right font-semibold whitespace-nowrap")} style={MONO}>
                  {montant(n.cumul)}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </Section>
  );
}

// ------------------------------------------------------------------ Ajustements

function OngletAjustements({ etat, unite, contexte, estChef }: { etat: EtatImpots; unite: UniteMontant; contexte: ContexteRequetesSof; estChef: boolean }) {
  const ajuster = useAjusterFiscal(contexte);
  const [aRetirer, setARetirer] = useState<SaisieFiscale | null>(null);
  const libelles = useMemo(() => new Map(etat.lignes.map((l) => [l.code, l.libelle])), [etat.lignes]);

  if (etat.saisies.length === 0) return <Vide>Aucun ajustement, aucune reprise et aucun montant DRHP pour l’exercice {etat.annee}.</Vide>;
  return (
    <>
      <Section titre={`Ajustements ${etat.annee}`} sousTitre="Montants saisis : ajustements, reprises de saisies antérieures à la chaîne, montants DRHP.">
        <div className="overflow-x-auto">
          <table className={cn(TABLE, "min-w-[900px]")}>
            <thead>
              <tr className={ENTETE}>
                {["Mois", "Ligne SROT", "Type"].map((t) => (
                  <th key={t} className={cn(TH, "text-left")}>
                    {t}
                  </th>
                ))}
                <th className={cn(TH, "text-right")}>Montant</th>
                <th className={cn(TH, "text-left")}>Motif</th>
                <th className={cn(TH, "text-left")}>Par</th>
                {estChef ? <th className={cn(TH, "text-right")}>Action</th> : null}
              </tr>
            </thead>
            <tbody>
              {etat.saisies.map((s) => (
                <tr key={`${s.mois}-${s.ligne_srot}-${s.genre}`} className={LIGNE_SURVOL}>
                  <td className={TD}>{etat.mois[s.mois - 1]}</td>
                  <td className={TD}>
                    <span className="font-semibold text-[#1e6650]" style={MONO}>
                      {s.ligne_srot}
                    </span>{" "}
                    {libelles.get(s.ligne_srot)}
                  </td>
                  <td className={TD}>{s.genre_libelle}</td>
                  <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                    {formaterSelonUnite(s.montant, unite)}
                  </td>
                  <td className={TD}>{s.motif ?? "—"}</td>
                  <td className={cn(TD, "text-[12px]")}>
                    {s.saisi_par ?? "—"}
                    <span className="block text-[#64748b]">{dateHeureFr(s.saisi_le)}</span>
                  </td>
                  {estChef ? (
                    <td className={cn(TD, "text-right")}>
                      {s.genre !== "DRHP" && !moisCloture(etat, s.mois) ? (
                        <button type="button" className={PETIT_BOUTON} onClick={() => setARetirer(s)}>
                          {s.genre === "REPRISE" ? "Lever" : "Supprimer"}
                        </button>
                      ) : null}
                    </td>
                  ) : null}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </Section>
      {aRetirer ? (
        <DialogConfirmation
          titre={aRetirer.genre === "REPRISE" ? "Lever la reprise ?" : "Supprimer l’ajustement ?"}
          description={`Ligne ${aRetirer.ligne_srot}, ${etat.mois[aRetirer.mois - 1]} ${etat.annee}. Le montant reporté suivra ${aRetirer.genre === "REPRISE" ? "la chaîne" : "la chaîne, sans cet ajustement"}.`}
          bouton={aRetirer.genre === "REPRISE" ? "Lever la reprise" : "Supprimer"}
          avecMotif
          onConfirmer={async (motif) => {
            const commun = { annee: etat.annee, mois: aRetirer.mois, ligne_srot: aRetirer.ligne_srot, motif };
            const res = await ajuster.mutateAsync(aRetirer.genre === "REPRISE" ? { ...commun, action: "lever_reprise" } : { ...commun, montant: "0" });
            toast.success(res.message);
          }}
          onFermer={() => setARetirer(null)}
        />
      ) : null}
    </>
  );
}
