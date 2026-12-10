"""Génère les modèles Excel d'import Configuration › Référentiels.

Sources CSV : `gespof-app-backend/resources/sof/referentiel/`
Sortie Excel : `GESPOF-APP/referentiel/` (racine monorepo)

Régénération (depuis gespof-app-backend) :
  python resources/sof/referentiel/generer-modeles-import.py
  python resources/sof/referentiel/generer-modeles-import.py --vide
"""

from __future__ import annotations

import argparse
import csv
from pathlib import Path

from openpyxl import Workbook
from openpyxl.styles import Alignment, Border, Font, PatternFill, Side
from openpyxl.utils import get_column_letter
from openpyxl.worksheet.worksheet import Worksheet

ROOT = Path(__file__).resolve().parent  # CSV sources
OUT = ROOT.parents[3] / "referentiel"  # GESPOF-APP/referentiel
OUT.mkdir(parents=True, exist_ok=True)

HEADER_FILL = PatternFill("solid", fgColor="217346")
HEADER_FONT = Font(name="Arial", bold=True, color="FFFFFF", size=11)
DATA_FONT = Font(name="Arial", size=10)
DESC_FONT = Font(name="Arial", color="64748B", italic=True, size=9)
TITLE_FONT = Font(name="Arial", bold=True, size=12)
BODY_FONT = Font(name="Arial", size=10)
THIN = Border(
    left=Side(style="thin", color="C5C5C5"),
    right=Side(style="thin", color="C5C5C5"),
    top=Side(style="thin", color="C5C5C5"),
    bottom=Side(style="thin", color="C5C5C5"),
)

# Codes dépenses proposés (miroir CodesSrotProvisoires.php)
CODES_DEPENSE_PROPOSES = {
    21: "G1",
    30: "L1",
    48: "U1",
    63: "AE1",
    64: "AE2",
    65: "AE3",
    67: "AF1",
    72: "AH1",
    97: "AR1",
}

CODES_TOFE = {
    "4": "IS",
    "7": "dont TVA brute",
    "9": "Autres Taxes sur les Biens et Services",
    "10": "Douanes",
    "11": "Impôt sur les Sociétés",
    "12": "Impôt sur les personnes physiques",
    "13": "Autres Recettes Fiscales",
    "16": "RMP",
    "17": "Autres",
    "19": "Hors pétrolières",
    "20": "Recettes comptes de correspondants",
}

# Familles d'extraction hors Douanes / Pétrole (miroir ComptesExtractionSeed)
EXTRACTION_AUTRES: list[dict[str, str]] = [
    {"famille": "TVA", "compte": "4781-31", "nature": "81", "libelle": "Règlements TVA IG", "type": "", "code_srot": "", "bancaire_seulement": "non", "regroupement": "", "actif": "oui", "ordre": "0"},
    {"famille": "AVANCES", "compte": "4701-5%", "nature": "", "libelle": "Avances au budget de l'État", "type": "ETAT", "code_srot": "", "bancaire_seulement": "non", "regroupement": "", "actif": "oui", "ordre": "0"},
    {"famille": "AVANCES", "compte": "4706-1%", "nature": "", "libelle": "Avances au budget des postes", "type": "POSTE", "code_srot": "", "bancaire_seulement": "non", "regroupement": "", "actif": "oui", "ordre": "1"},
    {"famille": "CREDITS_DELEGUES", "compte": "4742-%", "nature": "", "libelle": "Paiements crédits délégués", "type": "", "code_srot": "", "bancaire_seulement": "non", "regroupement": "", "actif": "oui", "ordre": "0"},
    {"famille": "RECETTES_FISCALES", "compte": "1812%", "nature": "", "libelle": "Recettes fiscales 1812", "type": "", "code_srot": "", "bancaire_seulement": "non", "regroupement": "", "actif": "oui", "ordre": "0"},
    {"famille": "RECETTES_FISCALES", "compte": "4781%", "nature": "", "libelle": "Recettes fiscales 4781", "type": "", "code_srot": "", "bancaire_seulement": "non", "regroupement": "", "actif": "oui", "ordre": "1"},
    {"famille": "RECETTES_FISCALES", "compte": "4783%", "nature": "", "libelle": "Recettes fiscales 4783", "type": "", "code_srot": "", "bancaire_seulement": "non", "regroupement": "", "actif": "oui", "ordre": "2"},
    {"famille": "RECETTES_FISCALES", "compte": "1812-211", "nature": "", "libelle": "Précompte TVA (toute disponibilité)", "type": "PRECOMPTE_TVA", "code_srot": "", "bancaire_seulement": "non", "regroupement": "", "actif": "oui", "ordre": "3"},
    {"famille": "MOUVEMENTS_FONDS", "compte": "581%", "nature": "", "libelle": "Fonds (581)", "type": "", "code_srot": "", "bancaire_seulement": "non", "regroupement": "581", "actif": "oui", "ordre": "0"},
    {"famille": "MOUVEMENTS_FONDS", "compte": "582%", "nature": "", "libelle": "Fonds (582)", "type": "", "code_srot": "", "bancaire_seulement": "non", "regroupement": "582", "actif": "oui", "ordre": "1"},
    {"famille": "MOUVEMENTS_FONDS", "compte": "583%", "nature": "", "libelle": "Effets (583)", "type": "", "code_srot": "", "bancaire_seulement": "non", "regroupement": "583", "actif": "oui", "ordre": "2"},
    {"famille": "MOUVEMENTS_FONDS", "compte": "584%", "nature": "", "libelle": "Cartes (584)", "type": "", "code_srot": "", "bancaire_seulement": "non", "regroupement": "584", "actif": "oui", "ordre": "3"},
    {"famille": "MOUVEMENTS_FONDS", "compte": "181%", "nature": "", "libelle": "Transferts (181)", "type": "", "code_srot": "", "bancaire_seulement": "non", "regroupement": "181", "actif": "oui", "ordre": "4"},
    {"famille": "MOUVEMENTS_FONDS", "compte": "512%", "nature": "", "libelle": "Virements (512)", "type": "", "code_srot": "", "bancaire_seulement": "non", "regroupement": "512", "actif": "oui", "ordre": "5"},
    {"famille": "FICHES_COMPTES", "compte": "4311-1", "nature": "", "libelle": "Retenue pension 4311-1", "type": "RETENUE_PENSION", "code_srot": "410", "bancaire_seulement": "non", "regroupement": "", "actif": "oui", "ordre": "0"},
    {"famille": "FICHES_COMPTES", "compte": "4311-2", "nature": "", "libelle": "Retenue pension 4311-2", "type": "RETENUE_PENSION", "code_srot": "410", "bancaire_seulement": "non", "regroupement": "", "actif": "oui", "ordre": "1"},
    {"famille": "FICHES_COMPTES", "compte": "7251-3", "nature": "", "libelle": "Retenue pension 7251-3", "type": "RETENUE_PENSION", "code_srot": "410", "bancaire_seulement": "non", "regroupement": "", "actif": "oui", "ordre": "2"},
    {"famille": "FICHES_COMPTES", "compte": "4663-317", "nature": "", "libelle": "Assurance maladie CNAMGS", "type": "ASSURANCE_MALADIE", "code_srot": "420", "bancaire_seulement": "non", "regroupement": "", "actif": "oui", "ordre": "3"},
    {"famille": "FICHES_COMPTES", "compte": "7251-1", "nature": "", "libelle": "Retenue pension 7251-1 (manuel SROT)", "type": "RETENUE_PENSION", "code_srot": "410", "bancaire_seulement": "non", "regroupement": "", "actif": "non", "ordre": "4"},
    {"famille": "FICHES_COMPTES", "compte": "7251-2", "nature": "", "libelle": "Retenue pension 7251-2 (manuel SROT)", "type": "RETENUE_PENSION", "code_srot": "410", "bancaire_seulement": "non", "regroupement": "", "actif": "non", "ordre": "5"},
    {"famille": "DEVERSEMENTS", "compte": "SOLDE", "nature": "", "libelle": "SOLDE ETAT", "type": "SOLDE ETAT", "code_srot": "N", "bancaire_seulement": "non", "regroupement": "", "actif": "oui", "ordre": "0"},
    {"famille": "DEVERSEMENTS", "compte": "PENSIONS", "nature": "", "libelle": "PENSIONS", "type": "PENSIONS", "code_srot": "AF", "bancaire_seulement": "non", "regroupement": "", "actif": "oui", "ordre": "1"},
]


def lire_csv(nom: str) -> list[dict[str, str]]:
    chemin = ROOT / nom
    with chemin.open(encoding="utf-8-sig", newline="") as fh:
        return list(csv.DictReader(fh, delimiter=";"))


def premier_parent(brut: str) -> str | None:
    brut = (brut or "").strip()
    if not brut:
        return None
    premier = brut.split(",")[0].strip()
    return premier or None


def code_rubrique(
    code_brut: str,
    ligne_rd: int,
    prefixe: str,
    proposes: dict[int, str] | None = None,
) -> str:
    code = (code_brut or "").strip()
    if code:
        return code
    if proposes and ligne_rd in proposes:
        return proposes[ligne_rd]
    return f"{prefixe}{ligne_rd:03d}"


def ecrire_entetes(ws: Worksheet, cols: list[tuple[str, str, bool]]) -> None:
    for i, (cle, _lib, _obl) in enumerate(cols, start=1):
        cell = ws.cell(1, i, cle)
        cell.fill = HEADER_FILL
        cell.font = HEADER_FONT
        cell.alignment = Alignment(horizontal="center", vertical="center")
        cell.border = THIN
        ws.column_dimensions[get_column_letter(i)].width = max(14, min(28, len(cle) + 4))
    ws.row_dimensions[1].height = 20
    ws.freeze_panes = "A2"


def ecrire_lignes(ws: Worksheet, cols: list[tuple[str, str, bool]], rows: list[dict[str, str]]) -> None:
    for r, row in enumerate(rows, start=2):
        for c, (cle, _lib, _obl) in enumerate(cols, start=1):
            cell = ws.cell(r, c, row.get(cle, ""))
            cell.font = DATA_FONT
            cell.border = THIN


def feuille_legende(
    wb: Workbook,
    titre: str,
    cols: list[tuple[str, str, bool]],
    source: str,
    nb: int,
) -> None:
    leg = wb.create_sheet("Legende", 1)
    leg["A1"] = f"Modèle d'import GESPOF · SOF — {titre}"
    leg["A1"].font = TITLE_FONT
    leg["A3"] = "Ligne 1 : en-têtes exacts (ne pas renommer)."
    if nb == 0:
        leg["A4"] = "Lignes 2+ : à remplir (modèle vide)."
    else:
        leg["A4"] = f"Lignes 2+ : données actuelles ({nb} ligne(s))."
    leg["A5"] = f"Source : {source}"
    leg["A6"] = "Formats acceptés : .xlsx (recommandé) ou .csv (; ou ,)."
    leg["A8"] = "Colonnes"
    leg["A8"].font = Font(name="Arial", bold=True, size=10)
    leg["A9"] = "clé"
    leg["B9"] = "description"
    leg["C9"] = "obligatoire"
    for cell in (leg["A9"], leg["B9"], leg["C9"]):
        cell.font = Font(name="Arial", bold=True, size=9)
        cell.fill = PatternFill("solid", fgColor="E2E8F0")
    for i, (cle, lib, obl) in enumerate(cols, start=10):
        leg.cell(i, 1, cle).font = BODY_FONT
        leg.cell(i, 2, lib).font = DESC_FONT
        leg.cell(i, 3, "oui" if obl else "non").font = BODY_FONT
    for r in range(3, 7):
        leg[f"A{r}"].font = BODY_FONT
    leg.column_dimensions["A"].width = 28
    leg.column_dimensions["B"].width = 42
    leg.column_dimensions["C"].width = 12


def generer(
    nom: str,
    sheet: str,
    titre: str,
    cols: list[tuple[str, str, bool]],
    rows: list[dict[str, str]],
    source: str,
) -> Path:
    wb = Workbook()
    ws = wb.active
    assert ws is not None
    ws.title = sheet
    ecrire_entetes(ws, cols)
    ecrire_lignes(ws, cols, rows)
    feuille_legende(wb, titre, cols, source, len(rows))
    path = OUT / nom
    wb.save(path)
    return path


def donnees_nomenclature() -> list[dict[str, str]]:
    out: list[dict[str, str]] = []

    recettes = lire_csv("10-nomenclature-srot-recettes.csv")
    code_par_ligne: dict[str, str] = {}
    for row in recettes:
        ligne_rd = int((row.get("ligne_rd") or "0").strip() or 0)
        libelle = (row.get("libelle") or "").strip()
        if ligne_rd < 1 or not libelle or "EN MILLIONS" in libelle.upper():
            continue
        code = code_rubrique(row.get("code") or "", ligne_rd, "R")
        code_par_ligne[str(ligne_rd)] = code

    for row in recettes:
        ligne_rd = int((row.get("ligne_rd") or "0").strip() or 0)
        libelle = (row.get("libelle") or "").strip()
        if ligne_rd < 1 or not libelle or "EN MILLIONS" in libelle.upper():
            continue
        code = code_par_ligne[str(ligne_rd)]
        parent_rd = premier_parent(row.get("parent_ligne_rd") or "")
        parent_code = code_par_ligne.get(parent_rd or "", "")
        code_tofe = (row.get("code_tofe_corrige") or row.get("code_tofe") or "").strip()
        out.append(
            {
                "nomenclature": "Recettes",
                "code": code,
                "libelle": libelle,
                "parent_code": parent_code,
                "code_tofe": code_tofe,
                "actif": "oui",
            }
        )

    depenses = lire_csv("11-nomenclature-srot-depenses.csv")
    code_par_ligne_d: dict[str, str] = {}
    for row in depenses:
        ligne_rd = int((row.get("ligne_rd") or "0").strip() or 0)
        libelle = (row.get("libelle") or "").strip()
        if ligne_rd < 1 or not libelle:
            continue
        code = code_rubrique(
            row.get("code") or "",
            ligne_rd,
            "D",
            CODES_DEPENSE_PROPOSES,
        )
        code_par_ligne_d[str(ligne_rd)] = code

    for row in depenses:
        ligne_rd = int((row.get("ligne_rd") or "0").strip() or 0)
        libelle = (row.get("libelle") or "").strip()
        if ligne_rd < 1 or not libelle:
            continue
        code = code_par_ligne_d[str(ligne_rd)]
        parent_rd = premier_parent(row.get("parent_ligne_rd") or "")
        parent_code = code_par_ligne_d.get(parent_rd or "", "")
        out.append(
            {
                "nomenclature": "Dépenses",
                "code": code,
                "libelle": libelle,
                "parent_code": parent_code,
                "code_tofe": "",
                "actif": "oui",
            }
        )

    return out


def donnees_comptes_suivi() -> list[dict[str, str]]:
    out: list[dict[str, str]] = []
    vus: set[str] = set()

    for row in lire_csv("comptes-douanes-petrole.csv"):
        if (row.get("famille") or "").strip().upper() != "DOUANE":
            continue
        compte = (row.get("compte") or "").strip()
        if not compte:
            continue
        nature = (row.get("nature") or "").strip()
        cle = f"{compte}|{nature}"
        vus.add(cle)
        out.append(
            {
                "compte": compte,
                "libelle": (row.get("libelle") or "").strip(),
                "nature": nature,
                "famille": "DOUANE",
                "type": (row.get("type") or "").strip(),
                "bancaire_seulement": (row.get("bancaire_seulement") or "non").strip() or "non",
                "ordre": (row.get("ordre") or "0").strip() or "0",
            }
        )

    for row in lire_csv("20-comptes-petrole-suivis.csv"):
        compte = (row.get("compte") or "").strip()
        if not compte:
            continue
        nature = (row.get("nature") or "").strip()
        cle = f"{compte}|{nature}"
        if cle in vus:
            continue
        vus.add(cle)
        out.append(
            {
                "compte": compte,
                "libelle": (row.get("libelle") or "").strip(),
                "nature": nature,
                "famille": "PETROLE",
                "type": (row.get("type") or "").strip(),
                "bancaire_seulement": "non",
                "ordre": (row.get("ordre") or "0").strip() or "0",
            }
        )

    return out


def donnees_comptes_extraction() -> list[dict[str, str]]:
    out: list[dict[str, str]] = []

    for row in lire_csv("comptes-douanes-petrole.csv"):
        if (row.get("famille") or "").strip().upper() != "DOUANE":
            continue
        compte = (row.get("compte") or "").strip()
        if not compte:
            continue
        out.append(
            {
                "id": "",
                "famille": "DOUANE",
                "compte": compte,
                "nature": (row.get("nature") or "").strip(),
                "libelle": (row.get("libelle") or "").strip(),
                "type": (row.get("type") or "").strip(),
                "code_srot": "300",
                "bancaire_seulement": (row.get("bancaire_seulement") or "non").strip() or "non",
                "regroupement": "",
                "actif": "oui",
                "ordre": (row.get("ordre") or "0").strip() or "0",
                "valide_du": "",
                "valide_au": "",
                "fichier": (row.get("fichier") or "").strip(),
                "feuille": "",
            }
        )

    for row in lire_csv("20-comptes-petrole-suivis.csv"):
        compte = (row.get("compte") or "").strip()
        if not compte:
            continue
        actif = (row.get("actif") or "oui").strip().lower()
        out.append(
            {
                "id": "",
                "famille": "PETROLE",
                "compte": compte,
                "nature": (row.get("nature") or "").strip(),
                "libelle": (row.get("libelle") or "").strip(),
                "type": (row.get("type") or "").strip(),
                "code_srot": "",
                "bancaire_seulement": "non",
                "regroupement": "",
                "actif": "oui" if actif in ("oui", "1", "true", "yes") else "non",
                "ordre": (row.get("ordre") or "0").strip() or "0",
                "valide_du": "",
                "valide_au": "",
                "fichier": (row.get("cle_fichier") or "").strip(),
                "feuille": "",
            }
        )

    for row in EXTRACTION_AUTRES:
        out.append(
            {
                "id": "",
                "famille": row["famille"],
                "compte": row["compte"],
                "nature": row["nature"],
                "libelle": row["libelle"],
                "type": row["type"],
                "code_srot": row["code_srot"],
                "bancaire_seulement": row["bancaire_seulement"],
                "regroupement": row["regroupement"],
                "actif": row["actif"],
                "ordre": row["ordre"],
                "valide_du": "",
                "valide_au": "",
                "fichier": "",
                "feuille": "",
            }
        )

    return out


def donnees_societes() -> list[dict[str, str]]:
    out: list[dict[str, str]] = []
    for row in lire_csv("22-societes-petrolieres.csv"):
        matricule = (row.get("matricule") or "").strip()
        if not matricule:
            continue
        nom = (row.get("nom_suivi") or row.get("nom_tva") or "").strip()
        if not nom:
            continue
        petrole = (row.get("dans_rd_model_petrole") or row.get("liste_suivi_petrole") or "oui").strip().lower()
        out.append(
            {
                "matricule": matricule,
                "nom": nom,
                "champ_nif": (row.get("nif") or row.get("nif_rd_model") or "").strip(),
                "redevance_sup_min": "",
                "petrole": "oui" if petrole in ("oui", "1", "true", "yes") else "non",
            }
        )
    return out


def donnees_postes() -> list[dict[str, str]]:
    cats: dict[str, str] = {}
    for row in lire_csv("postes-comptables.csv"):
        code = (row.get("code") or "").strip()
        if code:
            cats[code] = (row.get("categorie_defaut") or "TPG").strip().upper() or "TPG"

    out: list[dict[str, str]] = []
    for row in lire_csv("31-postes-comptables-oracle.csv"):
        code = (row.get("c_pc") or "").strip()
        libelle = (row.get("l_pc") or "").strip()
        if not code or not libelle:
            continue
        cat = cats.get(code, "TPG")
        if cat not in ("TPG", "AGC", "ENT"):
            cat = "TPG"
        out.append({"code": code, "libelle": libelle, "categorie": cat})
    return out


def donnees_codes_tofe() -> list[dict[str, str]]:
    return [{"code": c, "libelle": lib} for c, lib in CODES_TOFE.items()]


def main() -> None:
    parser = argparse.ArgumentParser(description="Génère les modèles Excel d'import référentiels SOF.")
    parser.add_argument(
        "--vide",
        action="store_true",
        help="Modèles vides (en-têtes + légende seulement), prêts à remplir.",
    )
    args = parser.parse_args()
    vide = bool(args.vide)

    def rows_ou_vide(rows: list[dict[str, str]]) -> list[dict[str, str]]:
        return [] if vide else rows

    specs: list[tuple[str, str, str, list[tuple[str, str, bool]], list[dict[str, str]], str]] = [
        (
            "nomenclature-srot.xlsx",
            "Nomenclature",
            "Nomenclature SROT",
            [
                ("nomenclature", "Recettes ou Dépenses", True),
                ("code", "Code rubrique", True),
                ("libelle", "Libellé", True),
                ("parent_code", "Code parent (optionnel)", False),
                ("code_tofe", "Code TOFE (recettes)", False),
                ("actif", "oui / non", False),
            ],
            rows_ou_vide(donnees_nomenclature()),
            "saisie manuelle" if vide else "10-nomenclature-srot-recettes.csv + 11-nomenclature-srot-depenses.csv",
        ),
        (
            "comptes-extraction.xlsx",
            "ComptesExtraction",
            "Comptes d'extraction",
            [
                ("id", "Id existant (modif.)", False),
                ("famille", "DOUANE, PETROLE, TVA…", True),
                ("compte", "Numéro de compte", True),
                ("nature", "Nature (pétrole)", False),
                ("libelle", "Libellé", True),
                ("type", "Type métier", False),
                ("code_srot", "Code SROT", False),
                ("bancaire_seulement", "oui / non", False),
                ("regroupement", "Regroupement", False),
                ("actif", "oui / non", False),
                ("ordre", "Ordre", False),
                ("valide_du", "Valide du (AAAA-MM-JJ)", False),
                ("valide_au", "Valide au", False),
                ("fichier", "Fichier source", False),
                ("feuille", "Feuille", False),
            ],
            rows_ou_vide(donnees_comptes_extraction()),
            "saisie manuelle" if vide else "comptes-douanes-petrole.csv + 20-comptes-petrole-suivis.csv + seed autres familles",
        ),
        (
            "comptes-suivi.xlsx",
            "ComptesSuivi",
            "Comptes de suivi",
            [
                ("compte", "Numéro de compte", True),
                ("libelle", "Libellé", True),
                ("nature", "Nature (pétrole)", False),
                ("famille", "DOUANE ou PETROLE", False),
                ("type", "Type", False),
                ("bancaire_seulement", "oui / non", False),
                ("ordre", "Ordre", False),
            ],
            rows_ou_vide(donnees_comptes_suivi()),
            "saisie manuelle" if vide else "comptes-douanes-petrole.csv (DOUANE) + 20-comptes-petrole-suivis.csv",
        ),
        (
            "societes-petrolieres.xlsx",
            "Societes",
            "Sociétés pétrolières",
            [
                ("matricule", "Matricule", True),
                ("nom", "Nom (ou nom_suivi)", True),
                ("champ_nif", "NIF", False),
                ("redevance_sup_min", "Redevance superficiaire min.", False),
                ("petrole", "oui / non", False),
            ],
            rows_ou_vide(donnees_societes()),
            "saisie manuelle" if vide else "22-societes-petrolieres.csv",
        ),
        (
            "postes-comptables.xlsx",
            "Postes",
            "Postes comptables",
            [
                ("code", "Code poste (ou c_pc)", True),
                ("libelle", "Libellé (ou l_pc)", True),
                ("categorie", "TPG | AGC | ENT", False),
            ],
            rows_ou_vide(donnees_postes()),
            "saisie manuelle" if vide else "31-postes-comptables-oracle.csv (+ catégories postes-comptables.csv)",
        ),
        (
            "codes-tofe.xlsx",
            "CodesTOFE",
            "Codes TOFE",
            [
                ("code", "Code TOFE", True),
                ("libelle", "Libellé / rubrique TOFE", True),
            ],
            rows_ou_vide(donnees_codes_tofe()),
            "saisie manuelle" if vide else "CODES_TOFE (ReprendreReferentielService)",
        ),
        (
            "exclusions-rap-ordos.xlsx",
            "OP_hors_RAP",
            "Exclusions RAP (ORDOS)",
            [
                ("ordos", "Code ordonnance (ORDOS)", True),
                ("motif", "Motif (optionnel)", False),
            ],
            [],  # toujours vide — saisie manuelle
            "aucune (saisie manuelle / export métier)",
        ),
    ]

    for nom, sheet, titre, cols, rows, source in specs:
        path = generer(nom, sheet, titre, cols, rows, source)
        print(f"OK {path.name:32s} {len(rows):4d} ligne(s)")


if __name__ == "__main__":
    main()
