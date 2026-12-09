"""Génère les modèles Excel d'import Configuration › Référentiels."""

from pathlib import Path

from openpyxl import Workbook
from openpyxl.styles import Alignment, Border, Font, PatternFill, Side
from openpyxl.utils import get_column_letter

OUT = Path(__file__).resolve().parent / "modeles-import"
OUT.mkdir(parents=True, exist_ok=True)

HEADER_FILL = PatternFill("solid", fgColor="217346")
HEADER_FONT = Font(name="Arial", bold=True, color="FFFFFF", size=11)
EX_FILL = PatternFill("solid", fgColor="FFFBEB")
EX_FONT = Font(name="Arial", color="92400E", size=10)
DESC_FONT = Font(name="Arial", color="64748B", italic=True, size=9)
THIN = Border(
    left=Side(style="thin", color="C5C5C5"),
    right=Side(style="thin", color="C5C5C5"),
    top=Side(style="thin", color="C5C5C5"),
    bottom=Side(style="thin", color="C5C5C5"),
)

# (cle, libelle, exemple, obligatoire)
MODELES: dict[str, dict] = {
    "nomenclature-srot.xlsx": {
        "sheet": "Nomenclature",
        "cols": [
            ("nomenclature", "Recettes ou Dépenses", "Recettes", True),
            ("code", "Code rubrique", "300", True),
            ("libelle", "Libellé", "A. DOUANES", True),
            ("parent_code", "Code parent (optionnel)", "R015", False),
            ("code_tofe", "Code TOFE (recettes)", "4", False),
            ("actif", "oui / non", "oui", False),
        ],
    },
    "comptes-extraction.xlsx": {
        "sheet": "ComptesExtraction",
        "cols": [
            ("id", "Id existant (modif.)", "", False),
            ("famille", "DOUANE, PETROLE, TVA…", "DOUANE", True),
            ("compte", "Numéro de compte", "4784-101", True),
            ("nature", "Nature (pétrole)", "", False),
            ("libelle", "Libellé", "REC DOUANE A CRD OWENDO", True),
            ("type", "Type métier", "DOUANE_A_CREDIT", False),
            ("code_srot", "Code SROT", "300", False),
            ("bancaire_seulement", "oui / non", "oui", False),
            ("regroupement", "Regroupement", "", False),
            ("actif", "oui / non", "oui", False),
            ("ordre", "Ordre", "1", False),
            ("valide_du", "Valide du (AAAA-MM-JJ)", "", False),
            ("valide_au", "Valide au", "", False),
            ("fichier", "Fichier source", "", False),
            ("feuille", "Feuille", "", False),
        ],
    },
    "comptes-suivi.xlsx": {
        "sheet": "ComptesSuivi",
        "cols": [
            ("compte", "Numéro de compte", "4784-101", True),
            ("libelle", "Libellé", "REC DOUANE A CRD OWENDO", True),
            ("nature", "Nature (pétrole)", "", False),
            ("famille", "DOUANE ou PETROLE", "DOUANE", False),
            ("type", "Type", "DOUANE_A_CREDIT", False),
            ("bancaire_seulement", "oui / non", "oui", False),
            ("ordre", "Ordre", "10", False),
        ],
    },
    "societes-petrolieres.xlsx": {
        "sheet": "Societes",
        "cols": [
            ("matricule", "Matricule", "49011", True),
            ("nom", "Nom (ou nom_suivi)", "CNOOC AFRICA HOLDING LTD", True),
            ("champ_nif", "NIF", "49011M", False),
            ("redevance_sup_min", "Redevance superficiaire min.", "", False),
            ("petrole", "oui / non", "oui", False),
        ],
    },
    "postes-comptables.xlsx": {
        "sheet": "Postes",
        "cols": [
            ("code", "Code poste (ou c_pc)", "1100", True),
            ("libelle", "Libellé (ou l_pc)", "TRESORERIE CENTRALE", True),
            ("categorie", "TPG | AGC | ENT", "TPG", False),
        ],
    },
    "codes-tofe.xlsx": {
        "sheet": "CodesTOFE",
        "cols": [
            ("code", "Code TOFE", "4", True),
            ("libelle", "Libellé / rubrique TOFE", "IS", True),
        ],
    },
    "exclusions-rap-ordos.xlsx": {
        "sheet": "OP_hors_RAP",
        "cols": [
            ("ordos", "Code ordonnance (ORDOS)", "2025-12345", True),
            ("motif", "Motif (optionnel)", "Import classeur", False),
        ],
    },
}


def generer(nom: str, meta: dict) -> Path:
    wb = Workbook()
    ws = wb.active
    assert ws is not None
    ws.title = meta["sheet"]
    cols = meta["cols"]
    for i, (cle, lib, ex, obl) in enumerate(cols, start=1):
        cell = ws.cell(1, i, cle)
        cell.fill = HEADER_FILL
        cell.font = HEADER_FONT
        cell.alignment = Alignment(horizontal="center", vertical="center")
        cell.border = THIN

        cell2 = ws.cell(2, i, ex)
        cell2.fill = EX_FILL
        cell2.font = EX_FONT
        cell2.border = THIN

        desc = f"{lib} (obligatoire)" if obl else lib
        cell3 = ws.cell(3, i, desc)
        cell3.font = DESC_FONT
        cell3.border = THIN

        ws.column_dimensions[get_column_letter(i)].width = max(
            14, len(cle) + 2, min(28, len(lib) + 2)
        )

    ws.row_dimensions[1].height = 20
    ws.freeze_panes = "A2"

    leg = wb.create_sheet("Legende", 1)
    leg["A1"] = "Modèle d'import GESPOF · SOF"
    leg["A1"].font = Font(name="Arial", bold=True, size=12)
    leg["A3"] = "Ligne 1 : en-têtes exacts (ne pas renommer)."
    leg["A4"] = "Ligne 2 : exemple de valeurs (à remplacer / compléter)."
    leg["A5"] = "Ligne 3 : description des colonnes — à supprimer avant import."
    leg["A7"] = "Formats acceptés : .xlsx (recommandé) ou .csv (; ou ,)."
    for r in range(3, 8):
        leg[f"A{r}"].font = Font(name="Arial", size=10)
    leg.column_dimensions["A"].width = 72

    path = OUT / nom
    wb.save(path)
    return path


def main() -> None:
    for nom, meta in MODELES.items():
        path = generer(nom, meta)
        print("OK", path.name)


if __name__ == "__main__":
    main()
