"use client";

import { useEffect, useId, useRef, useState } from "react";
import { fr } from "date-fns/locale";
import { CalendarDays } from "lucide-react";
import { Calendar } from "@/shared/components/ui/calendar";
import {
  Popover,
  PopoverContent,
  PopoverTrigger,
} from "@/shared/components/ui/popover";
import {
  formaterDateIsoFr,
  parserDateFrVersIso,
} from "@/shared/lib/format-date-heure";
import { cn } from "@/shared/lib/utils";

type Props = {
  value: string;
  onChange: (iso: string) => void;
  className?: string;
  disabled?: boolean;
  readOnly?: boolean;
  id?: string;
  "aria-label"?: string;
  /** Placeholder au format jour/mois/année. */
  placeholder?: string;
};

function isoVersDateLocale(iso: string): Date | undefined {
  const m = iso.trim().match(/^(\d{4})-(\d{2})-(\d{2})$/);
  if (!m) return undefined;
  const d = new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]));
  return Number.isNaN(d.getTime()) ? undefined : d;
}

function dateLocaleVersIso(date: Date): string {
  const y = date.getFullYear();
  const m = String(date.getMonth() + 1).padStart(2, "0");
  const j = String(date.getDate()).padStart(2, "0");
  return `${y}-${m}-${j}`;
}

/** Saisie progressive : chiffres → JJ/MM/AAAA (jour/mois/année). */
function masquerSaisieFr(brut: string): string {
  const digits = brut.replace(/\D/g, "").slice(0, 8);
  if (digits.length <= 2) return digits;
  if (digits.length <= 4) return `${digits.slice(0, 2)}/${digits.slice(2)}`;
  return `${digits.slice(0, 2)}/${digits.slice(2, 4)}/${digits.slice(4)}`;
}

/**
 * Champ date SOF — affichage et saisie jour/mois/année (JJ/MM/AAAA),
 * valeur API en YYYY-MM-DD. Calendrier en popover.
 */
export function SofDateInput({
  value,
  onChange,
  className,
  disabled,
  readOnly,
  id,
  "aria-label": ariaLabel,
  placeholder = "jj/mm/aaaa",
}: Props) {
  const autoId = useId();
  const inputId = id ?? autoId;
  const inputRef = useRef<HTMLInputElement>(null);
  const [texte, setTexte] = useState(() =>
    value ? formaterDateIsoFr(value) : "",
  );
  const [ouvert, setOuvert] = useState(false);

  useEffect(() => {
    if (document.activeElement === inputRef.current) return;
    setTexte(value ? formaterDateIsoFr(value) : "");
  }, [value]);

  function commitTexte(brut: string) {
    const iso = parserDateFrVersIso(brut);
    if (iso) {
      onChange(iso);
      setTexte(formaterDateIsoFr(iso));
      return;
    }
    setTexte(value ? formaterDateIsoFr(value) : "");
  }

  const selectionnee = value ? isoVersDateLocale(value) : undefined;

  return (
    <div className={cn("relative w-full min-w-[154px]", className)}>
      <input
        ref={inputRef}
        id={inputId}
        type="text"
        inputMode="numeric"
        autoComplete="off"
        placeholder={placeholder}
        aria-label={ariaLabel}
        disabled={disabled}
        readOnly={readOnly}
        value={texte === "—" ? "" : texte}
        onChange={(e) => {
          if (readOnly || disabled) return;
          setTexte(masquerSaisieFr(e.target.value));
        }}
        onBlur={(e) => {
          if (readOnly || disabled) return;
          commitTexte(e.target.value);
        }}
        onKeyDown={(e) => {
          if (e.key === "Enter") {
            e.currentTarget.blur();
          }
        }}
        className="h-[42px] w-full rounded-[10px] border border-[#e2e8f0] bg-white py-0 pl-3 pr-10 text-[14px] text-[#0f172a] outline-none focus:border-[#2a7f62] focus:ring-[3px] focus:ring-[rgba(42,127,98,.12)] disabled:bg-[#f8fafc] disabled:text-[#94a3b8]"
      />
      {!readOnly ? (
        <Popover open={ouvert} onOpenChange={setOuvert}>
          <PopoverTrigger asChild>
            <button
              type="button"
              disabled={disabled}
              tabIndex={-1}
              aria-label="Ouvrir le calendrier"
              className="absolute right-1.5 top-1/2 inline-flex size-8 -translate-y-1/2 items-center justify-center rounded-[8px] text-[#64748b] hover:bg-[#f1f5f9] hover:text-[#0f172a] disabled:pointer-events-none disabled:opacity-50"
            >
              <CalendarDays className="size-4" />
            </button>
          </PopoverTrigger>
          <PopoverContent className="w-auto overflow-hidden p-0" align="start">
            <Calendar
              mode="single"
              locale={fr}
              selected={selectionnee}
              defaultMonth={selectionnee}
              captionLayout="dropdown"
              startMonth={new Date(2018, 0)}
              endMonth={new Date(new Date().getFullYear() + 2, 11)}
              onSelect={(date) => {
                if (!date) return;
                const iso = dateLocaleVersIso(date);
                onChange(iso);
                setTexte(formaterDateIsoFr(iso));
                setOuvert(false);
              }}
            />
          </PopoverContent>
        </Popover>
      ) : null}
    </div>
  );
}
