import json,urllib.request,urllib.error,uuid,subprocess,base64
base='http://work.localhost/api/'
board=None
def call(path,method='GET',data=None,expected=200):
    r=urllib.request.Request(base+path,data=json.dumps(data).encode() if data is not None else None,headers={'Content-Type':'application/json'},method=method)
    try:
        with urllib.request.urlopen(r) as response:status,body=response.status,json.load(response)
    except urllib.error.HTTPError as response:status,body=response.code,json.load(response)
    assert status==expected,(status,body)
    return body
try:
    board=call('index.php?resource=boards','POST',{'name':'Ordering check '+uuid.uuid4().hex[:6]},201)['board']['id']
    path='index.php?board='+str(board)
    def create(kind):return call(path,'POST',{'type':kind,'title':'Ordering '+kind,'url':'https://example.com' if kind=='link' else None},201)['item']
    def ids(kind):return [int(x['id']) for x in call(path)['items'] if x['type']==kind]
    n1=create('note');n2=create('note');n3=create('note')
    assert ids('note')==[int(n3['id']),int(n2['id']),int(n1['id'])]
    updated=call(path+'&id='+str(n1['id']),'PATCH',{'content':'Updated note'})
    assert updated['order']==ids('note')==[int(n1['id']),int(n3['id']),int(n2['id'])]
    l1=create('link');l2=create('link')
    floated=call(path+'&id='+str(l2['id']),'POST',{'action':'float'})
    assert floated['order']==ids('link')==[int(l2['id']),int(l1['id'])]
    call('index.php?board=1&id='+str(l2['id']),'POST',{'action':'float'},404)
    call(path+'&id='+str(n1['id']),'POST',{'action':'float'},404)
    image=base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aD1sAAAAASUVORK5CYII=')
    boundary='Check'+uuid.uuid4().hex
    body=(f'--{boundary}\r\nContent-Disposition: form-data; name="image"; filename="check.png"\r\nContent-Type: image/png\r\n\r\n').encode()+image+f'\r\n--{boundary}--\r\n'.encode()
    req=urllib.request.Request(base+f"attachments.php?board={board}&item={n2['id']}",data=body,headers={'Content-Type':'multipart/form-data; boundary='+boundary},method='POST')
    with urllib.request.urlopen(req) as r:result=json.load(r)
    assert ids('note')[0]==int(n2['id']) and result['order']==ids('note')
    print('PASS: new notes first, updated notes first, clicked links first, image updates first, persistent order, and board isolation.')
finally:
    if board:
        code="""$c=require 'config/database.php';$a=$c['socket']?'unix_socket='.$c['socket']:'host='.$c['host'].';port='.$c['port'];$db=new PDO('mysql:'.$a.';dbname='.$c['database'],$c['username'],$c['password']);$db->beginTransaction();foreach(['items','boards'] as $t){$q=$db->prepare('DELETE FROM '.$t.' WHERE '.($t==='boards'?'id':'board_id').'=?');$q->execute([(int)$argv[1]]);}$db->commit();"""
        subprocess.run(['php','-r',code,str(board)],check=True)
        print('Temporary board, cards, and images removed.')
