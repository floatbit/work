import json,urllib.request,urllib.error,uuid,subprocess
base='http://work.localhost/api/'
board=None;time_ids=[]
def call(path,method='GET',data=None,expected=200):
    req=urllib.request.Request(base+path,data=json.dumps(data).encode() if data is not None else None,headers={'Content-Type':'application/json'},method=method)
    try:
        with urllib.request.urlopen(req) as r:status,body=r.status,json.load(r)
    except urllib.error.HTTPError as r:status,body=r.code,json.load(r)
    assert status==expected,(status,body)
    return body
try:
    t=call('times.php','POST',{'kind':'timer','hours':0,'minutes':5,'label':'Edit verification','timezone':'America/New_York'},201)['entry'];time_ids.append(t['id'])
    patch={'kind':'timer','hours':0,'minutes':5,'label':'Renamed','timezone':'America/New_York'}
    renamed=call('times.php?id='+str(t['id']),'PATCH',patch)['entry'];assert renamed['due_ms']==t['due_ms']
    patch['minutes']=10;r=call('times.php?id='+str(t['id']),'PATCH',patch);assert r['entry']['duration_ms']==600000 and r['entry']['due_ms']-r['server_ms']==600000
    call('times.php?id='+str(t['id']),'POST',{'action':'stop'})
    patch['minutes']=2;r=call('times.php?id='+str(t['id']),'PATCH',patch);assert r['entry']['state']=='disabled' and r['entry']['duration_ms']==120000
    patch['minutes']=0;call('times.php?id='+str(t['id']),'PATCH',patch,422)
    a=call('times.php','POST',{'kind':'alarm','hour':9,'minute':0,'period':'AM','recurring':True,'days':[1,2,3,4,5],'timezone':'America/New_York'},201)['entry'];time_ids.append(a['id'])
    call('times.php?id='+str(a['id']),'POST',{'action':'toggle','enabled':False})
    updated=call('times.php?id='+str(a['id']),'PATCH',{'kind':'alarm','label':'Changed alarm','hour':12,'minute':30,'period':'PM','recurring':True,'days':[0,6],'timezone':'America/New_York'})['entry']
    assert updated['state']=='disabled' and updated['hour24']==12 and updated['minute']==30 and updated['days']==[0,6]
    assert call('times.php?id='+str(a['id']),'POST',{'action':'toggle','enabled':True})['entry']['state']=='scheduled'
    board=call('index.php?resource=boards','POST',{'name':'Move verification '+uuid.uuid4().hex[:8]},201)['board']['id']
    path='index.php?board='+str(board)
    card=call(path,'POST',{'type':'todo','title':'Move verification','content':'Keep this text','due_date':'2027-01-01','completed':1},201)['item']
    moved=call(path+'&id='+str(card['id']),'POST',{'action':'move','target_type':'note'})['item']
    assert moved['id']==card['id'] and moved['type']=='note' and moved['completed']==0 and moved['content']==card['content'] and moved['due_date']==card['due_date']
    moved=call(path+'&id='+str(card['id']),'POST',{'action':'move','target_type':'todo'})['item'];assert moved['type']=='todo'
    call(path+'&id='+str(card['id']),'POST',{'action':'move','target_type':'link'},422)
    call('index.php?board=1&id='+str(card['id']),'POST',{'action':'move','target_type':'note'},404)
    print('PASS: timer duration edits, label-only countdown preservation, stopped timers stay stopped, alarm schedule edits, off alarms stay off, and board-scoped card moves preserve text and due dates.')
finally:
    for item in time_ids:call('times.php?id='+str(item),'DELETE',{})
    if board:
        code="""$c=require 'config/database.php';$a=$c['socket']?'unix_socket='.$c['socket']:'host='.$c['host'].';port='.$c['port'];$db=new PDO('mysql:'.$a.';dbname='.$c['database'],$c['username'],$c['password']);$db->beginTransaction();foreach(['items','boards'] as $t){$q=$db->prepare('DELETE FROM '.$t.' WHERE '.($t==='boards'?'id':'board_id').'=?');$q->execute([(int)$argv[1]]);}$db->commit();"""
        subprocess.run(['php','-r',code,str(board)],check=True)
    print('Temporary timers, alarm, and board removed.')
