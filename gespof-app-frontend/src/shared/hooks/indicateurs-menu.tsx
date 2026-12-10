import { createContext, useContext, type ReactNode } from "react";

/** Indicateur affiché à droite d'une entrée de menu (ex. point rouge). */
export type IndicateurMenu = "manquant";

const IndicateursMenuContext = createContext<Readonly<Record<string, IndicateurMenu>>>(
  {},
);

export function IndicateursMenuProvider({
  value,
  children,
}: {
  value: Readonly<Record<string, IndicateurMenu>>;
  children: ReactNode;
}) {
  return (
    <IndicateursMenuContext.Provider value={value}>
      {children}
    </IndicateursMenuContext.Provider>
  );
}

export function useIndicateursMenu(): Readonly<Record<string, IndicateurMenu>> {
  return useContext(IndicateursMenuContext);
}
