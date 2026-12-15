"""SSH command preset checks using a disposable database, never personal_local_work."""
import base64,json,os,pathlib,shutil,socket,subprocess,tempfile,time,urllib.request,urllib.error,uuid
root=pathlib.Path(__file__).resolve().parent.parent
php='/Applications/MAMP/bin/php/php8.2.0/bin/php'
name='work_ssh_qa_'+uuid.uuid4().hex[:12]
env={**os.environ,'WORK_SSH_QA_CONFIG':str(root/'config/database.php'),'WORK_SSH_QA_DB':name}
connect=r'''$c=require getenv('WORK_SSH_QA_CONFIG');$a=$c['socket']?'unix_socket='.$c['socket']:'host='.$c['host'].';port='.$c['port'];$db=new PDO('mysql:'.$a,$c['username'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$n=getenv('WORK_SSH_QA_DB');if(!preg_match('/^work_ssh_qa_[a-f0-9]+$/',$n))exit(1);'''
server=None
with tempfile.TemporaryDirectory(prefix='work-ssh-qa-') as tmp:
 folder=pathlib.Path(tmp)
 try:
  (folder/'schema.sql').write_text('\n'.join((root/'database/schema.sql').read_text().splitlines()[2:]))
  subprocess.run([php,'-r',connect+'$db->exec("CREATE DATABASE `$n`");$db->exec("USE `$n`");$db->exec(file_get_contents($argv[1]));',str(folder/'schema.sql')],env=env,check=True)
  shutil.copytree(root/'api',folder/'api');(folder/'config').mkdir()
  (folder/'config/database.php').write_text("<?php $c=require getenv('WORK_SSH_QA_CONFIG');$c['database']=getenv('WORK_SSH_QA_DB');return $c;")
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
  endpoint='/api/ssh-commands.php'
  commands=['ssh zoo@example.com','ssh alpha@192.0.2.10 -p 2222', 'ssh -i "~/.ssh/my key" deploy@example.com']
  saved=[]
  for command in commands:
   code,r=request(endpoint,{'command':command});assert code==201,r
   assert r['preset']['command']==command;saved.append(r['preset'])
  code,r=request(endpoint,{'command':'  '+commands[0]+'  '});assert code==201 and r['preset']['id']==saved[0]['id']
  code,r=request(endpoint);assert code==200 and len(r['presets'])==3 and r['presets'][0]['command']==commands[2]
  for command in ['', 'ssh one\nssh two', 'x'*4097,'ssh bad\x00host']:
   assert request(endpoint,{'command':command})[0]==422
  assert request(endpoint,{'command':commands[0]},headers={'Origin':'https://other.example'})[0]==403
  id=saved[0]['id'];assert request(endpoint+f'?id={id}',{},'DELETE')[0]==200
  assert all(p['id']!=id for p in request(endpoint)[1]['presets'])
  assert request(endpoint+f'?id={id}',{},'DELETE')[0]==200
  assert request(endpoint+'?id=0',{},'DELETE')[0]==422
  assert request('/api/settings.php',{'settings':{'work-tools-ssh-draft':commands[1]}},'PATCH')[0]==200
  assert request('/api/settings.php')[1]['settings']['work-tools-ssh-draft']==commands[1]
  print('PASS: command persistence, exact quoted text/options, duplicate prevention, sorting, deletion, input validation, origin checks and shared draft')
 finally:
  if server:server.terminate();server.wait(timeout=5)
  subprocess.run([php,'-r',connect+'$db->exec("DROP DATABASE IF EXISTS `$n`");'],env=env,check=True)
