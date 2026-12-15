"""Combined server entry checks using a disposable database, never personal_local_work."""
import base64,json,os,pathlib,shutil,socket,subprocess,tempfile,time,urllib.request,urllib.error,uuid
root=pathlib.Path(__file__).resolve().parent.parent
php='/Applications/MAMP/bin/php/php8.2.0/bin/php'
name='work_access_qa_'+uuid.uuid4().hex[:12]
env={**os.environ,'WORK_ACCESS_QA_CONFIG':str(root/'config/database.php'),'WORK_ACCESS_QA_DB':name}
connect=r'''$c=require getenv('WORK_ACCESS_QA_CONFIG');$a=$c['socket']?'unix_socket='.$c['socket']:'host='.$c['host'].';port='.$c['port'];$db=new PDO('mysql:'.$a,$c['username'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$n=getenv('WORK_ACCESS_QA_DB');if(!preg_match('/^work_access_qa_[a-f0-9]+$/',$n))exit(1);'''
server=None
with tempfile.TemporaryDirectory(prefix='work-access-qa-') as tmp:
 folder=pathlib.Path(tmp)
 try:
  (folder/'schema.sql').write_text('\n'.join((root/'database/schema.sql').read_text().splitlines()[2:]))
  subprocess.run([php,'-r',connect+'$db->exec("CREATE DATABASE `$n`");$db->exec("USE `$n`");$db->exec(file_get_contents($argv[1]));',str(folder/'schema.sql')],env=env,check=True)
  shutil.copytree(root/'api',folder/'api');(folder/'config').mkdir()
  (folder/'config/database.php').write_text("<?php $c=require getenv('WORK_ACCESS_QA_CONFIG');$c['database']=getenv('WORK_ACCESS_QA_DB');return $c;")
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
  assert request('/api/theme-paths.php',{'app_name':'old-app','theme_name':'old-theme'})[0]==201
  assert request('/api/ssh-commands.php',{'command':'ssh legacy@example.com'})[0]==201
  shutil.copytree(root/'database',folder/'database')
  def migrate():subprocess.run([php,str(folder/'database/migrate.php')],env=env,check=True,stdout=subprocess.DEVNULL)
  migrate()
  endpoint='/api/server-access.php'
  code,r=request(endpoint);assert code==200 and len(r['presets'])==2,r
  theme=next(p for p in r['presets'] if p['app_name']);ssh=next(p for p in r['presets'] if p['ssh_command'])
  code,r=request(endpoint,{'ssh_command':'','app_name':'old-app','theme_name':'old-theme'});assert code==201 and r['preset']['id']==theme['id']
  combined={'ssh_command':'ssh deploy@192.0.2.1 -p 2222','app_name':'old-app','theme_name':'old-theme'}
  code,r=request(endpoint+f"?id={theme['id']}",combined,'PATCH');assert code==200 and r['preset']['ssh_command']==combined['ssh_command']
  code,r=request(endpoint,combined);assert code==201 and r['preset']['id']==theme['id']
  code,r=request(endpoint,{'ssh_command':'ssh other@example.com','app_name':'dietrich','theme_name':''});assert code==201 and r['preset']['theme_name']=='dietrich'
  assert request(endpoint,{'ssh_command':'','app_name':'','theme_name':''})[0]==422
  assert request(endpoint,{'ssh_command':'ssh x\nssh y'})[0]==422
  assert request(endpoint,{'ssh_command':'ssh x','app_name':'../bad'})[0]==422
  assert request(endpoint,{'ssh_command':'ssh x','app_name':'','theme_name':'theme'})[0]==422
  assert request(endpoint,combined,headers={'Origin':'https://other.example'})[0]==403
  assert request(endpoint+f"?id={ssh['id']}",{},'DELETE')[0]==200
  migrate();assert all(p['id']!=ssh['id'] for p in request(endpoint)[1]['presets'])
  draft='{"ssh":"ssh user@server","app":"example","theme":""}'
  assert request('/api/settings.php',{'settings':{'work-tools-server-access-draft':draft}},'PATCH')[0]==200
  assert request('/api/settings.php')[1]['settings']['work-tools-server-access-draft']==draft
  print('PASS: legacy presets preserved, one-time import, pairing/editing, duplicate prevention, defaults, deletion without re-import, validation and shared draft')
 finally:
  if server:server.terminate();server.wait(timeout=5)
  subprocess.run([php,'-r',connect+'$db->exec("DROP DATABASE IF EXISTS `$n`");'],env=env,check=True)
