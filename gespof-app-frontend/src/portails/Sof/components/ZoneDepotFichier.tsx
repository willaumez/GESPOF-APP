import { forwardRef, useImperativeHandle, useRef, useState } from "react";
import { Upload } from "lucide-react";
import { cn } from "@/shared/lib/utils";

const ACCEPT_DEFAUT =
  ".xlsx,.xls,.csv,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel";

export type ZoneDepotFichierHandle = {
  ouvrir: () => void;
};

type Props = {
  disabled?: boolean;
  onFichier: (fichier: File) => void;
  accept?: string;
  /** Libellé aria / titre court (ex. « SRP / DRAP »). */
  ariaLabel?: string;
  titre?: string;
  sousTitre?: string;
  className?: string;
};

/**
 * Zone drag-and-drop + clic pour choisir un fichier (.xlsx / .csv).
 * Utilisée sous l’aperçu Excel des dialogues d’import SOF.
 */
export const ZoneDepotFichier = forwardRef<ZoneDepotFichierHandle, Props>(
  function ZoneDepotFichier(
    {
      disabled = false,
      onFichier,
      accept = ACCEPT_DEFAUT,
      ariaLabel = "Déposer le fichier",
      titre = "Glissez-déposez le fichier ici",
      sousTitre = "ou cliquez pour parcourir · .xlsx / .csv",
      className,
    },
    ref,
  ) {
    const inputRef = useRef<HTMLInputElement>(null);
    const [glisse, setGlisse] = useState(false);

    useImperativeHandle(ref, () => ({
      ouvrir: () => {
        if (!disabled) inputRef.current?.click();
      },
    }));

    const accepter = (f: File | null | undefined) => {
      if (!f || disabled) return;
      onFichier(f);
    };

    return (
      <>
        <input
          ref={inputRef}
          type="file"
          accept={accept}
          className="hidden"
          disabled={disabled}
          onChange={(e) => {
            const f = e.target.files?.[0];
            e.target.value = "";
            accepter(f);
          }}
        />
        <button
          type="button"
          disabled={disabled}
          aria-label={ariaLabel}
          onClick={() => inputRef.current?.click()}
          onDragEnter={(e) => {
            e.preventDefault();
            if (!disabled) setGlisse(true);
          }}
          onDragOver={(e) => {
            e.preventDefault();
            if (!disabled) setGlisse(true);
          }}
          onDragLeave={() => setGlisse(false)}
          onDrop={(e) => {
            e.preventDefault();
            setGlisse(false);
            accepter(e.dataTransfer.files?.[0]);
          }}
          className={cn(
            "flex min-h-[140px] w-full flex-col items-center justify-center gap-2 rounded-[12px] border-2 border-dashed px-6 py-8 text-center transition-colors",
            glisse
              ? "border-[#2a7f62] bg-[#f0f7f4]"
              : "border-[#cbd5e1] bg-white hover:border-[#94a3b8] hover:bg-[#f8fafc]",
            disabled && "pointer-events-none opacity-70",
            className,
          )}
        >
          <Upload className="size-8 text-[#64748b]" strokeWidth={1.6} />
          <span className="text-[14px] font-semibold text-[#0f172a]">{titre}</span>
          <span className="text-[12.5px] text-[#64748b]">{sousTitre}</span>
        </button>
      </>
    );
  },
);
