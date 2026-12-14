import { describe, expect, it } from "vitest";
import { fusionnerMontantsSrpDrap } from "./import-srp-drap";

describe("fusionnerMontantsSrpDrap", () => {
  it("additionne SRP et DRAP par code type", () => {
    const fusion = fusionnerMontantsSrpDrap([
      [
        { cle: "IS", montant: "100.00" },
        { cle: "RMP", montant: "50.00" },
      ],
      [
        { cle: "IS", montant: "25.50" },
        { cle: "RS", montant: "10.00" },
      ],
    ]);
    expect(fusion.get("IS")).toBe("125.50");
    expect(fusion.get("RMP")).toBe("50.00");
    expect(fusion.get("RS")).toBe("10.00");
  });
});
