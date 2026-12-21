import { useState } from "react";
import { Link, useSearchParams } from "react-router-dom";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { Check, Loader2, MessageSquare, Save } from "lucide-react";
import { toast } from "sonner";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { ExportExcel } from "@/portails/Sof/components/export/ExportExcel";
import {
  feuilleARepartir,
  feuilleControleDgi,
  feuilleLignesDgi,
  feuilleModesDgi,
} from "@/portails/Sof/lib/export-recettes";
import { SofUniteSeg } from "@/portails/Sof/components/SofUniteSeg";
import { ImportSource } from "@/portails/Sof/components/imports/ImportSource";
import { useContexteRequetesSof } from "@/portails/Sof/hooks/useContexteRequetesSof";
import { useAuth } from "@/shared/hooks/use-auth";
import { cn } from "@/shared/lib/utils";
import { formaterSelonUnite, libelleUniteCourt, parseMontant, UNITE_MONTANT_DEFAUT, type UniteMontant } from "@/portails/Sof/lib/unite-montant";
import type { ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";
import {
  clesFiscales,
  optionsRapprochementFiscal,
  useCommenterRapprochementFiscal,
  useEnregistrerDrhp,
  useValiderRapprochementFiscal,
  type ComparaisonMois,
  type RapprochementFiscal,
} from "@/portails/Sof/api/recettes/traitement-fiscal";
import { BarreOnglets, Chargement, Section, Vide } from "@/portails/Sof/components/traitement-recettes/elements";
import {
  BOUTON,
  BOUTON_VERT,
  CHAMP,
  ENTETE,
  LIGNE_SURVOL,
  LIGNE_TOTAL,
  MONO,
  TABLE,
  TD,
  TH,
  dateHeureFr,
  enPhrase,
  messageErreur,
  nul,
} from "@/portails/Sof/components/traitement-recettes/styles";

type Onglet = "mode" | "ligne" | "controle" | "drhp";

const ONGLETS: Array<{ id: Onglet; libelle: string }> = [
  { id: "mode", libelle: "Par mode de recouvrement" },
  { id: "ligne", libelle: "Par ligne SROT" },
  { id: "controle", libelle: "Contrôle Montant Impôt RD" },
  { id: "drhp", libelle: "Recettes à répartir (DRHP)" },
];

const MOIS = ["Janvier", "Février", "Mars", "Avril", "Mai", "Juin", "Juillet", "Août", "Septembre", "Octobre", "Novembre", "Décembre"];

function Ecart({ valeur, unite }: { valeur: string; unite: UniteMontant }) {
  return <span className={cn(nul(valeur) ? "text-[#047857]" : "font-semibold text-[#be123c]")}>{formaterSelonUnite(valeur, unite)}</span>;
}

/**
 * Recettes fiscales › Rapprochement DGI : montants de la chaîne du mois (GESPOF) contre le fichier
 * DGI importé, et saisie du montant DRHP des recettes à répartir.
 */
export default function RapprochementDgi() {
  const contexte = useContexteRequetesSof();
  const { hasAnyRole } = useAuth();
  const estChef = hasAnyRole(["CHEF_SOF"]);
  const [parametres, setParametres] = useSearchParams();
  const onglet: Onglet = ONGLETS.find((o) => o.id === parametres.get("onglet"))?.id ?? "mode";
  const [unite, setUnite] = useState<UniteMontant>(UNITE_MONTANT_DEFAUT);
  const requete = useQuery(optionsRapprochementFiscal(contexte));

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        title="Rapprochement DGI"
        description="Recettes des impôts calculées par GESPOF, comparées au fichier de la Direction Générale des Impôts."
        actions={
          <ExportExcel
            titre="Rapprochement DGI"
            fichier={`Rapprochement-DGI-${requete.data?.annee}-${String(requete.data?.mois).padStart(2, "0")}`}
            note="Montants enregistrés, en FCFA."
            feuilles={
              requete.data
                ? [
                    { id: "mode", libelle: "Par mode de recouvrement", lignes: () => feuilleModesDgi(requete.data) },
                    { id: "ligne", libelle: "Par ligne SROT", lignes: () => feuilleLignesDgi(requete.data) },
                    { id: "controle", libelle: "Contrôle Montant Impôt RD", lignes: () => feuilleControleDgi(requete.data, MOIS) },
                    { id: "drhp", libelle: "Recettes à répartir (DRHP)", lignes: () => feuilleARepartir(requete.data, MOIS) },
                  ]
                : []
            }
          />
        }
        onglets={
          <BarreOnglets
            nom="Rapprochement DGI"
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
        {requete.isPending ? (
          <Chargement />
        ) : requete.isError ? (
          <Vide>{messageErreur(requete.error)}</Vide>
        ) : onglet === "mode" ? (
          <OngletMode r={requete.data} unite={unite} contexte={contexte} estChef={estChef} />
        ) : onglet === "ligne" ? (
          <OngletLigne r={requete.data} unite={unite} />
        ) : onglet === "controle" ? (
          <OngletControle r={requete.data} unite={unite} />
        ) : (
          <OngletDrhp key={requete.data.annee} r={requete.data} unite={unite} />
        )}
      </div>
    </div>
  );
}

// ------------------------------------------------------------------ Par mode de recouvrement

function OngletMode({ r, unite, contexte, estChef }: { r: RapprochementFiscal; unite: UniteMontant; contexte: ContexteRequetesSof; estChef: boolean }) {
  const queryClient = useQueryClient();
  const commenter = useCommenterRapprochementFiscal(contexte);
  const valider = useValiderRapprochementFiscal(contexte);
  const [edition, setEdition] = useState<{ mode: string; texte: string } | null>(null);
  const titre = `${r.mois_libelle ?? ""} ${r.annee}`;
  const comparables = r.modes.filter((m) => m.comparable);
  const somme = (cle: "gespof" | "dgi" | "ecart") => comparables.reduce((s, m) => s + Number(m[cle]), 0).toFixed(2);

  async function enregistrer() {
    if (!edition || r.periode_id === null) return;
    try {
      await commenter.mutateAsync({ periode_id: r.periode_id, mode: edition.mode, commentaire: edition.texte });
      toast.success("Commentaire enregistré.");
      setEdition(null);
    } catch (e) {
      toast.error(messageErreur(e));
    }
  }

  async function lancerValidation() {
    if (r.periode_id === null) return;
    try {
      await valider.mutateAsync({ periode_id: r.periode_id });
      toast.success("Rapprochement validé.");
    } catch (e) {
      toast.error(messageErreur(e));
    }
  }

  const manque = [
    r.periode_id === null ? "Ce mois n’a pas de période SROT." : null,
    r.extraction ? null : "La chaîne du mois n’est pas faite : lancez Traitement du mois › Extraire.",
    r.fichier_dgi ? null : "Le fichier DGI du mois n’est pas importé.",
  ].filter(Boolean);

  return (
    <div className="flex flex-col gap-[18px]">
      {manque.length > 0 ? (
        <div className="rounded-lg border border-[#fde68a] bg-[#fffbeb] px-4 py-3 text-[13px] text-[#92400e]">{manque.join(" ")}</div>
      ) : null}
      {estChef && r.periode_id !== null ? (
        <ImportSource
          sourceCode="dgi-rapprochement"
          periodeId={r.periode_id}
          label={r.fichier_dgi ? "Remplacer le fichier DGI" : "Importer le fichier DGI"}
          onValide={() => void queryClient.invalidateQueries({ queryKey: clesFiscales.racine })}
        />
      ) : null}
      {r.a_revalider ? (
        <div role="alert" className="rounded-lg border border-[#fde68a] bg-[#fffbeb] px-4 py-3 text-[13px] text-[#92400e]">
          Les montants ont changé depuis la validation : vérifiez les écarts, puis validez de nouveau.
        </div>
      ) : null}
      <Section
        titre={`Par mode de recouvrement, ${titre}`}
        sousTitre={r.valide ? `Validé le ${dateHeureFr(r.valide_le)}${r.valide_par ? ` par ${r.valide_par}` : ""}` : "Un commentaire est obligatoire pour chaque écart avant de valider."}
        outils={
          estChef ? (
            <button
              type="button"
              className={BOUTON_VERT}
              disabled={valider.isPending || r.valide || manque.length > 0 || !r.ecarts_commentes}
              onClick={() => void lancerValidation()}
            >
              {valider.isPending ? <Loader2 size={16} className="animate-spin" /> : <Check size={16} />}
              {r.valide ? "Validé" : "Valider"}
            </button>
          ) : null
        }
      >
        <div className="overflow-x-auto">
          <table className={cn(TABLE, "min-w-[860px]")}>
            <thead>
              <tr className={ENTETE}>
                <th className={cn(TH, "text-left")}>Mode</th>
                <th className={cn(TH, "text-right")}>GESPOF</th>
                <th className={cn(TH, "text-right")}>DGI</th>
                <th className={cn(TH, "text-right")}>Écart</th>
                <th className={cn(TH, "w-[40%] text-left")}>Commentaire</th>
              </tr>
            </thead>
            <tbody>
              {comparables.map((m) => (
                <tr key={m.mode} className={LIGNE_SURVOL}>
                  <td className={cn(TD, "font-medium")}>{m.libelle}</td>
                  <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                    {formaterSelonUnite(m.gespof, unite)}
                  </td>
                  <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                    {formaterSelonUnite(m.dgi, unite)}
                  </td>
                  <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                    <Ecart valeur={m.ecart} unite={unite} />
                  </td>
                  <td className={TD}>
                    {edition?.mode === m.mode ? (
                      <span className="flex items-center gap-2">
                        <input
                          aria-label={`Commentaire ${m.libelle}`}
                          autoFocus
                          maxLength={1000}
                          className={cn(CHAMP, "min-w-0 flex-1")}
                          value={edition.texte}
                          onChange={(e) => setEdition({ mode: m.mode, texte: e.target.value })}
                          onKeyDown={(e) => {
                            if (e.key === "Enter") void enregistrer();
                            if (e.key === "Escape") setEdition(null);
                          }}
                        />
                        <button type="button" aria-label="Enregistrer le commentaire" className={cn(BOUTON, "h-[34px] px-2.5")} disabled={commenter.isPending} onClick={() => void enregistrer()}>
                          <Save size={15} />
                        </button>
                      </span>
                    ) : (
                      <span className="flex items-start justify-between gap-2">
                        <span className={cn(!m.commentaire && "text-[#94a3b8]")}>{m.commentaire ?? (nul(m.ecart) ? "—" : "À commenter")}</span>
                        {estChef && r.periode_id !== null ? (
                          <button
                            type="button"
                            aria-label={`Commenter ${m.libelle}`}
                            className="rounded p-1 text-[#1e6650] hover:bg-[#e3f1ea]"
                            onClick={() => setEdition({ mode: m.mode, texte: m.commentaire ?? "" })}
                          >
                            <MessageSquare size={15} />
                          </button>
                        ) : null}
                      </span>
                    )}
                  </td>
                </tr>
              ))}
              <tr className={LIGNE_TOTAL}>
                <td className={TD}>Total</td>
                {(["gespof", "dgi", "ecart"] as const).map((cle) => (
                  <td key={cle} className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                    {formaterSelonUnite(somme(cle), unite)}
                  </td>
                ))}
                <td className={TD} />
              </tr>
              {r.modes
                .filter((m) => !m.comparable)
                .map((m) => (
                  <tr key={m.mode} className="text-[#64748b] [&>td]:bg-white">
                    <td className={TD}>{m.libelle}</td>
                    <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                      {formaterSelonUnite(m.gespof, unite)}
                    </td>
                    <td className={cn(TD, "text-[12px]")} colSpan={3}>
                      Précomptes du Trésor : absents du fichier DGI, pour information.
                    </td>
                  </tr>
                ))}
            </tbody>
          </table>
        </div>
      </Section>
    </div>
  );
}

// ------------------------------------------------------------------ Par ligne SROT

function OngletLigne({ r, unite }: { r: RapprochementFiscal; unite: UniteMontant }) {
  const [mois, setMois] = useState(r.mois);
  const valeurs = (c: ComparaisonMois) => {
    const de = (s: string[]) => (mois === 0 ? s.reduce((a, b) => a + Number(b), 0).toFixed(2) : (s[mois - 1] ?? "0"));
    return { gespof: de(c.gespof), dgi: de(c.dgi), ecart: de(c.ecart) };
  };
  const lignes = r.lignes.map((l) => ({ ...l, v: valeurs(l) })).filter((l) => !nul(l.v.gespof) || !nul(l.v.dgi));

  return (
    <Section
      titre={`Par ligne SROT, ${mois === 0 ? `année ${r.annee}` : `${MOIS[mois - 1]} ${r.annee}`}`}
      sousTitre={`GESPOF : montant reporté dans la SROT, ajustements compris. Montants en ${libelleUniteCourt(unite)}.`}
      outils={
        <label className="flex flex-col gap-1 text-[11px] font-semibold tracking-[0.06em] text-[#64748b] uppercase">
          Mois
          <select aria-label="Mois" className={cn(CHAMP, "w-[160px] normal-case tracking-normal")} value={mois} onChange={(e) => setMois(Number(e.target.value))}>
            <option value={0}>Toute l’année</option>
            {MOIS.map((m, i) => (
              <option key={m} value={i + 1}>
                {m}
              </option>
            ))}
          </select>
        </label>
      }
    >
      <div className="overflow-x-auto">
        <table className={cn(TABLE, "min-w-[720px]")}>
          <thead>
            <tr className={ENTETE}>
              <th className={cn(TH, "text-left")}>Ligne SROT</th>
              <th className={cn(TH, "text-right")}>GESPOF</th>
              <th className={cn(TH, "text-right")}>DGI</th>
              <th className={cn(TH, "text-right")}>Écart</th>
            </tr>
          </thead>
          <tbody>
            {lignes.length === 0 ? (
              <tr>
                <td colSpan={4} className={cn(TD, "py-8 text-center text-[#64748b]")}>
                  Aucun montant, ni dans GESPOF ni dans le fichier DGI.
                </td>
              </tr>
            ) : (
              lignes.map((l) => (
                <tr key={l.code} className={LIGNE_SURVOL}>
                  <td className={TD}>
                    <span className="mr-2 font-semibold text-[#1e6650]" style={MONO}>
                      {l.code}
                    </span>
                    {l.libelle}
                  </td>
                  <td className={cn(TD, "text-right")} style={MONO}>
                    {formaterSelonUnite(l.v.gespof, unite)}
                  </td>
                  <td className={cn(TD, "text-right")} style={MONO}>
                    {formaterSelonUnite(l.v.dgi, unite)}
                  </td>
                  <td className={cn(TD, "text-right")} style={MONO}>
                    <Ecart valeur={l.v.ecart} unite={unite} />
                  </td>
                </tr>
              ))
            )}
          </tbody>
        </table>
      </div>
    </Section>
  );
}

// ------------------------------------------------------------------ Contrôle Montant Impôt RD

function OngletControle({ r, unite }: { r: RapprochementFiscal; unite: UniteMontant }) {
  return (
    <Section
      titre={`Contrôle « Montant Impôt RD », ${r.annee}`}
      sousTitre="Ligne 106 du RD Model : recettes hors pétrole − douanes + remboursements de TVA − assurance maladie − pensions, contre le total du fichier DGI."
    >
      <div className="overflow-x-auto">
        <table className={cn(TABLE, "min-w-[640px]")}>
          <thead>
            <tr className={ENTETE}>
              <th className={cn(TH, "text-left")}>Mois</th>
              <th className={cn(TH, "text-right")}>Montant Impôt RD</th>
              <th className={cn(TH, "text-right")}>Total DGI</th>
              <th className={cn(TH, "text-right")}>Écart</th>
            </tr>
          </thead>
          <tbody>
            {MOIS.map((m, i) => (
              <tr key={m} className={LIGNE_SURVOL}>
                <td className={cn(TD, i + 1 === r.mois && "font-semibold")}>{m}</td>
                <td className={cn(TD, "text-right")} style={MONO}>
                  {formaterSelonUnite(r.impot_rd.gespof[i] ?? "0", unite)}
                </td>
                <td className={cn(TD, "text-right")} style={MONO}>
                  {formaterSelonUnite(r.impot_rd.dgi[i] ?? "0", unite)}
                </td>
                <td className={cn(TD, "text-right")} style={MONO}>
                  <Ecart valeur={r.impot_rd.ecart[i] ?? "0"} unite={unite} />
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </Section>
  );
}

// ------------------------------------------------------------------ Recettes à répartir (DRHP)

function OngletDrhp({ r, unite }: { r: RapprochementFiscal; unite: UniteMontant }) {
  const a = r.a_repartir;
  const initial = a.drhp.map((m) => (m === null ? "" : String(Number(m))));
  const [saisies, setSaisies] = useState<string[]>(initial);
  const enregistrer = useEnregistrerDrhp();
  const modifie = saisies.some((s, i) => s !== initial[i]);

  /** parseMontant rend 0 pour un texte illisible : sans ce contrôle, une faute de frappe effacerait le mois. */
  const illisible = (s: string) => s.trim() !== "" && parseMontant(s) === 0 && !/^[-−]?[\s0.,]+$/.test(s.trim());

  async function sauver() {
    const faute = saisies.findIndex(illisible);
    if (faute >= 0) {
      toast.error(`Montant illisible : ${MOIS[faute]}.`);
      return;
    }
    try {
      await enregistrer.mutateAsync({ exercice: r.annee, montants: saisies.map((s) => parseMontant(s).toFixed(2)) });
      toast.success("Montants DRHP enregistrés.");
    } catch (e) {
      toast.error(messageErreur(e));
    }
  }

  return (
    <Section
      titre={`Recettes à répartir ${r.annee}, ligne ${a.ligne_srot}`}
      sousTitre={
        <>
          Reporté dans la SROT : <strong>{enPhrase(a.source_libelle)}</strong>, selon le{" "}
          <Link className="font-semibold text-[#1e6650] underline" to="/sof/referentiels/recettes-fiscales?onglet=identification">
            paramètre du référentiel
          </Link>
          .
        </>
      }
      outils={
        <>
          <button type="button" className={BOUTON} disabled={!modifie || enregistrer.isPending} onClick={() => setSaisies(initial)}>
            Annuler
          </button>
          <button type="button" className={BOUTON_VERT} disabled={!modifie || enregistrer.isPending} onClick={() => void sauver()}>
            {enregistrer.isPending ? <Loader2 size={16} className="animate-spin" /> : <Save size={16} />}
            Enregistrer
          </button>
        </>
      }
    >
      <div className="overflow-x-auto">
        <table className={cn(TABLE, "min-w-[680px]")}>
          <thead>
            <tr className={ENTETE}>
              <th className={cn(TH, "text-left")}>Mois</th>
              <th className={cn(TH, "text-right")}>Montant DRHP (FCFA)</th>
              <th className={cn(TH, "text-right")}>Calculé par la chaîne</th>
              <th className={cn(TH, "text-right")}>Écart</th>
            </tr>
          </thead>
          <tbody>
            {MOIS.map((m, i) => (
              <tr key={m} className={LIGNE_SURVOL}>
                <td className={cn(TD, i + 1 === r.mois && "font-semibold")}>{m}</td>
                <td className={cn(TD, "text-right")}>
                  <input
                    aria-label={`Montant DRHP ${m}`}
                    inputMode="decimal"
                    className={cn(CHAMP, "w-[200px] text-right")}
                    style={MONO}
                    value={saisies[i]}
                    onChange={(e) => setSaisies((s) => s.map((v, k) => (k === i ? e.target.value : v)))}
                  />
                </td>
                <td className={cn(TD, "text-right")} style={MONO}>
                  {formaterSelonUnite(a.calcule[i] ?? "0", unite)}
                </td>
                <td className={cn(TD, "text-right")} style={MONO}>
                  {saisies[i]?.trim() ? <Ecart valeur={(parseMontant(saisies[i]) - Number(a.calcule[i] ?? 0)).toFixed(2)} unite={unite} /> : "—"}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </Section>
  );
}
