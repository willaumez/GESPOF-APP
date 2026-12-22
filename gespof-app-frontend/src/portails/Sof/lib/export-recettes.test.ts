import { describe, expect, it, vi } from "vitest";
import { feuilleRapprochementDouane, toutesLesLignes } from "./export-recettes";

const source = (total: number) =>
  vi.fn(async (page: number, parPage: number) => ({
    lignes: Array.from({ length: total }, (_, i) => i).slice((page - 1) * parPage, page * parPage),
    total,
    pages: Math.ceil(total / parPage),
  }));

const ligne = (cle: string, domf: string, externe: string) => ({
  id: null, cle, libelle: `Compte ${cle}`, montant_domf: domf, montant_externe: externe, ecart: "0.00",
  commentaire: null, valide: false, valide_par: null, valide_le: null,
});

describe("toutesLesLignes", () => {
  it("lit toutes les pages, dans l'ordre", async () => {
    const lire = source(730);
    expect(await toutesLesLignes(lire)).toEqual(Array.from({ length: 730 }, (_, i) => i));
    expect(lire).toHaveBeenCalledTimes(8);
  });

  it("ne lit qu'une petite page pour l'aperçu", async () => {
    const lire = source(730);
    expect(await toutesLesLignes(lire, 4)).toEqual([0, 1, 2, 3]);
    expect(lire.mock.calls).toEqual([[1, 10]]);
  });

  it("refuse un export incomplet", async () => {
    const lire = vi.fn(async (page: number) => ({ lignes: page === 1 ? [1, 2] : [3], total: 4, pages: 2 }));
    await expect(toutesLesLignes(lire)).rejects.toThrow("La liste a changé");
  });
});

describe("feuilleRapprochementDouane", () => {
  it("ajoute un total par type et le total général", () => {
    const feuille = feuilleRapprochementDouane([
      { libelle: "A", libelle_total: "Total A", lignes: [ligne("1", "100.10", "40.00"), ligne("2", "0.20", "0.00")] },
      { libelle: "B", lignes: [ligne("3", "5.00", "10.00")] },
    ]);
    expect(feuille.slice(1).map((l) => l.slice(2, 6))).toEqual([
      ["Compte 1", 100.1, 40, 60.1],
      ["Compte 2", 0.2, 0, 0.2],
      ["Total A", 100.3, 40, 60.3],
      ["Compte 3", 5, 10, -5],
      ["Total B", 5, 10, -5],
      ["TOTAL DOUANE", 105.3, 50, 55.3],
    ]);
  });
});
