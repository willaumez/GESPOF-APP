import { FileUp, Loader2, RefreshCw } from "lucide-react";
import type { PresetAssurer, StatutAssurer } from "@/portails/Sof/api/extractions-assurer";
import { cn } from "@/shared/lib/utils";

const SOF_VERT = "#2a7f62";

function formaterDateHeure(iso: string | null): string {
  if (!iso) return "—";
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return iso;
  const jj = String(d.getDate()).padStart(2, "0");
  const mm = String(d.getMonth() + 1).padStart(2, "0");
  const aaaa = d.getFullYear();
  const hh = String(d.getHours()).padStart(2, "0");
  const mi = String(d.getMinutes()).padStart(2, "0");
  return `${jj}/${mm}/${aaaa} à ${hh}:${mi}`;
}

function formaterJour(iso: string | null | undefined): string {
  if (!iso) return "—";
  const [y, m, j] = iso.split("-");
  return `${j}/${m}/${y}`;
}

function libelleStatut(statut: StatutAssurer | null, mode: string | null): string {
  switch (statut) {
    case "frais":
    case "extrait":
      return mode === "apercu" ? "Aperçu, non enregistré dans la SROT" : "Enregistré";
    case "apercu":
      return "Aperçu, non enregistré dans la SROT";
    case "fige":
      return "Période figée";
    case "excel":
      return "Données importées (fichier Excel)";
    case "fichier":
      return "Source fichier uniquement";
    case "erreur":
      return "Chargement impossible";
    case "en_cours":
      return "Chargement en cours";
    default:
      return "";
  }
}

interface BandeauSourceDonneesProps {
  presets: PresetAssurer[];
  statutGlobal: StatutAssurer | null;
  mode: "enregistre" | "apercu" | null;
  message?: string | null;
  /** Affiche « Chargement… » sur le bouton pendant le chargement Oracle. */
  enChargement?: boolean;
  onRafraichir: () => void;
  onRemplacerParOracle?: () => void;
  onImporter?: () => void;
  className?: string;
}

export function BandeauSourceDonnees({
  presets,
  statutGlobal,
  mode,
  message,
  enChargement = false,
  onRafraichir,
  onRemplacerParOracle,
  onImporter,
  className,
}: BandeauSourceDonneesProps) {
  const principal = presets[0];
  const plage = principal?.plage_effective;
  const estErreur = statutGlobal === "erreur";
  const estApercu = mode === "apercu" || statutGlobal === "apercu";
  const estExcel = statutGlobal === "excel";
  const estFige = statutGlobal === "fige";

  const fond = estErreur
    ? "border-red-200 bg-red-50 text-red-900"
    : estApercu
      ? "border-amber-200 bg-amber-50 text-amber-950"
      : estExcel
        ? "border-sky-200 bg-sky-50 text-sky-950"
        : estFige
          ? "border-slate-200 bg-slate-50 text-slate-800"
          : "border-[#2a7f62]/20 bg-[#f0f7f4] text-[#0f172a]";

  const texte =
    estErreur && message
      ? message
      : estErreur
        ? `Chargement impossible (dernier lot : ${formaterDateHeure(principal?.extrait_le)}).`
      : estExcel
        ? `Données importées du fichier ${principal?.fichier_nom ?? "Excel"} le ${formaterDateHeure(principal?.extrait_le)}.`
        : `Oracle · chargé le ${formaterDateHeure(principal?.extrait_le)} · ${formaterJour(plage?.debut)} → ${formaterJour(plage?.fin)} · ${libelleStatut(statutGlobal, mode)}`;

  return (
    <div
      className={cn(
        "flex flex-wrap items-center justify-between gap-3 rounded-xl border px-4 py-3 text-[13px]",
        fond,
        className,
      )}
    >
      <p className="min-w-0 flex-1 leading-snug">{texte}</p>
      <div className="flex flex-wrap items-center gap-2">
        {(estExcel || estFige) && onRemplacerParOracle && (
          <button
            type="button"
            onClick={onRemplacerParOracle}
            disabled={enChargement}
            className="inline-flex h-8 items-center gap-1.5 rounded-md border border-current/20 bg-white/70 px-2.5 text-[12.5px] font-medium disabled:opacity-60"
          >
            {enChargement ? (
              <Loader2 className="size-3.5 animate-spin" />
            ) : (
              <RefreshCw className="size-3.5" />
            )}
            {enChargement
              ? "Chargement…"
              : estFige
                ? "Aperçu Oracle"
                : "Charger depuis Oracle"}
          </button>
        )}
        {!estExcel && !estFige && (
          <button
            type="button"
            onClick={onRafraichir}
            disabled={enChargement}
            className="inline-flex h-8 items-center gap-1.5 rounded-md border border-current/20 bg-white/70 px-2.5 text-[12.5px] font-medium disabled:opacity-60"
            style={{ color: SOF_VERT }}
          >
            {enChargement ? (
              <Loader2 className="size-3.5 animate-spin" />
            ) : (
              <RefreshCw className="size-3.5" />
            )}
            {enChargement ? "Chargement…" : "Charger depuis Oracle"}
          </button>
        )}
        {onImporter && (
          <button
            type="button"
            onClick={onImporter}
            disabled={enChargement}
            className="inline-flex h-8 items-center gap-1.5 rounded-md border border-current/20 bg-white/70 px-2.5 text-[12.5px] font-medium disabled:opacity-60"
          >
            <FileUp className="size-3.5" />
            Importer un fichier
          </button>
        )}
      </div>
    </div>
  );
}
