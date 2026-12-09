"""Compare le moteur de tables à un portage ligne à ligne des macros VBA,
sur toutes les combinaisons des valeurs citées dans les macros (cas absents des données 2025 compris)."""
import sys, math, itertools, importlib.util, os
# Les CSV sont dans resources/sof/parametrable/ (dossier parent de outils/).
_outils = os.path.dirname(os.path.abspath(__file__))
sys.argv = [sys.argv[0], os.path.dirname(_outils), sys.argv[1]]
src = open(os.path.join(_outils, 'moteur_test.py'), encoding='utf-8').read().split('# ---------- jeux de test')[0]
exec(src)

def vba_reglements(cat, tp, tt, nat, mdr=0):
    nat3, nat4 = math.floor(nat / 1000), math.floor(nat / 100)
    code = ''
    if cat.upper() in ('REG', 'TPG') and mdr < 700:
        if tp.upper() == 'ANT':
            if tt == 1: code = 'C'
            elif tt == 2:
                code = 'B2'
                if nat in (669101, 664905, 664904, 661905, 661904, 661903, 661902, 661901): code = 'B'
                elif nat3 == 661: code = 'A'
            elif tt == 3: code = 'D'
            elif tt == 4:
                code = 'H'
                if nat4 == 6451: code = 'E'
                elif nat3 == 631: code = 'F'
                elif nat3 == 646 or nat4 == 6454: code = 'G'
            elif tt == 5: code = 'I'
            elif tt == 6: code = 'M'
        else:
            if tt == 1: code = 'S'
            elif tt == 2:
                if nat3 in (669, 663) or nat in (661103, 661107): code = 'O'
            elif tt == 3:
                code = 'Z'
                if nat3 in (6051, 6052, 6053): code = 'V'
                elif nat3 == 611: code = 'Y'
                elif nat3 == 612: code = 'X'
            elif tt == 4:
                code = 'AG'
                if nat4 == 6451: code = 'AA'
                elif nat3 == 631: code = 'AB'
                elif nat3 == 646: code = 'AC'
                elif nat3 == 648: code = 'AE'
            elif tt == 5: code = 'AH'
            elif tt == 6: code = 'AK2'
    return code

def vba_abcd(compte, op, nat, an='25'):
    code = ''
    if op.upper() in ('N', 'B'):
        if compte[-2:] == an:
            for vals, c in (((12, 653104), 'AK1'), ((51,), 'X'), ((53,), 'V'), ((56, 611102), 'Y'), ((54, 55, 57, 59, 619101, 613201, 613209), 'Z'),
                            ((61,), 'AA'), ((63, 619101), 'AB'), ((52, 58, 67, 69), 'AK2'), ((71, 72, 79), 'AH')):
                if nat in vals: return c
        else:
            for vals, c in (((31, 33), 'A'), ((41, 42, 44), 'B'), ((12,), 'M'), ((51, 53, 56, 54, 55, 57, 59), 'D'), ((61,), 'E'), ((63,), 'F'),
                            ((52, 58, 67, 69), 'M'), ((71, 72, 79), 'I')):
                if nat in vals: return c
    return code

def vba_titre_ab(nat, cdel=True):
    g = math.floor(nat / 10000)
    m = {67: 1, 60: 3, 61: 3, 62: 3, 63: 4, 64: 4, 65: 6, 66: 2, **{k: 5 for k in range(20, 27)}}
    if cdel:
        return 2 if g == 0 else m.get(g, 0)
    return m.get(g, 0) if nat > 100 else 0

def vba_titre_avances(num, code_len, titre):
    if code_len > 0:
        if titre == 0:
            for vals, t in (((44, 41), 2), ((54, 55, 57, 59, 56, 51, 53), 3), ((63, 61), 4), ((71, 72, 79), 5), ((52, 58, 67, 69, 12), 6)):
                if num in vals: return t
            return 0
        return titre
    return 0

natures = sorted({12, 31, 33, 41, 42, 44, 51, 52, 53, 54, 55, 56, 57, 58, 59, 61, 63, 67, 69, 71, 72, 79, 99, 100, 101,
                  653104, 611102, 619101, 613201, 613209, 669101, 664905, 664904, 661905, 661904, 661903, 661902, 661901,
                  661101, 661103, 661107, 661909, 663206, 669999, 605101, 605201, 605301, 611101, 612101, 613101,
                  645101, 645301, 645401, 631104, 646101, 648101, 647101, 202409, 221201, 261101, 271101, 652101, 671111, 0, 5, 1000})
n = ko = 0
for cat, tp, tt, nat, mdr in itertools.product(('REG', 'TPG', 'AGC', 'ENT'), ('ANT', 'EX'), range(0, 8), natures, (0, 101, 699, 700, 710, 999)):
    n += 1
    ko += appliquer('REGLEMENTS', dict(CATEG=cat, TYPE=tp, TITRE=tt, NAT=nat, MDR=mdr))[0]['CODE'] != vba_reglements(cat, tp, tt, nat, mdr)
print(f'REGLEMENTS     {n:7d} cas, écarts {ko}')
n = ko = 0
for compte, op, nat in itertools.product(('4701-525', '4701-524', '4706-125', '4701-522'), ('N', 'B', 'R', 'X'), natures):
    n += 1
    ko += appliquer('ABCD', dict(C_IT=compte, C_NOP=op, C_NAT=nat))[0]['CODE'] != vba_abcd(compte, op, nat)
print(f'ABCD           {n:7d} cas, écarts {ko}')
n = ko = 0
for nat, cdel in itertools.product(natures + list(range(0, 700000, 997)), (True, False)):
    n += 1
    ko += int(appliquer('TITRE_AB', dict(NAT=nat, CDEL=cdel))[0]['TITRE']) != vba_titre_ab(nat, cdel)
print(f'TITRE_AB       {n:7d} cas, écarts {ko}')
n = ko = 0
for nat, code, titre in itertools.product(natures, ('', 'Z', 'AK2'), range(0, 7)):
    n += 1
    ko += int(appliquer('TITRE_AVANCES', dict(C_NAT=nat, CODE=code, TITRE=titre))[0]['TITRE_BUD']) != vba_titre_avances(nat, len(code), titre)
print(f'TITRE_AVANCES  {n:7d} cas, écarts {ko}')
