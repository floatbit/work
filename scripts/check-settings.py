"""Integration checks in a disposable MySQL database; leaves personal_local_work untouched."""
import base64, json, os, pathlib, shutil, socket, subprocess, tempfile, time, urllib.request, urllib.error, uuid
root=pathlib.Path(__file__).resolve().parent.parent
php='/Applications/MAMP/bin/php/php8.2.0/bin/php'
name='work_settings_qa_'+uuid.uuid4().hex[:12]
env={**os.environ,'WORK_SETTINGS_QA_CONFIG':str(root/'config/database.php'),'WORK_SETTINGS_QA_DB':name}
setup=r'''$c=require getenv('WORK_SETTINGS_QA_CONFIG');$a=$c['socket']?'unix_socket='.$c['socket']:'host='.$c['host'].';port='.$c['port'];$db=new PDO('mysql:'.$a,$c['username'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$name=getenv('WORK_SETTINGS_QA_DB');if(!preg_match('/^work_settings_qa_[a-f0-9]+$/',$name))exit(1);if($argv[1]==='drop'){$db->exec("DROP DATABASE `$name`");}else{$db->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4");$db->exec("USE `$name`");$db->exec(file_get_contents($argv[2]));}'''
server=None
subprocess.run([php,'-r',setup,'create',str(root/'database/settings-schema.sql')],env=env,check=True)
try:
 with tempfile.TemporaryDirectory(prefix='work-settings-qa-') as folder:
  folder=pathlib.Path(folder);(folder/'api').mkdir();(folder/'config').mkdir()
  shutil.copy(root/'api/settings.php',folder/'api/settings.php')
  (folder/'config/database.php').write_text("<?php $c=require getenv('WORK_SETTINGS_QA_CONFIG');$c['database']=getenv('WORK_SETTINGS_QA_DB');return $c;")
  with socket.socket() as sock:sock.bind(('127.0.0.1',0));port=sock.getsockname()[1]
  base=f'http://127.0.0.1:{port}'
  log=open(folder/'server.log','w')
  server=subprocess.Popen([php,'-S',f'127.0.0.1:{port}','-t',str(folder)],env=env,stdout=log,stderr=log)
  def request(method='GET',body=None,path='/api/settings.php',headers=None):
   data=None if body is None else json.dumps(body).encode()
   req=urllib.request.Request(base+path,data=data,method=method,headers={'Content-Type':'application/json',**(headers or {})})
   try:
    with urllib.request.urlopen(req,timeout=5) as response:return response.status,response.read()
   except urllib.error.HTTPError as response:return response.code,response.read()
  for attempt in range(50):
   try:request();break
   except urllib.error.URLError:time.sleep(.1)
  subprocess.run(['node',str(root/'scripts/check-settings-client.mjs')],env={**env,'WORK_SETTINGS_QA_URL':base},check=True)
  assert request('PATCH',{'settings':{'unknown':'bad'}})[0]==422
  assert request('PATCH',{'settings':{'work-theme':None}})[0]==422
  assert request('PATCH',{'settings':{'work-theme':'x'*262145}})[0]==422
  assert request('PATCH',{'settings':{'work-theme':'light'}},headers={'Origin':'https://other.example'})[0]==403
  assert request('DELETE')[0]==405
  assert request(path='/api/settings.php?resource=eyedropper')==(200,b'{"exists":false}')
  image=base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=')
  def upload(filename,import_only=False,payload=image):
   boundary='work-settings-fixture'
   parts=[f'--{boundary}\r\nContent-Disposition: form-data; name="image"; filename="{filename}"\r\nContent-Type: image/png\r\n\r\n'.encode()+payload+b'\r\n']
   if import_only:parts.append(f'--{boundary}\r\nContent-Disposition: form-data; name="import"\r\n\r\n1\r\n'.encode())
   data=b''.join(parts)+f'--{boundary}--\r\n'.encode()
   req=urllib.request.Request(base+'/api/settings.php?resource=eyedropper',data=data,headers={'Content-Type':f'multipart/form-data; boundary={boundary}'})
   try:
    with urllib.request.urlopen(req) as response:return response.status
   except urllib.error.HTTPError as response:return response.code
  assert upload('first.png',True)==200
  assert upload('stale.png',True)==200
  with urllib.request.urlopen(base+'/api/settings.php?resource=eyedropper') as response:
   assert response.read()==image and response.headers['X-Image-Name']=='first.png'
  assert upload('new.png')==200
  with urllib.request.urlopen(base+'/api/settings.php?resource=eyedropper') as response:assert response.headers['X-Image-Name']=='new.png'
  assert upload('invalid.png',payload=b'not an image')==422
  print('PASS: API validation, same-origin writes, image import priority and replacement')
finally:
 if server:server.terminate();server.wait(timeout=5)
 subprocess.run([php,'-r',setup,'drop'],env=env,check=True)
