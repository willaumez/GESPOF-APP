"""Moteur de tables de décision (prototype de référence) et test contre les colonnes
calculées par les macros dans RD Model Automatisé.xlsm.

Usage : python3 -I moteur_test.py <resources/sof/parametrable> <RD Model Automatisé.xlsm>
"""
import csv, math, re, sys, os
from collections import defaultdict, Counter
import openpyxl

DOSSIER, CLASSEUR = sys.argv[1], sys.argv[2]
PARAMS = {'annee2': '25', 'prefixe_ad': 25}


def lire(nom):
    # Disposition de resources/sof/parametrable/ : definitions.csv et tables/<TABLE>.csv.
    candidats = {'00-definitions.csv': ['definitions.csv', '00-definitions.csv']}.get(
        nom, [os.path.join('tables', nom), nom])
    for c in candidats:
        chemin = os.path.join(DOSSIER, c)
        if os.path.exists(chemin):
            with open(chemin, encoding='utf-8') as f:
                return list(csv.DictReader(f, delimiter=';'))
    raise FileNotFoundError(f'{nom} introuvable dans {DOSSIER}')


DEF = defaultdict(list)
for r in lire('00-definitions.csv'):
    DEF[r['table']].append(r)
TABLES = {t: sorted(lire(f'{t}.csv'), key=lambda r: int(r['priorite'])) for t in DEF}


# ---------- expressions des colonnes dérivées (liste fermée de fonctions)
def evaluer(expr, ctx):
    expr = expr.strip()
    m = re.fullmatch(r'(\w+)\((.*)\)', expr)
    if m:
        f, args = m.group(1), m.group(2)
        if f == 'ent':
            a, b = args.split('/')
            x = evaluer(a, ctx)
            return math.floor(float(x or 0) / float(b))
        parts = [p.strip() for p in re.split(r',(?![^()]*\))', args)]
        v = [evaluer(p, ctx) for p in parts]
        if f == 'droite':
            return str(v[0])[-int(v[1]):]
        if f == 'gauche':
            return str(v[0])[:int(v[1])]
        if f == 'longueur':
            return len(str(v[0] or ''))
        if f == 'egal':
            return str(v[0]).strip().lower() == str(v[1]).strip().lower()
        if f == 'superieur':
            return float(v[0]) > float(v[1])
        raise ValueError(f'fonction inconnue {f}')
    if expr.startswith('@'):
        return PARAMS[expr[1:]]
    if re.fullmatch(r'-?\d+(\.\d+)?', expr):
        return float(expr) if '.' in expr else int(expr)
    return ctx.get(expr)


# ---------- conditions d'une cellule
def norm(v):
    if isinstance(v, float) and v.is_integer():
        v = int(v)
    if isinstance(v, bool):
        return 'vrai' if v else 'faux'
    return '' if v is None else str(v).strip()


def num(v):
    try:
        return float(v)
    except (TypeError, ValueError):
        return None


def teste(cellule, valeur):
    c = cellule.strip()
    if c in ('', '*'):
        return True
    neg = c.startswith('!')
    if neg:
        c = c[1:]
    v = norm(valeur)
    m = re.fullmatch(r'(<=|>=|<|>)\s*(-?\d+(?:\.\d+)?)', c)
    if m:
        x = num(v)
        ok = x is not None and {'<': x < float(m.group(2)), '<=': x <= float(m.group(2)),
                                '>': x > float(m.group(2)), '>=': x >= float(m.group(2))}[m.group(1)]
    elif re.fullmatch(r'-?\d+\.\.-?\d+', c):
        a, b = map(float, c.split('..'))
        x = num(v)
        ok = x is not None and a <= x <= b
    else:
        ok = v.lower() in [p.strip().lower() for p in c.split('|')]
    return ok != neg


def appliquer(table, entrees, variante='COMPAT'):
    ctx = dict(entrees)
    for d in DEF[table]:
        if d['role'] == 'DERIVEE':
            ctx[d['colonne']] = evaluer(d['expression'], ctx)
    conds = [d['colonne'] for d in DEF[table] if d['role'] in ('ENTREE', 'DERIVEE')]
    sorties = [d['colonne'] for d in DEF[table] if d['role'] == 'SORTIE']
    for regle in TABLES[table]:
        if regle['variante'] not in ('TOUTES', variante):
            continue
        if all(teste(regle.get(c, ''), ctx.get(c)) for c in conds):
            out = {}
            for s in sorties:
                val = regle[s]
                out[s] = '' if val == '(vide)' else (ctx.get(val[1:]) if val.startswith('=') else val)
            return out, regle['priorite']
    return {s: '' for s in sorties}, None


# ---------- jeux de test : colonnes calculées par Excel
wb = openpyxl.load_workbook(CLASSEUR, read_only=True, data_only=True)


def lignes(feuille, ligne_entete):
    rows = list(wb[feuille].iter_rows(min_row=ligne_entete, values_only=True))
    h = [str(x).strip() if x is not None else '' for x in rows[0]]
    return [dict(zip(h, r)) for r in rows[1:] if any(x is not None for x in r) and r[0] != 'Total']


def egal(a, b):
    return norm(a) == norm(b)


resultats = []
usage = defaultdict(Counter)

# 1. Règlements sur ordonnances
ko = 0
L = lignes('Règlements (Ordonnances)', 2)
for r in L:
    out, p = appliquer('REGLEMENTS', {k: r[k] for k in ('CATEG', 'TYPE', 'TITRE', 'NAT', 'MDR')})
    usage['REGLEMENTS'][p] += 1
    ko += not egal(out['CODE'], r['CODE'])
resultats.append(('Règlements sur ordonnances · CODE', len(L), len(L) - ko))

# 2. Avances au budget (chaîne)
ko_t = ko_c = ko_b = 0
L = [r for r in lignes('Avances au Budget', 2) if r.get('C_IT')]
for r in L:
    t, p = appliquer('TITRE_AB', {'NAT': r['C_NAT'], 'CDEL': False}); usage['TITRE_AB'][p] += 1
    titre = int(t['TITRE'])
    if float(r['C_NAT'] or 0) < 100:
        c, p = appliquer('ABCD', {'C_IT': r['C_IT'], 'C_NOP': r['C_NOP'], 'C_NAT': r['C_NAT']}); usage['ABCD'][p] += 1
    else:
        c, p = appliquer('REGLEMENTS', {'CATEG': 'REG', 'TYPE': r['EXERCICE'], 'TITRE': titre, 'NAT': r['C_NAT'], 'MDR': 0}); usage['REGLEMENTS'][p] += 1
    b, p = appliquer('TITRE_AVANCES', {'C_NAT': r['C_NAT'], 'CODE': c['CODE'], 'TITRE': titre}); usage['TITRE_AVANCES'][p] += 1
    ko_t += not egal(titre, r['TITRE']); ko_c += not egal(c['CODE'], r['CODE']); ko_b += not egal(b['TITRE_BUD'], r['Titre_Bud'])
resultats += [('Avances au budget · TITRE', len(L), len(L) - ko_t), ('Avances au budget · CODE', len(L), len(L) - ko_c),
              ('Avances au budget · Titre_Bud', len(L), len(L) - ko_b)]

# 3. Crédits délégués
ko_c = ko_t = 0
L = lignes('Crédits  Délégués', 2)
for r in L:
    c, p = appliquer('CDEL_CODE', {'EXERCICE': r['Exercice'], 'C_NOP': r['C_NOP']}); usage['CDEL_CODE'][p] += 1
    t, p = appliquer('TITRE_AB', {'NAT': r['NATURE'], 'CDEL': True}); usage['TITRE_AB'][p] += 1
    ko_c += not egal(c['CODE'], r['Code']); ko_t += not egal(t['TITRE'], r['Titre'])
resultats += [('Crédits délégués · Code', len(L), len(L) - ko_c), ('Crédits délégués · Titre', len(L), len(L) - ko_t)]

# 4. Correspondants
for feuille, table, entrees in (('Recettes Correspondants', 'CORR_RECETTES', ('Catégorie',)),
                                ('Dépenses Correspondants', 'CORR_DEPENSES', ('Catégorie', 'C_IT'))):
    L = [r for r in lignes(feuille, 2) if r.get('Catégorie') and r['Catégorie'] != 'Total']
    ko = 0
    for r in L:
        e = {'CATEGORIE': r['Catégorie']}
        if 'C_IT' in entrees:
            e['C_IT'] = r['C_IT']
        c, p = appliquer(table, e); usage[table][p] += 1
        ko += not egal(c['CODE'], r['Code'])
    resultats.append((f'{feuille} · Code', len(L), len(L) - ko))

# 5. Classement courant / arriéré des crédits délégués (CDEL IG.xlsx si présent)
print(f"{'Contrôle':45} {'Lignes':>7} {'Identiques':>10}")
for nom, n, okn in resultats:
    print(f'{nom:45} {n:7d} {okn:10d}  {"OK" if n == okn else "ECART"}')
print()
for t in TABLES:
    jamais = [r['priorite'] for r in TABLES[t] if r['priorite'] not in {str(k) for k in usage[t]} and r['variante'] != 'CORRIGEE']
    print(f'{t}: {len(TABLES[t])} règles ; règles jamais déclenchées sur 2025 : {", ".join(jamais) or "aucune"}')
