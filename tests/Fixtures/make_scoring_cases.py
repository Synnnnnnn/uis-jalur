"""Generate scoring test cases and their expected results by running the prototype's calc().

Usage (from the project root):
    python tests/Fixtures/make_scoring_cases.py C:/laragon/www/LNPT_UIS tests/Fixtures/scoring_cases.json

Re-run only when the prototype rules change on purpose; then run the Pest tests again.
"""
import json, random, sys, copy

proto, out_path = sys.argv[1], sys.argv[2]
sys.path.insert(0, proto)
import app as P  # the prototype; importing only loads config.json, it does not start a server

CFG = P.CFG
GRADES = CFG['grades']
LEVELS = CFG['levels']
TEACH = CFG['targets']['teach']
INDEXES = ['MyJurnal', 'MyCite', 'Scopus', 'WoS', 'ERA', 'Kajian Kes', 'SINTA 1', 'SINTA 2', 'SINTA 3', 'SINTA 6', 'Lain-lain']


def applicable(jalur):
    return [s for s in CFG['sections'] if s['group'] in P.GROUPS + ['B', jalur]]


def make_fields(method, rnd):
    if method == 'teach':
        return {'hours': rnd.choice([rnd.randint(0, 16), round(rnd.uniform(0, 16), 1)])}
    if method == 'quality':
        return {'kind': rnd.choice(['Penilaian pelajar', 'Pencerapan PdP']), 'value': round(rnd.uniform(1, 5), 2)}
    if method == 'ubp':
        return {'level': rnd.choice(LEVELS + ['Tidak sah']), 'role': rnd.choice(['Utama', 'Bersama'])}
    if method in ('research', 'grant'):
        return {'role': rnd.choice(['Ketua', 'Ahli', 'Proposal', 'Lain'])}
    if method == 'cpd':
        return {'hours': rnd.randint(0, 30)}
    if method in ('pubquality', 'pubcount'):
        return {'index': rnd.choice(INDEXES)}
    return {}


def make_decision(method, rnd, criteria=False):
    roll = rnd.random()
    if roll < 0.08 and not criteria:
        return None  # not reviewed yet
    if roll < 0.22 and not criteria:
        return {'status': 'invalid', 'score': None, 'note': rnd.choice(['', 'Bukti tidak lengkap'])}
    score = rnd.choice([1, 2, 3, 4, 5, 5, 4, None if rnd.random() < 0.05 else 3])
    return {'status': 'valid', 'score': score, 'note': ''}


def random_case(rnd, n):
    jalur = rnd.choice(list(CFG['tracks']))
    lo, hi = TEACH[jalur]
    case = {
        'name': f'random #{n}',
        'grade': rnd.choice(GRADES),
        'jalur': jalur,
        'teaching_target': rnd.choice([lo, hi, (lo + hi) / 2, rnd.randint(lo, hi)]),
        'settings': {'min_policy': rnd.choice(['warn', 'factor']), 'index_policy': rnd.choice(['count', 'category'])},
        'records': {}, 'decisions': {}, 'component_reviews': {},
    }
    for s in applicable(jalur):
        code, m = s['id'], s['method']
        if s['share']:
            rows = case['records'].get(s['share'], [])
            case['decisions'][code] = {r['id']: d for r in rows if (d := make_decision(m, rnd)) is not None}
        elif s['criteria']:
            rows = []
            for i, title in enumerate(s['criteria']):
                if rnd.random() < 0.9:
                    rows.append({'id': str(i), 'title': title, 'fields': {}})
            case['records'][code] = rows
            case['decisions'][code] = {str(i): d for i in range(len(s['criteria'])) if rnd.random() < 0.9 and (d := make_decision(m, rnd, True))}
        else:
            count = rnd.choice([0, 0, 1, 2, 3, 4, 6]) if m != 'bonus' else rnd.choice([0, 1, 2])
            rows = [{'id': f'{code}-{k}', 'title': f'{code} rekod {k}', 'fields': make_fields(m, rnd)} for k in range(count)]
            case['records'][code] = rows
            case['decisions'][code] = {r['id']: d for r in rows if (d := make_decision(m, rnd)) is not None}
        review = {}
        if rnd.random() < 0.5:
            review['empty_confirmed'] = True
        if m == 'impact':
            review['overall'] = rnd.choice([None, 1, 2, 3, 4, 5, 2.5])
        if m == 'bonus':
            review['overall'] = rnd.choice([None, 0, 1, 2, 3.5, 5])
        if review:
            case['component_reviews'][code] = review
    return case


def persona(name, grade, jalur, target, settings, plan):
    """A readable, fully reviewed case. plan: {code: [(fields, decision), ...]} for normal components."""
    case = {'name': name, 'grade': grade, 'jalur': jalur, 'teaching_target': target, 'settings': settings,
            'records': {}, 'decisions': {}, 'component_reviews': {}}
    for s in applicable(jalur):
        code = s['id']
        if s['share']:
            rows = case['records'].get(s['share'], [])
            case['decisions'][code] = {r['id']: {'status': 'valid', 'score': 4, 'note': ''} for r in rows}
            if not rows:
                case['component_reviews'][code] = {'empty_confirmed': True}
        elif s['criteria']:
            case['records'][code] = [{'id': str(i), 'title': t, 'fields': {}} for i, t in enumerate(s['criteria'])]
            case['decisions'][code] = {str(i): {'status': 'valid', 'score': 4, 'note': ''} for i in range(len(s['criteria']))}
        else:
            entries = plan.get(code, [])
            rows = [{'id': f'{code}-{k}', 'title': f'{code} rekod {k}', 'fields': f} for k, (f, _) in enumerate(entries)]
            case['records'][code] = rows
            case['decisions'][code] = {r['id']: d for r, (_, d) in zip(rows, entries)}
            if not rows:
                case['component_reviews'][code] = {'empty_confirmed': True}
    return case


def ok(score=4):
    return {'status': 'valid', 'score': score, 'note': ''}


PERSONAS = [
    persona('Pensyarah Kanan DK52, J1, all complete', 'DK52', 'J1', 32, {'min_policy': 'warn', 'index_policy': 'count'}, {
        'I-A': [({'hours': 16}, ok()), ({'hours': 15}, ok())],
        'I-B': [({'kind': 'Penilaian pelajar', 'value': 4.2}, ok()), ({'kind': 'Pencerapan PdP', 'value': 4.5}, ok())],
        'II-A': [({'level': 'Projek Tahun Akhir', 'role': 'Utama'}, ok())] * 4,
        'II-C': [({}, ok(3))],
        'III-A': [({'role': 'Ahli'}, ok())],
        'III-B': [({}, ok()), ({}, ok())],
        'III-C': [({'index': 'MyCite'}, ok()), ({'index': 'Scopus'}, ok())],
        'IV-A': [({'hours': 24}, ok()), ({'hours': 12}, ok())],
        'V-B': [({}, ok(4))], 'V-C': [({}, ok(5))],
        'J1-A': [({}, ok(4)), ({}, ok(5)), ({}, ok(3))],
        'J1-B': [({}, ok(4)), ({}, ok(4))],
        'J1-C': [({}, ok(3)), ({}, ok(4)), ({}, ok(4))],
    }),
    persona('Profesor Madya DK54, J2, category indexing', 'DK54', 'J2', 26, {'min_policy': 'warn', 'index_policy': 'category'}, {
        'I-A': [({'hours': 26}, ok())],
        'I-B': [({'kind': 'Penilaian pelajar', 'value': 4.0}, ok())],
        'III-A': [({'role': 'Ketua'}, ok()), ({'role': 'Ahli'}, ok())],
        'III-B': [({}, ok())] * 3,
        'III-C': [({'index': 'Scopus'}, ok())],
        'J2-A1': [({'role': 'Ketua'}, ok()), ({'role': 'Ahli'}, ok())],
        'J2-A2': [({}, ok())],
        'J2-B1': [({'index': 'Scopus'}, ok()), ({'index': 'WoS'}, ok()), ({'index': 'Scopus'}, ok())],
    }),
    persona('Ketua Jabatan DK45, J3, below minimum with factor policy', 'DK45', 'J3', 20, {'min_policy': 'factor', 'index_policy': 'count'}, {
        'I-A': [({'hours': 9}, ok()), ({'hours': 11}, ok())],
        'II-A': [({'level': 'Projek Tahun Akhir', 'role': 'Utama'}, ok())] * 10,
        'II-C': [({}, ok(4))] * 3,
        'III-A': [({'role': 'Ahli'}, ok())],
        'III-B': [({}, ok())] * 3,
        'III-C': [({'index': 'MyJurnal'}, ok())],
        'V-B': [({}, ok(4))] * 4, 'V-C': [({}, ok(3))] * 2,
        'J3-A': [({}, ok(4))] * 6,
        'J3-B': [({}, ok(3))] * 2,
    }),
    persona('Pensyarah Muda DK41, J4, one record rejected', 'DK41', 'J4', 24, {'min_policy': 'warn', 'index_policy': 'count'}, {
        'I-A': [({'hours': 20}, ok())],
        'III-C': [({'index': 'MyJurnal'}, ok()), ({'index': 'SINTA 4'}, ok())],
        'J4-A': [({}, ok(5)), ({}, ok(4))],
        'J4-B': [({}, ok(4)), ({}, ok(4)), ({}, {'status': 'invalid', 'score': None, 'note': 'Bukti tiada'})],
        'J4-C': [({}, ok(5))] * 3,
    }),
]
PERSONAS[1]['component_reviews']['J2-A2'] = {'overall': 4}


def to_prototype(case):
    """Neutral case -> the prototype's (r, review) dicts."""
    r = {'grade': case['grade'], 'track': case['jalur'], 'target': case['teaching_target'], 'path': 'A', 'data': {}}
    for code, rows in case['records'].items():
        r['data'][code] = [{'id': x['id'], 'title': x['title'], **x['fields']} for x in rows]
    items = {}
    for s in applicable(case['jalur']):
        code = s['id']
        rows = {rid: {'status': 'yes' if d['status'] == 'valid' else 'no', 'score': '' if d['score'] is None else d['score'], 'note': d['note']}
                for rid, d in case['decisions'].get(code, {}).items()}
        cr = case['component_reviews'].get(code, {})
        item = {'rows': rows}
        if cr.get('empty_confirmed'):
            item['empty_confirm'] = True
        if cr.get('overall') is not None:
            item['overall'] = cr['overall']
        items[code] = item
    settings = {**P.defaults(), **case['settings']}
    return r, {'items': items}, settings


def expected(case):
    r, review, settings = to_prototype(case)
    res = P.calc(r, review, settings)
    return {
        'items': {k: {'mark': v['mark'], 'max': v['max'], 'count': v['count'], 'proposal': v.get('proposal')} for k, v in res['items'].items()},
        'teras': res['teras'], 'jalur': res['jalur'],
        'warnings': res['warnings'], 'incomplete': res['incomplete'],
    }


rnd = random.Random(20261209)
cases = PERSONAS + [random_case(rnd, n) for n in range(1, 201)]
for c in cases:
    c['expected'] = expected(c)

json.dump({'generated_from': 'LNPT_UIS/app.py calc()', 'cases': cases}, open(out_path, 'w', encoding='utf-8'), ensure_ascii=False, separators=(',', ':'))
print(len(cases), 'cases written')
for c in PERSONAS:
    e = c['expected']
    print(f"  {c['name']}: TERAS {e['teras']:.4f} + JALUR {e['jalur']:.4f} = {e['teras'] + e['jalur']:.4f}; incomplete {len(e['incomplete'])}, warnings {len(e['warnings'])}")
