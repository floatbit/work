import json, urllib.request, urllib.error, subprocess, datetime, uuid
from zoneinfo import ZoneInfo
created=[]
base='http://work.localhost/api/times.php'
def call(method='GET',data=None,item=None,expected=200):
    req=urllib.request.Request(base+('?id='+str(item) if item else ''),data=json.dumps(data).encode() if data is not None else None,headers={'Content-Type':'application/json'},method=method)
    try:
        with urllib.request.urlopen(req) as r: status,body=r.status,json.load(r)
    except urllib.error.HTTPError as r: status,body=r.code,json.load(r)
    assert status==expected,(status,body)
    return body
def create(data):
    result=call('POST',{'timezone':'America/New_York','label':'Verification '+uuid.uuid4().hex[:8],**data},expected=201)['entry'];created.append(result['id']);return result

def expire(item):
    code="""$c=require 'config/database.php';$a=$c['socket']?'unix_socket='.$c['socket']:'host='.$c['host'].';port='.$c['port'];$db=new PDO('mysql:'.$a.';dbname='.$c['database'],$c['username'],$c['password']);$q=$db->prepare('UPDATE time_entries SET due_ms=? WHERE id=?');$q->execute([(int)(microtime(true)*1000)-1000,(int)$argv[1]]);"""
    subprocess.run(['php','-r',code,str(item)],check=True)
try:
    t=create({'kind':'timer','hours':0,'minutes':1})
    assert t['state']=='scheduled' and t['due_ms']>call()['server_ms']
    call('POST',{'kind':'timer','hours':0,'minutes':0,'timezone':'America/New_York'},expected=422)
    call('POST',{'kind':'alarm','hour':13,'minute':0,'period':'AM','recurring':False,'timezone':'America/New_York'},expected=422)
    call('POST',{'kind':'alarm','hour':9,'minute':0,'period':'AM','recurring':True,'days':[],'timezone':'America/New_York'},expected=422)
    future=datetime.datetime.now(ZoneInfo('America/New_York'))+datetime.timedelta(minutes=3)
    a=create({'kind':'alarm','hour':future.hour%12 or 12,'minute':future.minute,'period':'AM' if future.hour<12 else 'PM','recurring':True,'days':list(range(7))})
    assert a['next_occurrence_ms']>a['due_ms']
    disabled=call('POST',{'action':'toggle','enabled':False},a['id'])['entry'];assert disabled['state']=='disabled'
    expire(a['id']);assert next(x for x in call()['entries'] if x['id']==a['id'])['state']=='disabled'
    enabled=call('POST',{'action':'toggle','enabled':True},a['id'])['entry'];assert enabled['state']=='scheduled' and enabled['due_ms']>call()['server_ms']
    expire(t['id']);expire(a['id'])
    rows=call()['entries'];assert all(next(x for x in rows if x['id']==i)['state']=='ringing' for i in created)
    assert call('POST',{'action':'stop'},t['id'])['entry']['state']=='disabled'
    restarted=call('POST',{'action':'restart'},t['id']);assert restarted['entry']['state']=='scheduled' and restarted['entry']['due_ms']-restarted['server_ms']==60000
    assert call('POST',{'action':'stop'},t['id'])['entry']['state']=='disabled'
    restarted=call('POST',{'action':'restart'},t['id']);assert restarted['entry']['due_ms']-restarted['server_ms']==60000
    next_alarm=call('POST',{'action':'stop'},a['id'])['entry'];assert next_alarm['state']=='scheduled' and next_alarm['due_ms']>call()['server_ms']
    assert call('POST',{'action':'stop'},a['id'])['entry']['due_ms']==next_alarm['due_ms']
    # Today's one-time alarm is checked unless this test crosses local midnight.
    now=datetime.datetime.now(ZoneInfo('America/New_York'))
    if future.date()==now.date():
        one=create({'kind':'alarm','hour':future.hour%12 or 12,'minute':future.minute,'period':'AM' if future.hour<12 else 'PM','recurring':False})
        expire(one['id']);call();assert call('POST',{'action':'stop'},one['id'])['entry']['state']=='done'
    print('PASS: timer creation/expiry, alarm recurrence, on/off, disabled alarms stay silent, stop, validation, and persistence.')
finally:
    for item in created: call('DELETE',{},item)
    remaining={x['id'] for x in call()['entries']}
    assert not (remaining & set(created))
    print('Temporary timers and alarms permanently removed.')
