"""Theme path preset checks using a disposable database, never personal_local_work."""
import base64,json,os,pathlib,shutil,socket,subprocess,tempfile,time,urllib.request,urllib.error,uuid
root=pathlib.Path(__file__).resolve().parent.parent
php='/Applications/MAMP/bin/php/php8.2.0/bin/php'
name='work_paths_qa_'+uuid.uuid4().hex[:12]
env={**os.environ,'WORK_PATHS_QA_CONFIG':str(root/'config/database.php'),'WORK_PATHS_QA_DB':name}
connect=r'''$c=require getenv('WORK_PATHS_QA_CONFIG');$a=$c['socket']?'unix_socket='.$c['socket']:'host='.$c['host'].';port='.$c['port'];$db=new PDO('mysql:'.$a,$c['username'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$n=getenv('WORK_PATHS_QA_DB');if(!preg_match('/^work_paths_qa_[a-f0-9]+$/',$n))exit(1);'''
server=None
with tempfile.TemporaryDirectory(prefix='work-paths-qa-') as tmp:
 folder=pathlib.Path(tmp)
 try:
  (folder/'schema.sql').write_text('\n'.join((root/'database/schema.sql').read_text().splitlines()[2:]))
  subprocess.run([php,'-r',connect+'$db->exec("CREATE DATABASE `$n`");$db->exec("USE `$n`");$db->exec(file_get_contents($argv[1]));',str(folder/'schema.sql')],env=env,check=True)
  shutil.copytree(root/'api',folder/'api');(folder/'config').mkdir()
  (folder/'config/database.php').write_text("<?php $c=require getenv('WORK_PATHS_QA_CONFIG');$c['database']=getenv('WORK_PATHS_QA_DB');return $c;")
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
  endpoint='/api/theme-paths.php'
  saved=[]
  for app,theme in [('zoo','main'),('aap','second'),('aap','first')]:
   code,r=request(endpoint,{'app_name':app,'theme_name':theme});assert code==201,r
   saved.append(r['preset'])
  code,r=request(endpoint,{'app_name':'aap','theme_name':'first'});assert code==201 and r['preset']['id']==saved[-1]['id']
  code,r=request(endpoint);assert code==200 and [(p['app_name'],p['theme_name']) for p in r['presets']]==[('aap','first'),('aap','second'),('zoo','main')]
  for name in ['', '..','a/b','a\\b','bad\nname']:
   assert request(endpoint,{'app_name':name,'theme_name':'theme'})[0]==422,name
  assert request(endpoint,{'app_name':'valid','theme_name':'theme'},headers={'Origin':'https://other.example'})[0]==403
  id=saved[1]['id'];assert request(endpoint+f'?id={id}',{},'DELETE')[0]==200
  assert len(request(endpoint)[1]['presets'])==2
  assert request(endpoint+f'?id={id}',{},'DELETE')[0]==200
  assert request(endpoint+'?id=-1',{},'DELETE')[0]==422
  code,r=request(endpoint,{'app_name':'dietrich','theme_name':''});assert code==201 and r['preset']['theme_name']=='dietrich'
  # Separate draft settings remain shared through the existing preference API.
  draft='{"app":"aap","theme":"first"}'
  assert request('/api/settings.php',{'settings':{'work-tools-theme-path-draft':draft}},'PATCH')[0]==200
  assert request('/api/settings.php')[1]['settings']['work-tools-theme-path-draft']==draft
  print('PASS: database presets, duplicate prevention, A–Z order, delete/reload, folder validation, origin checks and shared draft settings')
 finally:
  if server:server.terminate();server.wait(timeout=5)
  subprocess.run([php,'-r',connect+'$db->exec("DROP DATABASE IF EXISTS `$n`");'],env=env,check=True)
