import { describe, expect, it, vi } from "vitest";
import { render, screen, within } from "@testing-library/react";
import { QueryClientProvider } from "@tanstack/react-query";
import { MemoryRouter } from "react-router-dom";
import { lirePhrasesTable } from "@/portails/Sof/api/referentiels/regles-flechage";
import { creerQueryClient } from "@/shared/lib/query-client";
import { etatEnMots, estTableFlechage, versionEnMots } from "./en-clair";
import { OngletEnClair } from "./OngletEnClair";

vi.mock("@/portails/Sof/api/referentiels/regles-flechage", () => ({
  lirePhrasesTable: vi.fn(),
}));

describe("Référentiels paramétrables en clair", () => {
  it("montre les règles d'une table de fléchage en phrases, sans syntaxe de cellule", async () => {
    vi.mocked(lirePhrasesTable).mockResolvedValue({
      table: "CDEL_CODE",
      libelle: "Crédits délégués",
      type_operation: true,
      version: { numero: 2, statut: "PUBLIEE", date_effet: "2024-01-01", publie_le: null },
      regles: [
        { table: "CDEL_CODE", type: "CDEL_CODE", court: "Crédit délégué", cle: "00010", priorite: 10, variante: "TOUTES", segment: "exclusion", phrase: "Crédits délégués qui sont des opérations d'ordre (ni N ni B)", note: "Opération d'ordre", code: "", sortie: "jamais compté", libelle_code: null, exclusion: true, etat: "en_vigueur" },
        { table: "CDEL_CODE", type: "CDEL_CODE", court: "Crédit délégué", cle: "00110", priorite: 110, variante: "TOUTES", segment: "principal", phrase: "Crédits délégués de l'exercice (n° d'AD de l'année)", note: null, code: "AI", sortie: "AI", libelle_code: "G. Crédits délégués", exclusion: false, etat: "en_vigueur" },
      ],
    });
    render(
      <QueryClientProvider client={creerQueryClient()}>
        <MemoryRouter>
          <OngletEnClair code="CDEL_CODE" version={2} />
        </MemoryRouter>
      </QueryClientProvider>,
    );

    const liste = await screen.findByRole("list", { name: "Règles en clair" });
    const items = within(liste).getAllByRole("listitem");
    expect(items).toHaveLength(2);
    expect(items[0].textContent).toContain("opérations d'ordre (ni N ni B)");
    expect(items[0].textContent).toContain("jamais compté");
    expect(items[1].textContent).toContain("AI");
    expect(items[1].textContent).toContain("G. Crédits délégués");
    expect(liste.textContent).not.toMatch(/!N\|B|C_NOP|\(vide\)|Priorité/);
    expect(vi.mocked(lirePhrasesTable).mock.calls[0].slice(0, 2)).toEqual(["CDEL_CODE", 2]);
  });

  it("dit l'état et la version en mots", () => {
    expect(estTableFlechage("REGLEMENTS")).toBe(true);
    expect(estTableFlechage("PARAMETRES_EXERCICE")).toBe(false);
    const v = { numero: 3, statut: "PUBLIEE" as const, date_effet: "2024-01-01", exercice_annee: null, empreinte: null, publie_le: null };
    expect(etatEnMots(v)).toBe("En vigueur depuis le 01/01/2024 (version 3)");
    expect(etatEnMots(null)).toBe("Aucune version en vigueur");
    expect(versionEnMots(v)).toBe("Version 3, publiée, effet au 01/01/2024");
    expect(versionEnMots({ ...v, numero: 4, statut: "BROUILLON" })).toBe("Version 4, brouillon non publié");
  });
});
