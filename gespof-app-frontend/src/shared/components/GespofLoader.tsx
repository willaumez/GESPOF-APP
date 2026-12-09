import { useId, type CSSProperties } from "react";
import { cn } from "@/shared/lib/utils";

const LOGO_SRC = "/GESPOF-logo-loader.png";

type Taille = "sm" | "md" | "lg";

const TAILLES: Record<
  Taille,
  { boite: number; logo: number; message: string }
> = {
  sm: { boite: 40, logo: 26, message: "text-[11px]" },
  md: { boite: 54, logo: 36, message: "text-[12px]" },
  lg: { boite: 72, logo: 48, message: "text-[13px]" },
};

/** Point polaire — 0° en haut, sens horaire. */
function polar(cx: number, cy: number, r: number, deg: number) {
  const rad = ((deg - 90) * Math.PI) / 180;
  return {
    x: cx + r * Math.cos(rad),
    y: cy + r * Math.sin(rad),
  };
}

/**
 * Flèche courbe (corps + pointe + encoche queue) — calque sur le motif
 * tricolore du loader GESPOF (vert / or / bleu).
 */
function pathFleche(
  cx: number,
  cy: number,
  rExt: number,
  rInt: number,
  debut: number,
  fin: number,
  pointe: number,
): string {
  const mid = (rExt + rInt) / 2;
  const demi = (rExt - rInt) / 2;

  const a0 = polar(cx, cy, rExt, debut);
  const a1 = polar(cx, cy, rExt, fin);
  const tip = polar(cx, cy, mid + demi * 1.55, fin + pointe);
  const b1 = polar(cx, cy, rInt, fin);
  const b0 = polar(cx, cy, rInt, debut);
  const notch = polar(cx, cy, mid, debut + 7);

  const largeArc = fin - debut > 180 ? 1 : 0;

  return [
    `M ${a0.x.toFixed(2)} ${a0.y.toFixed(2)}`,
    `A ${rExt} ${rExt} 0 ${largeArc} 1 ${a1.x.toFixed(2)} ${a1.y.toFixed(2)}`,
    `L ${tip.x.toFixed(2)} ${tip.y.toFixed(2)}`,
    `L ${b1.x.toFixed(2)} ${b1.y.toFixed(2)}`,
    `A ${rInt} ${rInt} 0 ${largeArc} 0 ${b0.x.toFixed(2)} ${b0.y.toFixed(2)}`,
    `L ${notch.x.toFixed(2)} ${notch.y.toFixed(2)}`,
    "Z",
  ].join(" ");
}

/** Sens horaire (aiguilles d’une montre) : vert → jaune → bleu. */
const FLECHES = [
  {
    id: "vert",
    debut: -40,
    fin: 60,
    from: "#0f7a3a",
    to: "#7CFF3A",
  },
  {
    id: "jaune",
    debut: 80,
    fin: 180,
    from: "#0a3d8c",
    to: "#3DB8FF",
  },
  {
    id: "bleu",
    debut: 200,
    fin: 300,
    from: "#c45e00",
    to: "#FFD400",
  },
] as const;

function AnneauxTournants({ size, uid }: { size: number; uid: string }) {
  const cx = 100;
  const cy = 100;
  // Anneau fin (épaisseur ~8) pour laisser respirer le logo.
  const rExt = 96;
  const rInt = 88;
  const pointe = 9;
  const glowId = `${uid}-glow`;

  return (
    <svg
      viewBox="0 0 200 200"
      width={size}
      height={size}
      className="gespof-loader-ring absolute inset-0"
      aria-hidden
    >
      <defs>
        {FLECHES.map((f) => (
          <linearGradient
            key={f.id}
            id={`${uid}-grad-${f.id}`}
            x1="0%"
            y1="0%"
            x2="100%"
            y2="100%"
          >
            <stop offset="0%" stopColor={f.from} />
            <stop offset="100%" stopColor={f.to} />
          </linearGradient>
        ))}
        <filter id={glowId} x="-20%" y="-20%" width="140%" height="140%">
          <feGaussianBlur stdDeviation="0.7" result="b" />
          <feMerge>
            <feMergeNode in="b" />
            <feMergeNode in="SourceGraphic" />
          </feMerge>
        </filter>
      </defs>
      <g filter={`url(#${glowId})`}>
        {FLECHES.map((f) => (
          <path
            key={f.id}
            d={pathFleche(cx, cy, rExt, rInt, f.debut, f.fin, pointe)}
            fill={`url(#${uid}-grad-${f.id})`}
            stroke="rgba(255,255,255,.28)"
            strokeWidth={0.5}
          />
        ))}
      </g>
    </svg>
  );
}

export type GespofLoaderProps = {
  /** Taille visuelle. */
  taille?: Taille;
  /** Libellé sous le logo (optionnel). */
  message?: string;
  /** Progression 0–100 affichée à côté du message. */
  pourcentage?: number | null;
  className?: string;
  style?: CSSProperties;
  /** Masque le texte (icône seule). */
  sansMessage?: boolean;
  /** Texte clair (fond sombre, ex. login). */
  messageSurFondSombre?: boolean;
};

export type GespofLoaderOverlayProps = {
  message?: string;
  pourcentage?: number | null;
  taille?: Taille;
  /** `fixe` = viewport entier ; `absolu` = parent `relative`. */
  mode?: "fixe" | "absolu";
  /** Fond semi-transparent. */
  fond?: "clair" | "sombre" | "transparent";
  className?: string;
};

/**
 * Loader central GESPOF — logo + anneau tricolore animé (vert / or / bleu).
 * Réutilisable sur toutes les pages / overlays.
 */
export function GespofLoader({
  taille = "md",
  message,
  pourcentage,
  className,
  style,
  sansMessage = false,
  messageSurFondSombre = false,
}: GespofLoaderProps) {
  const uid = useId().replace(/:/g, "");
  const t = TAILLES[taille];
  const pct =
    pourcentage != null && Number.isFinite(pourcentage) && pourcentage > 0
      ? Math.min(100, Math.max(0, Math.round(pourcentage)))
      : null;

  return (
    <div
      className={cn(
        "inline-flex flex-col items-center justify-center gap-3",
        className,
      )}
      style={style}
      role="status"
      aria-live="polite"
      aria-label={message?.trim() || "Chargement"}
    >
      <div
        className="relative shrink-0"
        style={{ width: t.boite, height: t.boite }}
      >
        <AnneauxTournants size={t.boite} uid={uid} />
        <div
          className="absolute left-1/2 top-1/2 flex -translate-x-1/2 -translate-y-1/2 items-center justify-center bg-transparent"
          style={{ width: t.logo, height: t.logo }}
        >
          <img
            src={LOGO_SRC}
            alt=""
            draggable={false}
            className="h-full w-full object-contain select-none"
          />
        </div>
      </div>

      {!sansMessage && (message || pct != null) ? (
        <div
          className={cn(
            "flex max-w-[min(100%,360px)] items-center justify-center gap-2 text-center font-medium",
            messageSurFondSombre ? "text-white/90" : "text-[#334155]",
            t.message,
          )}
        >
          {message ? <span className="min-w-0">{message}</span> : null}
          {pct != null ? (
            <span
              className={cn(
                "shrink-0 tabular-nums",
                messageSurFondSombre ? "text-white" : "text-[#1e4d8c]",
              )}
              style={{
                fontFamily: '"IBM Plex Mono", ui-monospace, monospace',
              }}
            >
              {pct}&nbsp;%
            </span>
          ) : null}
        </div>
      ) : null}
    </div>
  );
}

const FONDS_OVERLAY = {
  clair: "bg-[#f8fafc]/92",
  sombre: "bg-[#0f172a]/72 backdrop-blur-[2px]",
  transparent: "bg-transparent",
} as const;

/**
 * Overlay centré (viewport ou parent) — loader unique pour login / pages / Suspense.
 */
export function GespofLoaderOverlay({
  message,
  pourcentage,
  taille = "md",
  mode = "absolu",
  fond = "clair",
  className,
}: GespofLoaderOverlayProps) {
  return (
    <div
      className={cn(
        "z-50 flex items-center justify-center",
        mode === "fixe" ? "fixed inset-0" : "absolute inset-0 min-h-full",
        FONDS_OVERLAY[fond],
        className,
      )}
      aria-busy="true"
      aria-live="polite"
    >
      <GespofLoader
        taille={taille}
        message={message}
        pourcentage={pourcentage}
        messageSurFondSombre={fond === "sombre"}
      />
    </div>
  );
}
