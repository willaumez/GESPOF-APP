"""Extrait la nomenclature SROT (Recettes, Dépenses) du RD Model avec la composition
exacte de chaque agrégat (lignes signées), et vérifie la composition sur les valeurs."""
import csv, re, sys, openpyxl
from decimal import Decimal

SRC = '/home/claude/xl/RD_Model_Automatis_.xlsm'
OUT = sys.argv[1]

wbf = openpyxl.load_workbook(SRC, read_only=True)
wbv = openpyxl.load_workbook(SRC, read_only=True, data_only=True)

RX_RANGE = re.compile(r'SUM\(([A-Z]+)(\d+):\1(\d+)\)')


def parse_agregat(f, col):
    """Retourne une liste [(signe, ligne)] si la formule est un agrégat de lignes de la même feuille."""
    if not isinstance(f, str) or not f.startswith('='):
        return None
    s = f[1:].replace('$', '').replace(' ', '')
    if any(k in s for k in ('SUMIF', '!', 'INDIRECT', '/')):
        return None
    terms = []
    # SUM(Cx:Cy)
    def rng(m):
        a, b = int(m.group(2)), int(m.group(3))
        return '+'.join(f'{col}{i}' for i in range(a, b + 1))
    s = RX_RANGE.sub(rng, s)
    # SUM(a,b,c) -> (a+b+c) ; =+X+SUM(...)
    s = re.sub(r'SUM\(([^()]*)\)', lambda m: '+'.join(m.group(1).split(',')), s)
    if not re.fullmatch(r'[+\-A-Z0-9]+', s):
        return None
    for sign, c, r in re.findall(r'([+\-]?)([A-Z]+)(\d+)', s):
        if c != col:
            return None
        terms.append((-1 if sign == '-' else 1, int(r)))
    return terms or None


def source_de(f):
    if not isinstance(f, str):
        return 'SAISIE' if f not in (None, '') else ''
    m = []
    for key, lab in [("Douanes!", 'DOUANES'), ("Impôts!", 'IMPOTS'), ('TCD_TVA_DC', 'TVA_DC'),
                     ("Avance Appuis et Emprunts", 'AAE'), ('Recettes_Correspondants', 'CORR_R'),
                     ('Pétrole!', 'PETROLE'), ('Dépenses_Correspondants', 'CORR_D'), ('Manuelles[', 'MANUELLES'),
                     ('Règlements', 'REGLEMENTS'), ('Avances', 'AVANCES'), ('Crédits_Délégués', 'CDEL')]:
        if key in f:
            m.append(lab)
    return '+'.join(dict.fromkeys(m))


def extraire(feuille, col_code, col_lib, col_m1, col_excl=None, col_tofe=None, max_row=118):
    wf, wv = wbf[feuille], wbv[feuille]
    rows_f = list(wf.iter_rows(min_row=1, max_row=max_row, values_only=True))
    rows_v = list(wv.iter_rows(min_row=1, max_row=max_row, values_only=True))
    ci = lambda L: openpyxl.utils.column_index_from_string(L) - 1
    lignes = {}
    for i, (rf, rv) in enumerate(zip(rows_f, rows_v), start=1):
        rf = list(rf) + [None] * 30; rv = list(rv) + [None] * 30
        lib = rf[ci(col_lib)]
        if lib is None or i <= 2:
            continue
        if isinstance(lib, str) and lib.startswith('='):
            continue
        code = rf[ci(col_code)]
        code = '' if code is None else str(code).strip()
        f = rf[ci(col_m1)]
        agg = parse_agregat(f, col_m1)
        lignes[i] = dict(ligne_rd=i, code=code, libelle=' '.join(str(lib).split()), formule_m1=f if isinstance(f, str) else ('' if f is None else f),
                         agg=agg, source=source_de(f), v_m1=rv[ci(col_m1)],
                         code_synthese=(str(rf[ci(col_excl)]).strip() if col_excl and rf[ci(col_excl)] is not None else ''),
                         rubrique_tofe=(str(rf[ci(col_tofe)]).strip() if col_tofe and rf[ci(col_tofe)] not in (None, '') else ''),
                         code_tofe=(str(rf[ci(col_tofe) + 1]).strip() if col_tofe and rf[ci(col_tofe) + 1] not in (None, '') else ''))
    # type de ligne
    enfants_de = {}
    for L in lignes.values():
        if L['agg']:
            for s, r in L['agg']:
                enfants_de.setdefault(r, []).append(L['ligne_rd'])
    for L in lignes.values():
        lib = L['libelle'].upper()
        if L['agg']:
            L['type'] = 'AGREGAT'
        elif L['formule_m1'] in ('', None) and L['v_m1'] in (None, ''):
            L['type'] = 'TITRE' if not L['code'] else 'DONT'
        elif isinstance(L['formule_m1'], str) and L['source']:
            L['type'] = 'FEUILLE'
        else:
            L['type'] = 'FEUILLE'
        if lib.startswith('EN MILLIONS'):
            L['type'] = 'NOTE'
        if lib.startswith('. DONT') or lib.startswith('DONT') :
            L['type'] = 'DONT'
        L['parents'] = enfants_de.get(L['ligne_rd'], [])
    # contrôle : les agrégats reproduisent la valeur Excel
    ecarts = []
    for L in lignes.values():
        if L['agg']:
            tot = Decimal(0)
            for s, r in L['agg']:
                v = lignes.get(r, {}).get('v_m1')
                if isinstance(v, (int, float)):
                    tot += s * Decimal(str(v))
            v0 = L['v_m1'] if isinstance(L['v_m1'], (int, float)) else 0
            if abs(tot - Decimal(str(v0))) > Decimal('0.000001'):
                ecarts.append((L['ligne_rd'], L['libelle'], float(tot), v0))
    return lignes, ecarts


def composition(L, lignes):
    if not L['agg']:
        return ''
    out = []
    for s, r in L['agg']:
        c = lignes.get(r, {}).get('code') or f'L{r}'
        out.append(('+' if s > 0 else '-') + (c if c.startswith('L') else f'{c}(L{r})'))
    return ' '.join(out)


def ecrire(nom, lignes, cols):
    with open(f'{OUT}/{nom}', 'w', newline='', encoding='utf-8') as fh:
        w = csv.writer(fh, delimiter=';')
        w.writerow(cols)
        for L in lignes.values():
            row = dict(L)
            row['composition'] = composition(L, lignes)
            row['parent_ligne_rd'] = ','.join(str(p) for p in L['parents'])
            row['formule_m1'] = str(L['formule_m1'])[:400]
            w.writerow([row.get(c, '') for c in cols])


rec, er = extraire('Recettes', 'A', 'B', 'C', col_tofe='P', max_row=110)
dep, ed = extraire('Dépenses', 'B', 'C', 'D', col_excl='A', max_row=112)
cols_r = ['ligne_rd', 'code', 'libelle', 'type', 'parent_ligne_rd', 'composition', 'source', 'rubrique_tofe', 'code_tofe', 'formule_m1']
cols_d = ['ligne_rd', 'code', 'code_synthese', 'libelle', 'type', 'parent_ligne_rd', 'composition', 'source', 'formule_m1']
ecrire('10-nomenclature-srot-recettes.csv', rec, cols_r)
ecrire('11-nomenclature-srot-depenses.csv', dep, cols_d)
print('recettes', len(rec), 'lignes;', sum(1 for L in rec.values() if L['code']), 'codées;', 'types', {t: sum(1 for L in rec.values() if L['type'] == t) for t in {L['type'] for L in rec.values()}})
print('depenses', len(dep), 'lignes;', sum(1 for L in dep.values() if L['code']), 'codées;', 'types', {t: sum(1 for L in dep.values() if L['type'] == t) for t in {L['type'] for L in dep.values()}})
print('ecarts agregats recettes', er)
print('ecarts agregats depenses', ed)
# feuilles sans code
print('feuilles sans code R:', [(L['ligne_rd'], L['libelle']) for L in rec.values() if L['type'] == 'FEUILLE' and not L['code']])
print('feuilles sans code D:', [(L['ligne_rd'], L['libelle']) for L in dep.values() if L['type'] == 'FEUILLE' and not L['code']])
print('lignes non rattachées a un agregat R:', [(L['ligne_rd'], L['libelle'][:30]) for L in rec.values() if not L['parents'] and L['type'] in ('FEUILLE','DONT')])
print('lignes non rattachées a un agregat D:', [(L['ligne_rd'], L['libelle'][:30]) for L in dep.values() if not L['parents'] and L['type'] in ('FEUILLE','DONT')])
