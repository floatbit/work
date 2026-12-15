"""Markdown checkbox checks using a disposable database, never personal_local_work."""
import base64,json,os,pathlib,shutil,socket,subprocess,tempfile,time,urllib.request,urllib.error,uuid
root=pathlib.Path(__file__).resolve().parent.parent
php='/Applications/MAMP/bin/php/php8.2.0/bin/php'
name='work_tasks_qa_'+uuid.uuid4().hex[:12]
env={**os.environ,'WORK_TASKS_QA_CONFIG':str(root/'config/database.php'),'WORK_TASKS_QA_DB':name}
connect=r'''$c=require getenv('WORK_TASKS_QA_CONFIG');$a=$c['socket']?'unix_socket='.$c['socket']:'host='.$c['host'].';port='.$c['port'];$db=new PDO('mysql:'.$a,$c['username'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$n=getenv('WORK_TASKS_QA_DB');if(!preg_match('/^work_tasks_qa_[a-f0-9]+$/',$n))exit(1);'''
server=None
with tempfile.TemporaryDirectory(prefix='work-tasks-qa-') as tmp:
 folder=pathlib.Path(tmp)
 try:
  (folder/'schema.sql').write_text('\n'.join((root/'database/schema.sql').read_text().splitlines()[2:]))
  subprocess.run([php,'-r',connect+'$db->exec("CREATE DATABASE `$n`");$db->exec("USE `$n`");$db->exec(file_get_contents($argv[1]));',str(folder/'schema.sql')],env=env,check=True)
  shutil.copytree(root/'api',folder/'api');(folder/'config').mkdir()
  (folder/'config/database.php').write_text("<?php $c=require getenv('WORK_TASKS_QA_CONFIG');$c['database']=getenv('WORK_TASKS_QA_DB');return $c;")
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
  text='- [ ] First\n- [x] Second\n\nKeep **formatting** and https://example.com'
  for kind in ['note','todo']:
   checklist=[{'text':'Existing checklist stays separate','done':True}] if kind=='todo' else []
   code,r=request('/api/index.php?board=1',{'type':kind,'title':'Markdown tasks','content':text,'checklist':checklist,'tags':['Keep']});assert code==201,r
   item=r['item'];path=f"/api/index.php?board=1&id={item['id']}"
   change={'action':'markdown-task','line':0,'checked':True,'expected_content':text}
   code,r=request(path,change);assert code==200,r
   changed=r['item'];assert changed['content']==text.replace('- [ ] First','- [x] First')
   assert changed['checklist']==checklist and changed['tags']==['Keep'] and changed['position']==item['position']
   assert request(path,change)[0]==409
   assert request(path,{'action':'markdown-task','line':4,'checked':False,'expected_content':changed['content']})[0]==422
   assert request(path,{'action':'markdown-task','line':-1,'checked':True,'expected_content':changed['content']})[0]==422
   assert request(path.replace('board=1','board=9999'),change)[0]==404
   code,r=request(path,{'action':'markdown-task','line':1,'checked':False,'expected_content':changed['content']});assert code==200
   latest=next(x for x in request('/api/index.php?board=1')[1]['items'] if x['id']==item['id'])
   assert latest['content'].startswith('- [x] First\n- [ ] Second') and latest['checklist']==checklist
  print('PASS: note/to-do checked states persist, source-only updates, checklist/tag/order preservation, stale-edit conflict and input/board validation')
 finally:
  if server:server.terminate();server.wait(timeout=5)
  subprocess.run([php,'-r',connect+'$db->exec("DROP DATABASE IF EXISTS `$n`");'],env=env,check=True)
