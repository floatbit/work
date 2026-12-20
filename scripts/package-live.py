from pathlib import Path
from zipfile import ZipFile, ZIP_DEFLATED
import os, sys
os.umask(0o077)
root=Path(__file__).resolve().parents[1]
os.chdir(root)
update = '--update' in sys.argv
out = (Path(os.getenv('WORK_RELEASE_DIR', str(Path.home()/'Downloads'))) if update else Path(os.environ['WORK_RELEASE_DIR'])).resolve()
archive = out / ('work-update.zip' if update else 'work.zip')
print(archive)
assert not out.is_relative_to(root)
with ZipFile(archive,'w',ZIP_DEFLATED) as z:
    z.write('scripts/live-auth.php','private/auth.php')
    if not update: z.write(out/'password.hash','private/password.hash')
    z.write('.user.ini','public/.user.ini')
    for p in Path('dist').rglob('*'):
        if p.is_file(): z.write(p,'public/'+str(p))
    for p in [Path('index.php'),*Path('api').glob('*.php')]:
        api=p.parent.name=='api'
        prefix='../..' if api else '..'
        guard=f"require_once __DIR__.'/{prefix}/private/auth.php';\nrequireWorkLogin({str(api).lower()});"
        source=p.read_text()
        source='\n'.join(line for line in source.split('\n') if '/config/auth.local.php' not in line)
        assert source.startswith('<?php')
        z.writestr('public/'+str(p),'<?php\n'+guard+source[5:])
    z.writestr('public/config/database.php',"""<?php
return require dirname(__DIR__,2).'/private/database.php';
""")
    if not update: z.writestr('private/database.php',"""<?php
return [
    'host' => '127.0.0.1',
    'port' => '3306',
    'database' => 'YOUR_DATABASE_NAME',
    'username' => 'YOUR_DATABASE_USER',
    'password' => 'YOUR_DATABASE_PASSWORD',
    'socket' => '',
];
""")
