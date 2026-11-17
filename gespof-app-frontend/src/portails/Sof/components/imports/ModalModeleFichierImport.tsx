import { Check, Minus, X } from "lucide-react";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/shared/components/ui/dialog";
import { MONO, SOF_VERT } from "@/portails/Sof/components/SofCards";
import {
  resumeModeleImport,
  type ColonneModeleImport,
} from "@/portails/Sof/components/imports/modele-fichier-import";

export type ModalModeleFichierImportProps = {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  /** Titre court (ex. source d'import). */
  titre?: string;
  fichierNom?: string | null;
  colonnes: ColonneModeleImport[];
  /** Lignes importées (si connues). */
  nbLignes?: number | null;
  nbAnomalies?: number | null;
  onContinuer?: () => void;
};

function IconeStatut({ st }: { st: ColonneModeleImport["statut"] }) {
  if (st === "ok")
    return <Check size={14} strokeWidth={2.5} className="text-[#1e6650]" />;
  if (st === "ko")
    return <X size={14} strokeWidth={2.5} className="text-[#b91c1c]" />;
  return <Minus size={14} strokeWidth={2.5} className="text-[#64748b]" />;
}

/**
 * Modal post-import : modèle de fichier attendu en table + conformité des en-têtes.
 */
export function ModalModeleFichierImport({
  open,
  onOpenChange,
  titre = "Modèle de fichier attendu",
  fichierNom,
  colonnes,
  nbLignes,
  nbAnomalies,
  onContinuer,
}: ModalModeleFichierImportProps) {
  const resume = resumeModeleImport(colonnes);
  const bandeau =
    resume.ko > 0
      ? {
          bg: "#fff1f2",
          fg: "#be123c",
          bd: "#fecaca",
          texte: `${resume.ko} en-tête(s) manquant(s) sur ${resume.total} · le fichier ne répond pas pleinement au modèle.`,
        }
      : resume.conforme
        ? {
            bg: "#ecfdf5",
            fg: "#047857",
            bd: "#a7f3d0",
            texte: `Conforme · ${resume.ok} / ${resume.total} en-têtes attendus présents.`,
          }
        : {
            bg: "#f8fafc",
            fg: "#475569",
            bd: "#e2e8f0",
            texte: `Modèle de référence · ${resume.total} en-tête(s) attendu(s).`,
          };

  function continuer() {
    onOpenChange(false);
    onContinuer?.();
  }

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="gap-0 overflow-hidden p-0 sm:max-w-[720px]">
        <DialogHeader className="gap-1 border-b border-[#e2e8f0] px-6 py-5 text-left">
          <DialogTitle
            className="text-[19px] font-semibold leading-snug text-[#0f172a]"
            style={{ fontFamily: '"IBM Plex Serif", serif' }}
          >
            {titre}
          </DialogTitle>
          <DialogDescription className="text-[13.5px] leading-relaxed text-[#64748b]">
            Vérifiez que le fichier importé respecte les en-têtes exigés avant de
            poursuivre.
            {fichierNom ? (
              <>
                {" "}
                Fichier :{" "}
                <span style={{ fontFamily: MONO }} className="text-[#0f172a]">
                  {fichierNom}
                </span>
              </>
            ) : null}
          </DialogDescription>
        </DialogHeader>

        <div className="flex flex-col gap-3 px-6 py-4">
          <div
            className="rounded-[10px] border px-3.5 py-2.5 text-[13px] leading-relaxed"
            style={{
              background: bandeau.bg,
              color: bandeau.fg,
              borderColor: bandeau.bd,
            }}
          >
            {bandeau.texte}
            {nbLignes != null ? (
              <span className="ml-1 text-[#64748b]">
                · {nbLignes.toLocaleString("fr-FR")} ligne(s)
                {nbAnomalies != null && nbAnomalies > 0
                  ? ` · ${nbAnomalies} anomalie(s)`
                  : ""}
              </span>
            ) : null}
          </div>

          <div className="max-h-[min(52vh,420px)] overflow-auto rounded-[10px] border border-[#e2e8f0]">
            <table className="w-full border-collapse text-[13px]">
              <thead>
                <tr className="sticky top-0 border-b border-[#e2e8f0] bg-[#f8fafc]">
                  <th className="w-12 px-3 py-2 text-left text-[11px] font-semibold uppercase tracking-[0.05em] text-[#64748b]">
                    #
                  </th>
                  <th className="px-3 py-2 text-left text-[11px] font-semibold uppercase tracking-[0.05em] text-[#64748b]">
                    En-tête attendu
                  </th>
                  <th className="px-3 py-2 text-left text-[11px] font-semibold uppercase tracking-[0.05em] text-[#64748b]">
                    Dans le fichier
                  </th>
                  <th className="w-[100px] px-3 py-2 text-left text-[11px] font-semibold uppercase tracking-[0.05em] text-[#64748b]">
                    Statut
                  </th>
                </tr>
              </thead>
              <tbody>
                {colonnes.map((c, i) => (
                  <tr
                    key={`${c.attendu}-${i}`}
                    className="border-b border-[#f1f5f9] last:border-0"
                  >
                    <td
                      className="px-3 py-2 text-[#94a3b8]"
                      style={{ fontFamily: MONO }}
                    >
                      {i + 1}
                    </td>
                    <td
                      className="px-3 py-2 font-medium text-[#0f172a]"
                      style={{ fontFamily: MONO }}
                    >
                      {c.attendu}
                    </td>
                    <td
                      className="px-3 py-2 text-[#475569]"
                      style={{ fontFamily: MONO }}
                    >
                      {c.trouve ?? (c.statut === "neu" ? "—" : "absent")}
                    </td>
                    <td className="px-3 py-2">
                      <span className="inline-flex items-center gap-1.5 text-[12.5px] font-medium text-[#334155]">
                        <IconeStatut st={c.statut} />
                        {c.statut === "ok"
                          ? "OK"
                          : c.statut === "ko"
                            ? "Manquant"
                            : "N/A"}
                      </span>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>

        <DialogFooter className="gap-2 border-t border-[#e2e8f0] bg-[#f8fafc] px-6 py-3.5 sm:justify-end">
          <button
            type="button"
            onClick={() => onOpenChange(false)}
            className="inline-flex h-9 items-center rounded-md border border-[#cbd5e1] bg-white px-3.5 text-[13px] font-semibold text-[#0f172a]"
          >
            Fermer
          </button>
          <button
            type="button"
            onClick={continuer}
            className="inline-flex h-9 items-center rounded-md px-3.5 text-[13px] font-semibold text-white"
            style={{
              background: `linear-gradient(180deg, ${SOF_VERT} 0%, #1e6650 100%)`,
            }}
          >
            Continuer
          </button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
