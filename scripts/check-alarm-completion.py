"""Alarm completion checks using a disposable database, never personal_local_work."""
import base64,json,os,pathlib,shutil,socket,subprocess,tempfile,time,urllib.request,urllib.error,uuid
root=pathlib.Path(__file__).resolve().parent.parent
php='/Applications/MAMP/bin/php/php8.2.0/bin/php'
name='work_alarms_qa_'+uuid.uuid4().hex[:12]
env={**os.environ,'WORK_ALARMS_QA_CONFIG':str(root/'config/database.php'),'WORK_ALARMS_QA_DB':name}
connect=r'''$c=require getenv('WORK_ALARMS_QA_CONFIG');$a=$c['socket']?'unix_socket='.$c['socket']:'host='.$c['host'].';port='.$c['port'];$db=new PDO('mysql:'.$a,$c['username'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$n=getenv('WORK_ALARMS_QA_DB');if(!preg_match('/^work_alarms_qa_[a-f0-9]+$/',$n))exit(1);'''
server=None
with tempfile.TemporaryDirectory(prefix='work-alarms-qa-') as tmp:
 folder=pathlib.Path(tmp)
 try:
  (folder/'schema.sql').write_text('\n'.join((root/'database/schema.sql').read_text().splitlines()[2:]))
  subprocess.run([php,'-r',connect+'$db->exec("CREATE DATABASE `$n`");$db->exec("USE `$n`");$db->exec(file_get_contents($argv[1]));',str(folder/'schema.sql')],env=env,check=True)
  shutil.copytree(root/'api',folder/'api');(folder/'config').mkdir()
  (folder/'config/database.php').write_text("<?php $c=require getenv('WORK_ALARMS_QA_CONFIG');$c['database']=getenv('WORK_ALARMS_QA_DB');return $c;")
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
  def create(recurring):
   code,r=request('/api/times.php',{'kind':'alarm','hour':10,'minute':30,'period':'AM','recurring':recurring,'days':list(range(7)) if recurring else [],'timezone':'America/New_York','label':'Alarm lifecycle'})
   assert code==201,r
   return r['entry']
  def expire(item):
   subprocess.run([php,'-r',connect+'$db->exec("USE `$n`");$q=$db->prepare("UPDATE time_entries SET state=\'ringing\',due_ms=? WHERE id=?");$q->execute([(int)(microtime(true)*1000)-86400000,(int)$argv[1]]);',str(item['id'])],env=env,check=True)
  def change(item,action,**data):return request(f"/api/times.php?id={item['id']}",{'action':action,**data})
  one=create(False);expire(one)
  code,r=change(one,'stop');assert code==200 and r['entry']['state']=='done'
  assert next(e for e in request('/api/times.php')[1]['entries'] if e['id']==one['id'])['state']=='done'
  code,r=change(one,'toggle',enabled=True);assert code==200 and r['entry']['state']=='scheduled'
  assert r['entry']['due_ms']>request('/api/times.php')[1]['server_ms']
  recurring=create(True);expire(recurring)
  code,r=change(recurring,'stop');assert code==200 and r['entry']['state']=='scheduled'
  next_due=r['entry']['due_ms'];assert next_due>request('/api/times.php')[1]['server_ms']
  assert change(recurring,'stop')[1]['entry']['due_ms']==next_due
  print('PASS: one-time completion persists, re-enable schedules a future occurrence, recurring stop stays enabled and schedules the next alarm')
 finally:
  if server:server.terminate();server.wait(timeout=5)
  subprocess.run([php,'-r',connect+'$db->exec("DROP DATABASE IF EXISTS `$n`");'],env=env,check=True)
