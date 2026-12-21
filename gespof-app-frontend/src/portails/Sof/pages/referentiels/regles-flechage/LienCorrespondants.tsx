import { Link } from "react-router-dom";
import { TABLES_CORRESPONDANTS } from "./libelles";

/** Les règles des correspondants viennent de leur référentiel : ici, elles se lisent seulement. */
export const estRegleCorrespondant = (table: string) => (TABLES_CORRESPONDANTS as readonly string[]).includes(table);

export function LienCorrespondants({ children, onglet }: { children: string; onglet?: "categories" | "comptes" }) {
  return (
    <Link
      to={`/sof/referentiels/correspondants${onglet ? `?onglet=${onglet}` : ""}`}
      className="text-[13px] font-semibold whitespace-nowrap text-[#1e6650] underline"
    >
      {children}
    </Link>
  );
}
