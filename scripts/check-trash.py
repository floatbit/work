"""Trash lifecycle checks using a disposable database, never personal_local_work."""
import base64,json,os,pathlib,shutil,socket,subprocess,tempfile,time,urllib.request,urllib.error,uuid
root=pathlib.Path(__file__).resolve().parent.parent
php='/Applications/MAMP/bin/php/php8.2.0/bin/php'
name='work_trash_qa_'+uuid.uuid4().hex[:12]
env={**os.environ,'WORK_TRASH_QA_CONFIG':str(root/'config/database.php'),'WORK_TRASH_QA_DB':name}
connect=r'''$c=require getenv('WORK_TRASH_QA_CONFIG');$a=$c['socket']?'unix_socket='.$c['socket']:'host='.$c['host'].';port='.$c['port'];$db=new PDO('mysql:'.$a,$c['username'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$n=getenv('WORK_TRASH_QA_DB');if(!preg_match('/^work_trash_qa_[a-f0-9]+$/',$n))exit(1);'''
server=None
with tempfile.TemporaryDirectory(prefix='work-trash-qa-') as tmp:
 folder=pathlib.Path(tmp)
 try:
  (folder/'schema.sql').write_text('\n'.join((root/'database/schema.sql').read_text().splitlines()[2:]))
  subprocess.run([php,'-r',connect+'$db->exec("CREATE DATABASE `$n`");$db->exec("USE `$n`");$db->exec(file_get_contents($argv[1]));',str(folder/'schema.sql')],env=env,check=True)
  shutil.copytree(root/'api',folder/'api');(folder/'config').mkdir()
  (folder/'config/database.php').write_text("<?php $c=require getenv('WORK_TRASH_QA_CONFIG');$c['database']=getenv('WORK_TRASH_QA_DB');return $c;")
  with socket.socket() as sock:sock.bind(('127.0.0.1',0));port=sock.getsockname()[1]
  base=f'http://127.0.0.1:{port}';log=open(folder/'server.log','w')
  server=subprocess.Popen([php,'-S',f'127.0.0.1:{port}','-t',str(folder)],env=env,stdout=log,stderr=log)
  def request(path,data=None,method=None,headers=None):
   req=urllib.request.Request(base+path,data=None if data is None else json.dumps(data).encode(),headers={'Content-Type':'application/json',**(headers or {})},method=method or ('POST' if data is not None else 'GET'))
   try:
    with urllib.request.urlopen(req,timeout=5) as r:return r.status,json.load(r)
   except urllib.error.HTTPError as r:return r.code,json.load(r)
  for _ in range(50):
   try:request('/api/index.php?resource=boards');break
   except urllib.error.URLError:time.sleep(.1)
  def card(title,board=1,kind='todo'):
   code,result=request(f'/api/index.php?board={board}',{'type':kind,'title':title,'content':'Keep all the details','tags':['Shared'],'checklist':[{'text':'A completed step','done':True}]})
   assert code==201,result
   return result['item']
  def path(item,trash=False):return f"/api/index.php?board={item['board_id']}&id={item['id']}"+('&resource=trash' if trash else '')
  def delete(item):
   code,result=request(path(item),{},'DELETE');assert code==200,result;return result['token']
  def age(item,days):
   subprocess.run([php,'-r',connect+'$db->exec("USE `$n`");$q=$db->prepare("UPDATE items SET deleted_at=NOW()-INTERVAL ? DAY WHERE id=?");$q->execute([(int)$argv[1],(int)$argv[2]]);',str(days),str(item['id'])],env=env,check=True)
  todo=card('Recover a three-week-old to-do');token=delete(todo);age(todo,21)
  board=request('/api/index.php?resource=boards',{'name':'Second board'})[1]['board']
  note=card('Archived note with image',board['id'],'note')
  assert request(path(note),{'action':'archive','archived':True})[0]==200
  png=base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=')
  boundary='trash-fixture';body=f'--{boundary}\r\nContent-Disposition: form-data; name="image"; filename="fixture.png"\r\nContent-Type: image/png\r\n\r\n'.encode()+png+f'\r\n--{boundary}--\r\n'.encode()
  with urllib.request.urlopen(urllib.request.Request(base+f"/api/attachments.php?board={board['id']}&item={note['id']}",data=body,headers={'Content-Type':f'multipart/form-data; boundary={boundary}'})) as response:image=json.load(response)['attachment']
  delete(note);age(note,29)
  expired=card('Expired item');delete(expired);age(expired,31)
  code,listing=request('/api/index.php?resource=trash');assert code==200 and len(listing['items'])==2
  assert all('undo_token' not in item for item in listing['items'])
  assert {item['board_name'] for item in listing['items']}=={'My board','Second board'}
  assert len(request('/api/index.php?resource=trash&board=1')[1]['items'])==1
  assert request(path(expired,True),{'action':'restore'})[0]==404
  assert request(path(todo),{'action':'restore','token':'wrong'})[0]==404
  code,recovered=request(path(todo),{'action':'restore','token':token});assert code==200
  assert recovered['item']['tags']==['Shared'] and recovered['item']['checklist'][0]['done']
  assert request(path(todo,True),{'action':'restore'})[0]==404
  wrong_board=f"/api/index.php?resource=trash&board=1&id={note['id']}"
  assert request(wrong_board,{'action':'restore'})[0]==404
  code,recovered=request(path(note,True),{'action':'restore'});assert code==200
  assert int(recovered['item']['archived'])==1 and recovered['item']['content']=='Keep all the details'
  assert len(recovered['item']['attachments'])==1 and recovered['item']['tags']==['Shared']
  with urllib.request.urlopen(base+f"/api/attachments.php?board={board['id']}&item={note['id']}&id={image['id']}") as response:assert response.read()==png
  assert request('/api/index.php?resource=trash')[1]['items']==[]
  assert request('/api/index.php?resource=trash&board=-1')[0]==422
  assert request(path(todo,True),{'action':'restore'},headers={'Origin':'https://other.example'})[0]==403
  print('PASS: 30-day retention, expiry, cross-board listing, Undo/Trash restore, duplicate restore, tags/checklists/images, archive state and origin validation')
 finally:
  if server:server.terminate();server.wait(timeout=5)
  subprocess.run([php,'-r',connect+'$db->exec("DROP DATABASE IF EXISTS `$n`");'],env=env,check=True)
