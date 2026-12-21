import { lazy, Suspense, useState } from "react";
import { CalendarDays, X } from "lucide-react";
import { Outlet } from "react-router-dom";
import { useIsMobile } from "@/shared/hooks/use-mobile";
import { AppShell } from "@/shared/components/layout/AppShell";
import { TopBarPageActions } from "@/shared/components/layout/TopBarPageActions";
import { Button } from "@/shared/components/ui/button";
import { PeriodeProvider, usePeriode } from "@/portails/Sof/hooks/PeriodeContext";
import { usePrechargementDonneesSof } from "@/portails/Sof/hooks/usePrechargementDonneesSof";
import { SofIndicateursReferentielsProvider } from "@/portails/Sof/hooks/useIndicateursReferentielsMenu";
import { SofExercicePicker } from "@/portails/Sof/components/layout/SofExercicePicker";
import { SofPeriodeMoisPicker } from "@/portails/Sof/components/layout/SofPeriodeMoisPicker";
import { getPortalMenu } from "@/shared/config/menu";
import { ENV } from "@/shared/config/env";

const PORTAL = "sof" as const;

/** Développement : icône flottante de suivi des chargements en arrière-plan. */
const SuiviChargements = ENV.DEV ? lazy(() => import("@/portails/Sof/components/dev/SuiviChargements")) : null;

function SofShell() {
  const isMobile = useIsMobile();
  const theme = getPortalMenu("sof").theme;
  const { exerciceSof } = usePeriode();
  usePrechargementDonneesSof();
  const [collapsedManuel, setCollapsedManuel] = useState(false);
  const [moisVisible, setMoisVisible] = useState(false);
  const collapsed = isMobile || collapsedManuel;
  const provisoire = exerciceSof?.statut === "cloture_provisoire";

  return (
    <AppShell
      portal={PORTAL}
      collapsed={collapsed}
      onCollapsedChange={setCollapsedManuel}
      hideToggle={isMobile}
    >
      <TopBarPageActions>
        <div className="flex min-w-0 max-w-full items-center justify-end gap-1 overflow-hidden @md/topbar:gap-1.5 @3xl/topbar:gap-2">
          <SofExercicePicker />
          {moisVisible ? (
            <>
              <div className="hidden min-w-0 @2xl/topbar:block">
                <SofPeriodeMoisPicker />
              </div>
              <Button
                type="button"
                variant="outline"
                onClick={() => setMoisVisible(false)}
                className="size-8 shrink-0 rounded-xl border-2 bg-card p-0 shadow-sm hover:bg-card @md/topbar:size-9 @3xl/topbar:size-10"
                style={{ borderColor: `${theme.topColor}33` }}
                aria-label="Masquer le sélecteur de mois"
                title="Masquer le mois"
              >
                <X className="size-3.5 text-muted-foreground" />
              </Button>
            </>
          ) : (
            <Button
              type="button"
              variant="outline"
              onClick={() => setMoisVisible(true)}
              className="size-8 shrink-0 rounded-xl border-2 bg-card p-0 shadow-sm hover:bg-card @md/topbar:size-9 @3xl/topbar:size-10"
              style={{ borderColor: `${theme.topColor}33` }}
              aria-label="Afficher le sélecteur de mois"
              title="Afficher le mois SROT"
            >
              <span
                className="flex size-5 items-center justify-center rounded-lg @md/topbar:size-6 @3xl/topbar:size-7"
                style={{ background: theme.iconBg, color: theme.iconColor }}
              >
                <CalendarDays className="size-3.5" />
              </span>
            </Button>
          )}
        </div>
      </TopBarPageActions>
      <main
        className="min-h-0 min-w-0 flex-1 overflow-y-auto"
        style={{
          padding: isMobile ? "20px 16px 40px" : "22px 32px 56px",
          background: "#f8fafc",
        }}
      >
        <div className="mx-auto flex w-full max-w-[1480px] flex-col gap-[18px]">
          {provisoire ? (
            <div
              className="rounded-[10px] border px-3.5 py-2.5 text-[13px] font-semibold"
              style={{
                background: "#fff7ed",
                borderColor: "#fdba74",
                color: "#9a3412",
              }}
              role="status"
            >
              Exercice {exerciceSof?.annee} clôturé à titre provisoire — décembre
              non publié. Imports et ajustements refusés jusqu’à réouverture.
            </div>
          ) : null}
          <Outlet />
        </div>
      </main>
    </AppShell>
  );
}

export default function SofPage() {
  return (
    <PeriodeProvider>
      <SofIndicateursReferentielsProvider>
        <SofShell />
        {SuiviChargements ? (
          <Suspense fallback={null}>
            <SuiviChargements />
          </Suspense>
        ) : null}
      </SofIndicateursReferentielsProvider>
    </PeriodeProvider>
  );
}
