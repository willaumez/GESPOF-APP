import { cn } from "@/shared/lib/utils";

type Props = {
  value: string;
  onChange: (iso: string) => void;
  className?: string;
  disabled?: boolean;
  readOnly?: boolean;
  id?: string;
  "aria-label"?: string;
};

/**
 * Champ date SOF — même saisie que `<input type="date">` (calendrier natif),
 * affichage forcé JJ/MM/AAAA via lang=fr-FR.
 */
export function SofDateInput({
  value,
  onChange,
  className,
  disabled,
  readOnly,
  id,
  "aria-label": ariaLabel,
}: Props) {
  return (
    <input
      id={id}
      type="date"
      lang="fr-FR"
      aria-label={ariaLabel}
      disabled={disabled}
      readOnly={readOnly}
      value={value || ""}
      onChange={(e) => onChange(e.target.value)}
      className={cn(
        "h-[42px] w-full min-w-[154px] rounded-[10px] border border-[#e2e8f0] bg-white px-3 text-[14px] text-[#0f172a] outline-none focus:border-[#2a7f62] focus:ring-[3px] focus:ring-[rgba(42,127,98,.12)] disabled:bg-[#f8fafc] disabled:text-[#94a3b8]",
        className,
      )}
    />
  );
}
