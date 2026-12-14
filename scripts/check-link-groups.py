"""Link grouping checks using a disposable database, never personal_local_work."""
import base64,json,os,pathlib,shutil,socket,subprocess,tempfile,time,urllib.request,urllib.error,uuid
root=pathlib.Path(__file__).resolve().parent.parent
php='/Applications/MAMP/bin/php/php8.2.0/bin/php'
name='work_links_qa_'+uuid.uuid4().hex[:12]
env={**os.environ,'WORK_LINKS_QA_CONFIG':str(root/'config/database.php'),'WORK_LINKS_QA_DB':name}
connect=r'''$c=require getenv('WORK_LINKS_QA_CONFIG');$a=$c['socket']?'unix_socket='.$c['socket']:'host='.$c['host'].';port='.$c['port'];$db=new PDO('mysql:'.$a,$c['username'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$n=getenv('WORK_LINKS_QA_DB');if(!preg_match('/^work_links_qa_[a-f0-9]+$/',$n))exit(1);'''
server=None
with tempfile.TemporaryDirectory(prefix='work-links-qa-') as tmp:
 folder=pathlib.Path(tmp)
 try:
  (folder/'schema.sql').write_text('\n'.join((root/'database/schema.sql').read_text().splitlines()[2:]))
  subprocess.run([php,'-r',connect+'$db->exec("CREATE DATABASE `$n`");$db->exec("USE `$n`");$db->exec(file_get_contents($argv[1]));',str(folder/'schema.sql')],env=env,check=True)
  shutil.copytree(root/'api',folder/'api');(folder/'config').mkdir()
  (folder/'config/database.php').write_text("<?php $c=require getenv('WORK_LINKS_QA_CONFIG');$c['database']=getenv('WORK_LINKS_QA_DB');return $c;")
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
  def card(title,board=1,kind='link'):
   code,r=request(f'/api/index.php?board={board}',{'type':kind,'title':title,'url':'https://example.com','tags':['Shared'],'content':'Original details'})
   assert code==201,r
   return r['item']
  def act(item,action,**data):return request(f"/api/index.php?board={item['board_id']}&id={item['id']}",{'action':action,**data})
  a,b,c=card('Figma'),card('ClickUp'),card('Lorem')
  code,r=act(a,'link-group',target=b['id']);assert code==200,r
  key=r['group'];assert len([x for x in r['items'] if x['link_group']==key])==2
  assert act(a,'link-group-name',name='DBP')[0]==200
  assert act(c,'link-group',target=b['id'])[0]==200
  code,r=act(a,'link-group-collapse',collapsed=True);assert code==200 and all(x['link_group_collapsed']==1 for x in r['items'])
  assert all(x['link_group_name']=='DBP' and x['tags']==['Shared'] and x['content']=='Original details' for x in r['items'])
  assert act(a,'link-group-name',name='')[0]==422
  assert act(a,'link-group',target=a['id'])[0]==422
  note=card('Note',kind='note');assert act(a,'link-group',target=note['id'])[0]==404
  board=request('/api/index.php?resource=boards',{'name':'Other board'})[1]['board']
  other=card('Private link',board['id']);assert act(a,'link-group',target=other['id'])[0]==404
  code,r=request(f"/api/index.php?board=1&id={a['id']}",{},'DELETE');assert code==200
  assert act(a,'restore',token=r['token'])[0]==200
  code,r=act(c,'link-ungroup');assert code==200
  assert next(x for x in r['items'] if x['id']==c['id'])['link_group'] is None
  links=request('/api/index.php?board=1')[1]['items']
  assert all(x['link_group']==key for x in links if x['id'] in [a['id'],b['id']])
  command='  ssh deploy@example.com -p 2222  '
  code,r=request('/api/index.php?board=1',{'type':'link','link_kind':'snippet','title':'SSH','content':command,'link_group':key,'tags':['Shared']})
  assert code==201,r
  snippet=r['item'];assert snippet['link_kind']=='snippet' and snippet['url'] is None and snippet['content']==command and snippet['link_group']==key and snippet['link_group_name']=='DBP'
  code,r=request(f"/api/index.php?board=1&id={snippet['id']}",{'title':'SSH updated'},'PATCH');assert code==200 and r['item']['content']==command and r['item']['link_group']==key
  for content in ['', 'line one\nline two','x'*4097]:
   assert request('/api/index.php?board=1',{'type':'link','link_kind':'snippet','title':'Invalid','content':content})[0]==422
  assert request('/api/index.php?board=1',{'type':'link','link_kind':'unknown','title':'Invalid','content':'text'})[0]==422
  assert request('/api/index.php?board=1',{'type':'link','link_kind':'snippet','title':'Invalid group','content':'text','link_group':'missing-group'})[0]==409
  assert act(snippet,'link-ungroup')[0]==200
  code,r=request(f"/api/index.php?board=1&id={snippet['id']}",{},'DELETE');assert code==200
  code,r=act(snippet,'restore',token=r['token']);assert code==200 and r['item']['link_kind']=='snippet' and r['item']['content']==command
  assert act(snippet,'link-group',target=a['id'])[0]==200
  print('PASS: groups and snippets, create/join, direct group selection, rename, detach, exact whitespace, editing, validation, Trash restore and cross-board boundaries')
 finally:
  if server:server.terminate();server.wait(timeout=5)
  subprocess.run([php,'-r',connect+'$db->exec("DROP DATABASE IF EXISTS `$n`");'],env=env,check=True)
