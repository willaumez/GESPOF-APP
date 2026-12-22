import { useState } from "react";
import { Link, useSearchParams } from "react-router-dom";
import { useQuery } from "@tanstack/react-query";
import { Loader2, Save } from "lucide-react";
import { toast } from "sonner";
import { SofPageHeader } from "@/portails/Sof/components/layout/SofPageHeader";
import { SofUniteSeg } from "@/portails/Sof/components/SofUniteSeg";
import { useContexteRequetesSof } from "@/portails/Sof/hooks/useContexteRequetesSof";
import { useAuth } from "@/shared/hooks/use-auth";
import { cn } from "@/shared/lib/utils";
import { formaterSelonUnite, libelleUniteCourt, parseMontant, UNITE_MONTANT_DEFAUT, type UniteMontant } from "@/portails/Sof/lib/unite-montant";
import type { ContexteRequetesSof } from "@/portails/Sof/api/commun/contexte-requetes";
import {
  optionsTofeTva,
  useEnregistrerRmpTva,
  useEnregistrerTauxTva,
  type ConversionTva,
  type MoisEtCumul,
  type NatureTofeTva,
  type SyntheseTofeTva,
} from "@/portails/Sof/api/recettes/traitement-tva";
import { RestesAPayerTva } from "@/portails/Sof/components/recettes-tva/RestesAPayerTva";
import { BarreOnglets, Chargement, Section, Vide } from "@/portails/Sof/components/traitement-recettes/elements";
import { BOUTON_VERT, CHAMP, ENTETE, LIGNE_SURVOL, LIGNE_TOTAL, MONO, TABLE, TD, TH, dateFr, messageErreur } from "@/portails/Sof/components/traitement-recettes/styles";

type Onglet = "tofe" | "rap" | "conversion";

const ONGLETS: Array<{ id: Onglet; libelle: string }> = [
  { id: "tofe", libelle: "Synthèse TOFE" },
  { id: "rap", libelle: "RAP TVA" },
  { id: "conversion", libelle: "Taux de change et RMP Assala" },
];

const TRAITEMENT = "/sof/recettes/tva/traitement";

/** Recettes › TVA › RAP et synthèse TOFE, à la date de fin de la barre du haut. */
export default function RapTofeTva() {
  const contexte = useContexteRequetesSof();
  const { hasAnyRole } = useAuth();
  const estChef = hasAnyRole(["CHEF_SOF"]);
  const [parametres, setParametres] = useSearchParams();
  const onglet: Onglet = ONGLETS.find((o) => o.id === parametres.get("onglet"))?.id ?? "tofe";
  const [unite, setUnite] = useState<UniteMontant>(UNITE_MONTANT_DEFAUT);
  const tofe = useQuery(optionsTofeTva(contexte));

  return (
    <div className="flex flex-col gap-[18px]">
      <SofPageHeader
        title="RAP et synthèse TOFE"
        description={`Remboursements de TVA au ${dateFr(contexte.fin)} : restes à payer, règlements et liquidations.`}
        onglets={
          <BarreOnglets
            nom="RAP et synthèse TOFE"
            onglets={ONGLETS}
            actif={onglet}
            onChange={(id) => {
              const p = new URLSearchParams(parametres);
              p.set("onglet", id);
              setParametres(p, { replace: true });
            }}
            fin={onglet === "conversion" ? null : <SofUniteSeg value={unite} onChange={setUnite} />}
          />
        }
      />
      <div role="tabpanel">
        {tofe.isPending ? (
          <Chargement />
        ) : tofe.isError ? (
          <Vide>{messageErreur(tofe.error)}</Vide>
        ) : onglet === "conversion" ? (
          <OngletConversion
            key={`${tofe.data.annee}-${tofe.data.mois}-${tofe.data.conversion.taux_usd_xaf}-${tofe.data.conversion.rmp_assala_usd}`}
            conversion={tofe.data.conversion}
            libelle={`${tofe.data.mois_libelle.toLowerCase()} ${tofe.data.annee}`}
            contexte={contexte}
            estChef={estChef}
          />
        ) : !tofe.data.execution ? (
          <Vide>
            {tofe.data.message} L’extraction se lance depuis{" "}
            <Link className="font-semibold text-[#1e6650] underline" to={TRAITEMENT}>
              Traitement du mois
            </Link>
            .
          </Vide>
        ) : onglet === "tofe" ? (
          <OngletTofe tofe={tofe.data} unite={unite} />
        ) : (
          <RestesAPayerTva contexte={contexte} unite={unite} />
        )}
      </div>
    </div>
  );
}

// ------------------------------------------------------------------ Synthèse TOFE

function OngletTofe({ tofe, unite }: { tofe: SyntheseTofeTva; unite: UniteMontant }) {
  const [nature, setNature] = useState<"petrole" | "hors_petrole">("hors_petrole");
  const n: NatureTofeTva = tofe.natures[nature];
  const montant = (m: string) => formaterSelonUnite(m, unite);

  const ligne = (libelle: string, valeurs: MoisEtCumul, detail?: string, gras = false) => (
    <tr className={gras ? LIGNE_TOTAL : LIGNE_SURVOL}>
      <td className={TD}>
        {libelle}
        {detail ? <span className="block text-[11.5px] font-normal text-[#64748b]">{detail}</span> : null}
      </td>
      <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
        {montant(valeurs.mois)}
      </td>
      <td className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
        {montant(valeurs.cumul)}
      </td>
    </tr>
  );

  return (
    <Section
      titre={`Synthèse TOFE, ${tofe.mois_libelle.toLowerCase()} ${tofe.annee}`}
      sousTitre={`Montants en ${libelleUniteCourt(unite)}.`}
      outils={
        <div className="flex gap-1 rounded-md border border-[#cbd5e1] bg-[#f8fafc] p-0.5" role="group" aria-label="Société">
          {(["hors_petrole", "petrole"] as const).map((id) => (
            <button
              key={id}
              type="button"
              aria-pressed={nature === id}
              onClick={() => setNature(id)}
              className={cn("h-7 rounded px-2.5 text-[12.5px] font-semibold", nature === id ? "bg-white text-[#1e6650] shadow-sm" : "text-[#475569]")}
            >
              {tofe.natures[id].libelle}
            </button>
          ))}
        </div>
      }
    >
      <div className="overflow-x-auto">
        <table className={cn(TABLE, "min-w-[560px]")}>
          <thead>
            <tr className={ENTETE}>
              <th className={cn(TH, "text-left")}>Rubrique</th>
              <th className={cn(TH, "text-right")}>{tofe.mois_libelle}</th>
              <th className={cn(TH, "text-right")}>Depuis janvier</th>
            </tr>
          </thead>
          <tbody>
            <tr className={LIGNE_SURVOL}>
              <td className={TD}>
                Restes à payer sur TVA
                <span className="block text-[11.5px] text-[#64748b]">Mandats émis jusqu’à la fin du mois, toutes années.</span>
              </td>
              <td colSpan={2} className={cn(TD, "text-right whitespace-nowrap")} style={MONO}>
                {montant(n.restes_a_payer)}
              </td>
            </tr>
            {ligne("Règlements courants", n.reglements_courants, "Mandats émis dans l’exercice.")}
            {ligne("Règlements arriérés", n.reglements_arrieres, "Mandats émis avant l’exercice.")}
            {ligne("Liquidations", n.liquidations, "Restes à payer + règlements courants.", true)}
            {n.recettes_a_repartir ? ligne("Recettes à répartir", n.recettes_a_repartir, `Ligne SROT ${tofe.ligne_a_repartir}, chaîne fiscale.`) : null}
          </tbody>
        </table>
      </div>
      {tofe.natures[nature] === tofe.natures.petrole ? (
        <p className="m-0 border-t border-[#e2e8f0] bg-[#f8fafc] px-4 py-2.5 text-[12.5px] text-[#475569]">
          RMP Assala du mois :{" "}
          {tofe.conversion.rmp_assala_xaf ? (
            <strong style={MONO}>{montant(tofe.conversion.rmp_assala_xaf)}</strong>
          ) : (
            "taux USD/XAF non saisi (onglet Taux de change et RMP Assala)."
          )}
        </p>
      ) : null}
    </Section>
  );
}

// ------------------------------------------------------------------ Taux de change et RMP Assala

/** Nombre saisi, ou null s'il est illisible ou nul. */
function positif(texte: string): number | null {
  const brut = texte.replace(/[\s\u00A0\u202F]/g, "");
  return /^\d+([.,]\d+)?$/.test(brut) && parseMontant(brut) > 0 ? parseMontant(brut) : null;
}

function OngletConversion({
  conversion,
  libelle,
  contexte,
  estChef,
}: {
  conversion: ConversionTva;
  libelle: string;
  contexte: ContexteRequetesSof;
  estChef: boolean;
}) {
  const initial = {
    usd: String(Number(conversion.rmp_assala_usd)),
    taux: conversion.taux_usd_xaf ? String(Number(conversion.taux_usd_xaf)).replace(".", ",") : "",
  };
  const [usd, setUsd] = useState(initial.usd);
  const [taux, setTaux] = useState(initial.taux);
  const enregistrerTaux = useEnregistrerTauxTva();
  const enregistrerRmp = useEnregistrerRmpTva();
  const enCours = enregistrerTaux.isPending || enregistrerRmp.isPending;

  // La RMP s'enregistre sur la période SROT ; sans elle pour ce mois, seul le taux est modifiable.
  const periodeDuMois = contexte.periodeId !== null && contexte.periode === contexte.fin?.slice(0, 7);
  const [nUsd, nTaux] = [positif(usd), positif(taux)];
  const tauxChange = taux !== initial.taux;
  const usdChange = periodeDuMois && (usd !== initial.usd || !conversion.rmp_assala_saisie);
  const valide = (!tauxChange || nTaux !== null) && (!usdChange || nUsd !== null);

  async function enregistrer() {
    try {
      if (usdChange && contexte.periodeId !== null) await enregistrerRmp.mutateAsync({ periode_id: contexte.periodeId, rmp_assala_usd: String(nUsd) });
      if (tauxChange) await enregistrerTaux.mutateAsync({ annee: conversion.annee, mois: conversion.mois, taux: String(nTaux) });
      toast.success("Taux et RMP Assala enregistrés.");
    } catch (e) {
      toast.error(messageErreur(e));
    }
  }

  const champ = (id: string, etiquette: string, valeur: string, onChange: (v: string) => void, modifiable: boolean, aide?: string) => (
    <div className="flex flex-col gap-1">
      <label htmlFor={id} className="text-[12.5px] font-semibold text-[#334155]">
        {etiquette}
      </label>
      <input
        id={id}
        inputMode="decimal"
        className={cn(CHAMP, "w-full text-right")}
        style={MONO}
        disabled={!modifiable}
        value={valeur}
        onChange={(e) => onChange(e.target.value)}
      />
      {aide ? <span className="text-[11.5px] text-[#64748b]">{aide}</span> : null}
    </div>
  );

  return (
    <div className="max-w-[560px]">
      <Section titre={`RMP Assala, ${libelle}`} sousTitre="Montant déclaré en USD, converti au taux moyen du mois.">
        <form
          className="flex flex-col gap-4 p-4"
          onSubmit={(e) => {
            e.preventDefault();
            void enregistrer();
          }}
        >
          {champ(
            "rmp-usd",
            "Montant USD",
            usd,
            setUsd,
            estChef && periodeDuMois,
            periodeDuMois
              ? conversion.rmp_assala_saisie
                ? undefined
                : "Montant par défaut, pas encore enregistré pour ce mois."
              : "Pas de période SROT pour ce mois : définissez l’exercice dans la barre du haut.",
          )}
          {champ("rmp-taux", "Taux moyen du mois : 1 USD = … XAF (BEAC)", taux, setTaux, estChef)}
          <div className="rounded-md border border-[#bfdccf] bg-[#f0f7f4] px-3 py-2.5 text-[13.5px] text-[#1e6650]">
            Montant converti :{" "}
            <strong style={MONO}>{nUsd !== null && nTaux !== null ? `${formaterSelonUnite((nUsd * nTaux).toFixed(2), "F")} FCFA` : "—"}</strong>
          </div>
          {estChef ? (
            <div className="flex justify-end">
              <button type="submit" className={BOUTON_VERT} disabled={enCours || !valide || (!tauxChange && !usdChange)}>
                {enCours ? <Loader2 size={16} className="animate-spin" /> : <Save size={16} />}
                Enregistrer
              </button>
            </div>
          ) : null}
        </form>
      </Section>
    </div>
  );
}
