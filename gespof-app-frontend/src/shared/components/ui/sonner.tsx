import { Toaster as Sonner, toast, type ToasterProps } from "sonner"
import {
  CircleCheckIcon,
  InfoIcon,
  TriangleAlertIcon,
  OctagonXIcon,
  Loader2Icon,
} from "lucide-react"

/** Durée par défaut (ms). */
export const TOAST_DURATION_MS = 3500

/**
 * Sonner met le timer en pause tant que le toast est sous le curseur
 * (`data-expanded`). En bas à droite, un clic laisse souvent le toast
 * sous la souris → il ne se ferme jamais. On force le dismiss.
 */
const TOAST_METHODS = [
  "success",
  "error",
  "info",
  "warning",
  "message",
] as const

type ToastMethod = (typeof TOAST_METHODS)[number]

const patched = (toast as unknown as { __gespofForcedDismiss?: boolean })
  .__gespofForcedDismiss

if (!patched) {
  for (const method of TOAST_METHODS) {
    const original = toast[method].bind(toast) as (
      message: Parameters<(typeof toast)[ToastMethod]>[0],
      data?: Parameters<(typeof toast)[ToastMethod]>[1],
    ) => string | number

    toast[method] = ((message, data) => {
      const duration =
        data?.duration === undefined ? TOAST_DURATION_MS : data.duration
      const id = original(message, { ...data, duration })
      if (typeof duration === "number" && duration !== Infinity) {
        window.setTimeout(() => toast.dismiss(id), duration)
      }
      return id
    }) as (typeof toast)[ToastMethod]
  }
  ;(toast as unknown as { __gespofForcedDismiss?: boolean }).__gespofForcedDismiss =
    true
}

const Toaster = ({ ...props }: ToasterProps) => {
  return (
    <Sonner
      theme="light"
      richColors
      className="toaster group"
      position="bottom-right"
      duration={TOAST_DURATION_MS}
      closeButton
      icons={{
        success: <CircleCheckIcon className="size-4" />,
        info: <InfoIcon className="size-4" />,
        warning: <TriangleAlertIcon className="size-4" />,
        error: <OctagonXIcon className="size-4" />,
        loading: <Loader2Icon className="size-4 animate-spin" />,
      }}
      style={
        {
          /* Hex opaques : var(--popover) = "0 0% 100%" sans hsl() → fond invalide/transparent */
          "--normal-bg": "#ffffff",
          "--normal-text": "#0f172a",
          "--normal-border": "#e2e8f0",
          "--success-bg": "#ecfdf5",
          "--success-text": "#047857",
          "--success-border": "#a7f3d0",
          "--error-bg": "#fef2f2",
          "--error-text": "#b91c1c",
          "--error-border": "#fecaca",
          "--warning-bg": "#fffbeb",
          "--warning-text": "#b45309",
          "--warning-border": "#fde68a",
          "--info-bg": "#eff6ff",
          "--info-text": "#1d4ed8",
          "--info-border": "#bfdbfe",
          "--border-radius": "10px",
        } as React.CSSProperties
      }
      toastOptions={{
        duration: TOAST_DURATION_MS,
        classNames: {
          toast: "cn-toast",
          title: "cn-toast-title",
          description: "cn-toast-description",
          closeButton: "cn-toast-close",
        },
      }}
      {...props}
    />
  )
}

export { Toaster }
