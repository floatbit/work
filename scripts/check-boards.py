import urllib.request, urllib.error, json, uuid, subprocess
base='http://work.localhost/api/index.php'
created=[]
tag_a='check-'+uuid.uuid4().hex[:12]
tag_b='check-'+uuid.uuid4().hex[:12]
def call(method='GET', data=None, board=1, item=None, resource=None, expected=200):
    url=base+ ('?resource='+resource if resource else '?board='+str(board)) + ('&id='+str(item) if item else '')
    req=urllib.request.Request(url,data=json.dumps(data).encode() if data is not None else None,headers={'Content-Type':'application/json'},method=method)
    try:
        with urllib.request.urlopen(req) as r: status, body=r.status,json.load(r)
    except urllib.error.HTTPError as r: status,body=r.code,json.load(r)
    assert status==expected,(status,body)
    return body
try:
    for name in ['Verification '+uuid.uuid4().hex[:6], 'Verification '+uuid.uuid4().hex[:6]]:
        created.append(call('POST',{'name':name},resource='boards',expected=201)['board']['id'])
    a,b=created
    def link(tags): return call('POST',{'type':'link','title':'Tag verification','url':'https://example.com','tags':tags},board=a,expected=201)
    first=link([tag_a])['item']; second=link([tag_b])['item']
    assert call(board=a)['recent_tags'][:2]==[tag_b,tag_a]
    result=link([tag_a.upper()])
    assert result['item']['tags']==[tag_a] and result['recent_tags'][0]==tag_a
    assert call(board=b)['items']==[] and call(board=b)['recent_tags'][0]==tag_a
    note=call('POST',{'type':'note','title':'Tagged note check','content':'Preserve this note text','tags':[tag_b.upper()]},board=b,expected=201)['item']
    assert note['tags']==[tag_b] and note['content']=='Preserve this note text'
    assert call(board=a)['recent_tags'][0]==tag_b
    updated=call('PATCH',{'content':'Edited note text'},board=b,item=note['id'])['item']
    assert updated['tags']==[tag_b] and updated['content']=='Edited note text'
    updated=call('PATCH',{'tags':[]},board=b,item=note['id'])['item']
    assert updated['tags']==[] and updated['content']=='Edited note text'
    assert call(board=b)['recent_tags']==call(board=a)['recent_tags']
    call('PATCH',{'title':'Wrong board'},board=b,item=first['id'],expected=404)
    call('DELETE',{},board=b,item=first['id'],expected=404)
    call('POST',{'action':'reorder','type':'link','ids':[first['id']]},board=b,expected=409)
    call('PATCH',{'board_id':b},board=a,item=first['id'],expected=422)
    call('POST',{'type':'link','title':'Too many tags','url':'https://example.com','tags':['x']*21},board=a,expected=422)
    ids=[int(x['id']) for x in call(board=a)['items']][::-1]
    call('POST',{'action':'reorder','type':'link','ids':ids},board=a)
    assert [int(x['id']) for x in call(board=a)['items']]==ids
    print('PASS: board creation and isolation, tag persistence, case-insensitive reuse, shared note/link tags across boards, newest-first recency, validation, and board-scoped ordering.')
    print('Temporary verification boards:',created)
finally:
    if created:
        cleanup = r"""$c=require 'config/database.php'; $address=$c['socket']?'unix_socket='.$c['socket']:'host='.$c['host'].';port='.$c['port']; $db=new PDO('mysql:'.$address.';dbname='.$c['database'],$c['username'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]); $db->beginTransaction(); foreach(json_decode($argv[1],true) as $id) { foreach(['items','board_tags','boards'] as $table) { $column=$table==='boards'?'id':'board_id'; $q=$db->prepare('DELETE FROM '.$table.' WHERE '.$column.'=?'); $q->execute([$id]); } } foreach(json_decode($argv[2],true) as $tag) { $q=$db->prepare('DELETE FROM global_tags WHERE name=?'); $q->execute([$tag]); } $db->commit();"""
        subprocess.run(['php', '-r', cleanup, json.dumps(created), json.dumps([tag_a,tag_b])], check=True)
        print('Temporary boards, cards, and tag history removed.')
