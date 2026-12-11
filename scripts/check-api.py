"""Exercise the running API; removes only cards created by this check."""
import json, urllib.request, urllib.error, uuid
base = 'http://work.localhost/api/index.php'
created = []
def request(method='GET', data=None, item_id=None, expected=200):
    req = urllib.request.Request(base + (f'?id={item_id}' if item_id else ''), data=json.dumps(data).encode() if data is not None else None, headers={'Content-Type': 'application/json'}, method=method)
    try:
        with urllib.request.urlopen(req) as response: status, body = response.status, json.load(response)
    except urllib.error.HTTPError as response: status, body = response.code, json.load(response)
    assert status == expected, (status, body)
    return body
try:
    existing = request()['items']
    prefix = 'API check ' + uuid.uuid4().hex[:8]
    for kind in ['todo', 'todo', 'note', 'link']:
        item = request('POST', {'type':kind, 'title':prefix, 'content':'Line one\nLine two', 'url':'https://example.com' if kind == 'link' else None}, expected=201)['item']
        created.append(item)
    todo = created[0]
    updated = request('PATCH', {'title':prefix+' edited', 'completed':1, 'due_date':'2026-12-20'}, todo['id'])['item']
    assert int(updated['completed']) == 1 and updated['due_date'] == '2026-12-20'
    request('PATCH', {'type':'note'}, todo['id'], 422)
    request('POST', {'type':'link', 'title':'Unsafe URL', 'url':'javascript:alert(1)'}, expected=422)
    request('POST', {'type':'todo', 'title':' '}, expected=422)
    request('PATCH', {'due_date':'2026-02-31'}, todo['id'], 422)
    all_todos = [x for x in request()['items'] if x['type'] == 'todo']
    ids = [int(x['id']) for x in all_todos][::-1]
    request('POST', {'action':'reorder', 'type':'todo', 'ids':ids})
    assert [int(x['id']) for x in request()['items'] if x['type']=='todo'] == ids
    request('POST', {'action':'reorder', 'type':'todo', 'ids':[int(created[2]['id'])]}, expected=409)
    print('PASS: create all types, edit, completion, date and URL validation, persisted reorder, and blocked column changes.')
finally:
    for item in created: request('DELETE', {}, item['id'])
    # Restore any existing to-do ordering after exercising reversal.
    original_ids = [int(x['id']) for x in existing if x['type']=='todo']
    request('POST', {'action':'reorder','type':'todo','ids':original_ids})
    print('Temporary test cards removed; original order restored.')
