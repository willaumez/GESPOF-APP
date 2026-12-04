import { ChevronRight } from "lucide-react";
import { PAGINATION } from "@/shared/config/app";

export function SofTablePager({
  page,
  pages,
  disabled,
  onPage,
}: {
  page: number;
  pages: number;
  disabled?: boolean;
  onPage: (p: number) => void;
}) {
  if (pages <= 1) return null;

  return (
    <div className="flex items-center gap-2.5 text-[13px] text-[#475569]">
      <button
        type="button"
        disabled={page <= 1 || disabled}
        onClick={() => onPage(page - 1)}
        className="grid size-8 place-items-center rounded-md border border-[#cbd5e1] bg-white disabled:opacity-40"
        aria-label="Page précédente"
      >
        <ChevronRight size={16} className="rotate-180" />
      </button>
      <span className="min-w-[110px] text-center">
        Page {page} / {pages}
      </span>
      <button
        type="button"
        disabled={page >= pages || disabled}
        onClick={() => onPage(page + 1)}
        className="grid size-8 place-items-center rounded-md border border-[#cbd5e1] bg-white disabled:opacity-40"
        aria-label="Page suivante"
      >
        <ChevronRight size={16} />
      </button>
    </div>
  );
}

export function SofPageSizeSelect({
  value,
  onChange,
  max = 200,
  disabled,
}: {
  value: number;
  onChange: (n: number) => void;
  max?: number;
  disabled?: boolean;
}) {
  const options = [...new Set([...PAGINATION.OPTIONS_TAILLE, 50, 100, 200])]
    .filter((n) => n <= max)
    .sort((a, b) => a - b);

  return (
    <label className="flex items-center gap-2 text-[12.5px] text-[#64748b]">
      Par page
      <select
        value={String(value)}
        disabled={disabled}
        onChange={(e) => onChange(Number(e.target.value) || 50)}
        className="h-[34px] rounded-md border border-[#cbd5e1] bg-white px-2 text-[13px] text-[#0f172a] disabled:opacity-50"
      >
        {options.map((n) => (
          <option key={n} value={String(n)}>
            {n}
          </option>
        ))}
      </select>
    </label>
  );
}
