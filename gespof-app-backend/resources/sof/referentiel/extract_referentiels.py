"""Extrait les référentiels et structures de paramétrage des classeurs SOF en CSV."""
import csv, sys, re, openpyxl
from collections import OrderedDict

X = '/home/claude/xl/'
OUT = sys.argv[1]
_cache = {}


def wb(f, data=True):
    k = (f, data)
    if k not in _cache:
        _cache[k] = openpyxl.load_workbook(X + f, read_only=True, data_only=data)
    return _cache[k]


def rows(f, s, data=True, **kw):
    return [list(r) + [None] * 40 for r in wb(f, data)[s].iter_rows(values_only=True, **kw)]


def w(nom, cols, data):
    with open(f'{OUT}/{nom}', 'w', newline='', encoding='utf-8') as fh:
        wr = csv.writer(fh, delimiter=';')
        wr.writerow(cols)
        for d in data:
            wr.writerow([('' if d.get(c) is None else d.get(c)) for c in cols])
    print(f'{nom}: {len(data)} lignes')


def s(v):
    return '' if v is None else ' '.join(str(v).split())


def num(v):
    return v if isinstance(v, (int, float)) else ''

# ---------------------------------------------------------------- 01 paramètres
params = [
    ('Depenses Manuelles.xlsm', 'Paramètres', 'B2', "Année de l'exercice", '=YEAR(B3)', 2025, 'exercice.annee', 'RACINE de la chaîne (RD Model lit [7]Paramètres)'),
    ('Depenses Manuelles.xlsm', 'Paramètres', 'B3', 'Date de la dernière mise à jour', 'saisie (InputBox macro MiseEnPage, effacée par Initialiser)', '2025-11-30', 'periode.date_situation', 'RACINE'),
    ('Depenses Manuelles.xlsm', 'Paramètres', 'B4', 'Loi de finances en exercice', 'saisie', 'LFI 2025', 'exercice.loi_en_vigueur', 'RACINE ; texte « LFI 2025 », les états lisent LEFT(…,3)'),
    ('RD Model Automatisé.xlsm', 'INITILISATION', 'C2', 'ANNEE', '=[Dépenses Manuelles]Paramètres!B2', 2025, 'exercice.annee', 'lien'),
    ('RD Model Automatisé.xlsm', 'INITILISATION', 'C3', 'DATE DE LA SITUATION HEBDOMADAIRE', '=[Dépenses Manuelles]Paramètres!B3', '2025-11-30', 'periode.date_situation', 'lien'),
    ('RD Model Automatisé.xlsm', 'INITILISATION', 'C4', 'DERNIER RD MENSUEL VALIDE', 'saisie', '2025-10-31', 'max(periode VALIDEE)', 'saisi en double, diverge du RD Synthèse'),
    ('RD Model Automatisé.xlsm', 'INITILISATION', 'C6', 'LOI DE FINANCES EN EXERCICE', '=[Dépenses Manuelles]Paramètres!B4', 'LFI 2025', 'exercice.loi_en_vigueur', 'lien'),
    ('RD Synthèse Analyse.xlsm', 'INITIALISATION', 'C2', 'ANNEE', '=[RD Model]INITILISATION!C2', 2025, 'exercice.annee', 'lien'),
    ('RD Synthèse Analyse.xlsm', 'INITIALISATION', 'C3', 'DATE DE LA SITUATION HEBDOMADAIRE', '=[RD Model]INITILISATION!C3', '2025-11-30', 'periode.date_situation', 'lien'),
    ('RD Synthèse Analyse.xlsm', 'INITIALISATION', 'C4', 'DERNIER RD MENSUEL VALIDE', 'saisie', '2025-08-31', 'max(periode VALIDEE)', 'diverge : 31/08 ici, 31/10 dans RD Model et Données Rapports (écart E3)'),
    ('RD Synthèse Analyse.xlsm', 'INITIALISATION', 'C5', 'BALANCE INITIALE (étiquette « en millions »)', "='Fiche de dépôts'!D18+D46+D48+D50", 278446964848, 'exercice.balance_initiale (calculée)', 'valeur en FCFA malgré l’étiquette'),
    ('RD Synthèse Analyse.xlsm', 'INITIALISATION', 'C6', 'LOI DE FINANCES EN EXERCICE', '=[RD Model]INITILISATION!C6', 'LFI 2025', 'exercice.loi_en_vigueur', 'lien'),
    ('RD Synthèse Analyse.xlsm', 'INITIALISATION', 'C7', 'Loi (3 lettres)', '=LEFT(C6,3)', 'LFI', 'dérivé', ''),
    ('RD Synthèse Analyse.xlsm', 'INITIALISATION', 'B7', 'Date en toutes lettres', '=TEXT(C3,"jj mmmm aaaa")', '30 novembre 2025', 'dérivé (affichage)', ''),
    ('RD Synthèse Analyse.xlsm', 'INITIALISATION', 'C11:C26', 'Contrôles « Différence de soldes »', 'RD vs Équilibre ; RD vs SROT', 0, 'controle_validation', 'deux contrôles bloquants'),
    ('Prévisions.xlsm', 'Paramètres', 'B3', 'Annee', 'saisie', 2025, 'exercice.annee', 'saisi en double'),
    ('Prévisions.xlsm', 'Paramètres', 'B4', 'Date', '=[RD Synthèse]INITIALISATION!C3', '2025-11-30', 'periode.date_situation', 'lien'),
    ('Prévisions.xlsm', 'Paramètres', 'B5', 'Mois', '=MONTH(B4)', 11, 'dérivé', ''),
    ('Analyse des Règlements.xlsm', 'Paramètres', 'C2:C7', 'ANNEE, Date, Date complète, Année, LF', '=[RD Synthèse]INITIALISATION', '2025 / 30/11/2025 / LFI', 'exercice + periode', 'lien'),
    ('Données Rapports.xlsm', 'Paramètres', 'C2:C7', 'Copie de INITIALISATION', '=[RD Synthèse]INITIALISATION', '…', 'exercice + periode', 'C4 saisi : 31/10/2025'),
    ('Analyse TVA.xlsm', 'Paramètres', 'C2', 'ANNEE EX', 'saisie', 2025, 'exercice.annee', 'isolé, non relié (nom défini « exercice »)'),
    ('Exécution DGBFiP.xlsm', 'Paramètres', 'B2', 'Année', 'saisie', 2025, 'exercice.annee', 'isolé'),
    ('Exécution DGBFiP.xlsm', 'Paramètres', 'B3', 'Loi', 'saisie', 'LFI', 'exercice.loi_en_vigueur', 'isolé'),
    ('Exécution DGBFiP.xlsm', 'Paramètres', 'B4:B6', 'Mois, Mois_Nombre, Caractère_recettes', 'saisie ; VLOOKUP ; CHAR(97+2*mois)', 'Mai / 5 / k', 'paramètre de rapport (mois choisi)', 'mois de rapport indépendant de la période'),
    ('Suivi Recettes Pétrole.xlsm', 'Paramètres', 'B3', 'Date', 'saisie', '2025-10-31', 'periode.date_situation', 'isolé, en retard d’un mois sur la chaîne'),
    ('Suivi Recettes Pétrole.xlsm', 'Paramètres', 'B5', "Lundi de la première semaine de l'année", 'saisie', '2024-12-30', 'calendrier.semaines (ISO)', 'sert aux situations hebdomadaires'),
    ('Python Methods.py', '—', 'timedelta(days=90)', "Délai de bascule en arriéré", 'constante', 90, 'exercice.delai_arriere_jours', ''),
    ('Python Methods.py', '—', 'jour_valeur / jour_extract', "Date de valeur / date d'extraction", 'arguments', '—', 'lot_import.date_valeur, lot_import.date_extraction', 'deux dates distinctes par source'),
    ('Python Methods.py', '—', 'parametres/donnees.xlsx', 'Registre des sources (Type, Nom, Ext, Catégorie, Date_Valeur, Date_Extraction, Date_Ajout)', 'fichier', '—', 'source_attendue + lot_import', 'catalogue des sources'),
    ('RD Model Automatisé.xlsm', 'Power Query Crédits délégués', 'préfixe 25', 'Préfixe des n° d’AD de l’exercice', 'en dur', 25, 'exercice.prefixe_ad', 'à paramétrer'),
    ('Analyse des Règlements.xlsm / Python', 'Dépenses Simplifiées', '15 / 25 / 28', 'Jour de règlement fictif : intérêts / solde / pensions', 'constantes', '15, 25, 28', 'parametre (dépenses manuelles)', ''),
]
w('01-parametres-classeurs.csv', ['classeur', 'feuille', 'cellule', 'libelle', 'formule_ou_origine', 'valeur_2025', 'cible_gespof', 'remarque'],
  [dict(zip(['classeur', 'feuille', 'cellule', 'libelle', 'formule_ou_origine', 'valeur_2025', 'cible_gespof', 'remarque'], p)) for p in params])

# ---------------------------------------------------------------- 13 nomenclature LF recettes
f = 'RD_Synth_se_Analyse.xlsm'
rf = rows(f, 'Recettes Budgétaires', data=False, max_row=113, max_col=13)
rv = rows(f, 'Recettes Budgétaires', data=True, max_row=113, max_col=13)
data = []
for i, (a, b) in enumerate(zip(rf, rv), start=1):
    if i < 8 or (a[0] is None and a[1] is None):
        continue
    lib = s(a[1])
    fe = a[5]
    lignes = re.findall(r'Recettes!B(\d+):N\1', str(fe)) if isinstance(fe, str) else []
    if isinstance(fe, str) and fe.startswith('=SUM(') or (isinstance(fe, str) and re.fullmatch(r'=\+?F\d+(\+F\d+)*', fe.replace(' ', ''))):
        typ = 'AGREGAT'
    elif lignes:
        typ = 'NATURE'
    elif a[0] is None and lib.isupper() and fe is None:
        typ = 'TITRE'
    else:
        typ = 'NATURE' if a[0] is not None else 'LIGNE_SPECIALE'
    lfi = a[3]
    data.append(dict(ligne=i, nature=s(a[0]), libelle=lib, type=typ,
                     lfi_2025=num(b[3]), lfi_formule=(lfi if isinstance(lfi, str) else ''),
                     lignes_rd_execution='+'.join(lignes),
                     formule_execution=s(fe)[:200] if fe is not None else '',
                     prevision=('Prévisions › Recettes Cumulées' if isinstance(a[12], str) and 'Recettes Cumulées' in a[12] else ('Prévisions › Recettes' if isinstance(a[12], str) and '[3]Recettes!' in a[12] else s(a[12])[:60])),
                     alerte=('LFI saisie avec un calcul en dur' if isinstance(lfi, str) and re.search(r'\d+\.\d+[-+]', lfi) else '')))
w('13-nomenclature-lf-recettes.csv', ['ligne', 'nature', 'libelle', 'type', 'lfi_2025', 'lfi_formule', 'lignes_rd_execution', 'formule_execution', 'prevision', 'alerte'], data)

# ---------------------------------------------------------------- 14 LF dépenses & financement (structure)
rf = rows(f, 'Depenses & Financement Budget', data=False, max_col=4)
rv = rows(f, 'Depenses & Financement Budget', data=True, max_col=4)
data = []
for i, (a, b) in enumerate(zip(rf, rv), start=1):
    if a[0] is None or i < 3:
        continue
    lib = s(a[0])
    niveau = 0 if lib.lower().startswith('titre') or lib.isupper() else (1 if not str(a[0]).startswith('   ') else 2)
    data.append(dict(ligne=i, libelle=lib, niveau_indicatif=niveau, lfi_2025=num(b[1]), lfr_2025=num(b[2]),
                     formule_lfi=(a[1] if isinstance(a[1], str) else ''), formule_lfr=(a[2] if isinstance(a[2], str) else '')))
w('14-lf-depenses-financement.csv', ['ligne', 'libelle', 'niveau_indicatif', 'lfi_2025', 'lfr_2025', 'formule_lfi', 'formule_lfr'], data)

# ---------------------------------------------------------------- 20 comptes pétrole suivis
r = rows('Suivi_Recettes_P_trole.xlsm', 'COMPTES', data=True)
data = []
for i, a in enumerate(r[1:], start=2):
    if a[0] is None:
        continue
    data.append(dict(ordre=i - 1, compte=s(a[0]), nature=s(a[1]), cle_fichier=s(a[2]), libelle=s(a[3]), type=s(a[4]), actif='oui' if a[5] else 'non'))
w('20-comptes-petrole-suivis.csv', ['ordre', 'compte', 'nature', 'cle_fichier', 'libelle', 'type', 'actif'], data)

# ---------------------------------------------------------------- 21 blocs pétrole RD Model
rf = rows('RD_Model_Automatis_.xlsm', 'Pétrole', data=False, max_row=118, max_col=4)
data = []
bloc = None
for i, a in enumerate(rf, start=1):
    if i < 3:
        continue
    if isinstance(a[3], str) and a[3].startswith('=SUM(') and a[0]:
        bloc = dict(ligne=i, cle_bloc=s(a[0]), libelle=s(a[1]), code_srot=s(a[2]), plage=a[3], societes=[])
        data.append(bloc)
    elif bloc and a[1] and i <= int(re.findall(r'\d+', bloc['plage'])[-1]):
        bloc['societes'].append((s(a[0]) or '(sans NIF)') + ' ' + s(a[1]))
    elif a[1] and 'DEDUCTION' in str(a[1]):
        data.append(dict(ligne=i, cle_bloc='', libelle=s(a[1]), code_srot='', plage='ajoute au bloc RMP (ligne 33 = 16 + 32)', societes=[]))
for d in data:
    d['nb_societes'] = len(d['societes'])
    d['societes'] = ' | '.join(d['societes'])
w('21-blocs-petrole-rd-model.csv', ['ligne', 'cle_bloc', 'libelle', 'code_srot', 'plage', 'nb_societes', 'societes'], data)

# ---------------------------------------------------------------- 22 sociétés pétrolières (union)
tva = {int(a[1]): dict(nom_tva=s(a[2]), nif=s(a[4])) for a in rows('Analyse_TVA.xlsm', 'SOCIETES ')[1:] if isinstance(a[1], (int, float))}
sui = {int(a[1]): dict(nom_suivi=s(a[2])) for a in rows('Suivi_Recettes_P_trole.xlsm', 'SOCIETES ')[1:] if isinstance(a[1], (int, float))}
rdp = {}
for a in rows('RD_Model_Automatis_.xlsm', 'Pétrole', max_row=118, max_col=3):
    m = re.match(r'^0*(\d+)\s*[A-Z_]?$', s(a[0]).replace(' ', ''))
    if m and a[1]:
        rdp.setdefault(int(m.group(1)), set()).add(s(a[0]))
data = []
for mat in sorted(set(tva) | set(sui) | set(rdp)):
    d = dict(matricule=mat, **tva.get(mat, {}), **sui.get(mat, {}))
    d['nif_rd_model'] = ' / '.join(sorted(rdp.get(mat, [])))
    d['liste_tva'] = 'oui' if mat in tva else 'non'
    d['liste_suivi_petrole'] = 'oui' if mat in sui else 'non'
    d['dans_rd_model_petrole'] = 'oui' if mat in rdp else 'non'
    data.append(d)
w('22-societes-petrolieres.csv', ['matricule', 'nif', 'nom_tva', 'nom_suivi', 'nif_rd_model', 'liste_tva', 'liste_suivi_petrole', 'dans_rd_model_petrole'], data)

# ---------------------------------------------------------------- 23 comptes douanes (RD Model › Douanes)
rf = rows('RD_Model_Automatis_.xlsm', 'Douanes', data=False, max_row=59, max_col=5)
data = []
typ = ''
for i, a in enumerate(rf, start=1):
    if i < 3:
        continue
    if a[0]:
        typ = s(a[0])
    if a[1] is None and a[2] is None:
        continue
    estcompte = bool(re.match(r'^\d{4}-\d+', s(a[1])))
    data.append(dict(ligne=i, type=typ, compte=s(a[1]) if estcompte else '', libelle=s(a[2]) if estcompte else s(a[1]), code=s(a[3]),
                     nature_ligne='COMPTE' if estcompte else 'TOTAL', formule_m1=(a[4] if isinstance(a[4], str) else '')))
w('23-comptes-douanes-rd-model.csv', ['ligne', 'type', 'compte', 'libelle', 'code', 'nature_ligne', 'formule_m1'], data)

# ---------------------------------------------------------------- 30 catégories de correspondants
R = OrderedDict([('Agences Comptables', 'AZ'), ('ANGT', 'AZ'), ('Autres Correspondants', 'AAA'), ('Correspondants : CNSS', 'AAA'),
                 ('Correspondants : Fonds de Dev. du Sport', 'AAA'), ('Assurance Maladie CNAMGS', 'AAA'), ('Cautions', 'AAB'),
                 ('Collectivités Locales', 'AAG'), ('Consignations', 'AAC'), ('Excédents', 'AAD'), ('Fonds Communs', 'AAE')])
D = OrderedDict([('Agences Comptables', 'AJ'), ('ANGT', 'AJ'), ('Dettes Croisées', 'W'), ('Assurance Maladie CNAMGS', 'AL'),
                 ('Autres Correspondants', 'AO'), ('Correspondants : CNSS', 'AN'), ('Correspondants : Fonds de Dev. du Sport', 'AM'),
                 ('Autres Op. de Trésorerie : Fds de sécurité', 'AY'), ('Cautions', 'AP'), ('Collectivités Locales', 'AX'),
                 ('Consignations', 'AQ'), ('Excédents', 'AR'), ('Bonus Collecteurs', 'AS'), ('Bonus Gestionnaires', 'AS'),
                 ('Bonus Sces Centraux', 'AS'), ('Fonds Divers', 'AV'), ('Fonds Divers : Appui action du Gvt', 'AV'),
                 ("Primes d'incitation", 'AT'), ('Fonds Communs', 'AS si C_IT=4663-278 ; AT si 4663-270…277 ; sinon AU'), ('F.E.R.', 'AW')])
obs = {}
for sens, sh in (('R', 'Recettes Correspondants'), ('D', 'Dépenses Correspondants')):
    for a in rows('RD_Model_Automatis_.xlsm', sh, min_row=3):
        if a[0] and a[0] != 'Total':
            k = (sens, s(a[0]))
            obs.setdefault(k, [0, set()])
            obs[k][0] += 1
            obs[k][1].add(s(a[15]))
data = []
for sens, table in (('R', R), ('D', D)):
    cats = list(table) + sorted({c for (sn, c) in obs if sn == sens and c not in table})
    for c in cats:
        o = obs.get((sens, c), [0, set()])
        data.append(dict(sens=sens, categorie=c, code=table.get(c, 'NONE (listée, non comptée)'), nb_comptes_2025=o[0],
                         codes_observes_classeur=','.join(sorted(o[1]))))
w('30-correspondants-categories.csv', ['sens', 'categorie', 'code', 'nb_comptes_2025', 'codes_observes_classeur'], data)

# ---------------------------------------------------------------- 31 postes comptables (référentiel Oracle complet)
r = rows('Suivi_Recettes_P_trole.xlsm', 'POSTES COMPTABLES')
data = [dict(c_pc=a[0], l_pc=s(a[1]), c_pcp=s(a[2]), c_typ=s(a[3]), n_mattir=s(a[4]), c_pc_ant=s(a[5])) for a in r[1:] if a[0] is not None]
w('31-postes-comptables-oracle.csv', ['c_pc', 'l_pc', 'c_pcp', 'c_typ', 'n_mattir', 'c_pc_ant'], data)

# ---------------------------------------------------------------- 40 fiche de dépôts
r = rows(f, 'Fiche de dépôts', data=True, max_col=5)
data, sect, ordre = [], '', 0
for i, a in enumerate(r, start=1):
    lib = s(a[1])
    if a[0] is None and lib.isupper() and a[3] is None and a[4] in (None, 0) and lib not in ('TOTAL',):
        if lib.startswith(('DISPONIBILITE', 'CHEQUES', 'CITI', 'TRESORERIE')):
            sect = lib
            if lib in ('CHEQUES', 'CITI'):
                ordre += 1
                data.append(dict(ligne=i, section=lib, ordre=ordre, domiciliation='', libelle=lib, devise='XAF', montant_0101='', montant_situation='', role='LIGNE'))
            continue
    if i in (3, 21) or not lib:
        continue
    ordre += 1
    data.append(dict(ligne=i, section=sect, ordre=ordre, domiciliation=s(a[0]), libelle=lib, devise=s(a[2]),
                     montant_0101=num(a[3]), montant_situation=num(a[4]), role='TOTAL' if s(a[0]).startswith('TOTAL') or lib == 'TOTAL' else 'LIGNE'))
w('40-fiche-depots-lignes.csv', ['ligne', 'section', 'ordre', 'domiciliation', 'libelle', 'devise', 'montant_0101', 'montant_situation', 'role'], data)

# ---------------------------------------------------------------- 41 recettes affectées
r = rows(f, 'Recettes affectées', data=True, max_col=5)
rf2 = rows(f, 'Recettes affectées', data=False, max_col=5)
data, benef = [], ''
for i, (a, af) in enumerate(zip(r, rf2), start=1):
    if i < 6 or (a[0] is None and a[1] is None and a[2] is None and a[3] is None):
        continue
    if a[2]:
        benef = s(a[2])
    lib = s(a[3])
    role = 'SOUS_TOTAL' if (a[0] is None and a[1] is None and ('TOTAL' in s(a[2]).upper() or 'TOTAL' in lib.upper())) else 'LIGNE'
    data.append(dict(ligne=i, code_recette=s(a[0]), taux=num(a[1]), beneficiaire=benef if role == 'LIGNE' else '', nature_recette=lib or s(a[2]), role=role,
                     taux_formule=(af[1] if isinstance(af[1], str) else '')))
w('41-recettes-affectees-taux.csv', ['ligne', 'code_recette', 'taux', 'beneficiaire', 'nature_recette', 'role', 'taux_formule'], data)

# ---------------------------------------------------------------- 42 dépenses manuelles (imputations)
codes = {}
for i, a in enumerate(rows('RD_Model_Automatis_.xlsm', 'Données Manuelles', max_row=95), start=1):
    if a[0] and a[16] not in (None, ''):
        codes[s(a[0]) + f'#{i - 1}'] = s(a[16])
rf = rows('Depenses_Manuelles.xlsm', 'Imputations Dépenses', data=False, max_row=82, max_col=4)
data = []
for i, a in enumerate(rf, start=1):
    if i < 3 or a[0] is None:
        continue
    lib = s(a[0])
    fo = a[2] if isinstance(a[2], str) else ''
    if a[1] in ('OUI', 'NON'):
        role = 'SAISIE' if a[1] == 'OUI' else ('CALCULEE' if fo and '!' in fo else ('SAISIE_NON_EFFACEE' if not fo or re.fullmatch(r'=[\d+\-.]+', fo) else 'CALCULEE'))
    else:
        role = 'AGREGAT'
    src = ', '.join(sorted(set(re.findall(r"'?([A-Za-zéèêàôûç ]+)'?!", fo)))) if fo else ''
    data.append(dict(ligne=i, libelle=lib, brute=s(a[1]), role=role, code_srot=codes.get(lib + f'#{i}', ''),
                     formule_janvier=fo, feuilles_sources=src,
                     remarque=('montant en dur dans la formule' if re.fullmatch(r'=[\d+\-.]+', fo or 'x') else '')))
w('42-depenses-manuelles-imputations.csv', ['ligne', 'libelle', 'brute', 'role', 'code_srot', 'feuilles_sources', 'formule_janvier', 'remarque'], data)

# ---------------------------------------------------------------- 43 prévisions de recettes (lignes et codes)
rf = rows('Pr_visions.xlsm', 'Recettes', data=False, max_row=163, max_col=4)
data, direction = [], ''
for i, a in enumerate(rf, start=1):
    if a[0] is None and a[1] is None:
        continue
    lib = s(a[0])
    if lib.startswith('Direction') or lib.upper().startswith(('DIRECTION', 'TOTAL DGI', 'TOTAL DGDDI', 'TOTAL DGH')):
        if lib.startswith('Direction'):
            direction = lib
    fo = a[2] if isinstance(a[2], str) else ''
    data.append(dict(ligne=i, bloc=direction, libelle=lib, code=s(a[1]), formule_janvier=fo[:160],
                     source=('DGI' if "DGI!" in fo else 'DGH' if 'DGH!' in fo else 'DGDDI' if 'DGDDI!' in fo else ('calcul' if fo else ('saisie' if a[2] is not None else '')))))
w('43-previsions-recettes-lignes.csv', ['ligne', 'bloc', 'libelle', 'code', 'source', 'formule_janvier'], data)

# ---------------------------------------------------------------- 44 grilles plans de l'exercice (Tirages, Prévisions dépenses, Autres recettes, Titrisation)
data = []
for sh, nmax, col in (('Tirages', 62, 1), ('Prévisions Dépenses', 11, 0), ('Autres recettes', 8, 0), ('Titrisation-charges', 54, 0)):
    rf = rows(f, sh, data=False, max_row=nmax, max_col=4)
    for i, a in enumerate(rf, start=1):
        lib = s(a[col])
        if not lib or lib.startswith('='):
            continue
        fo = a[col + 1] if isinstance(a[col + 1], str) else ''
        data.append(dict(feuille=sh, ligne=i, libelle=lib, formule_janvier=fo[:160], role='CALCUL' if fo else ('SAISIE' if a[col + 1] is not None else 'TITRE/SAISIE')))
w('44-grilles-plans-exercice.csv', ['feuille', 'ligne', 'libelle', 'role', 'formule_janvier'], data)
