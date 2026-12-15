import assert from 'node:assert/strict'
import {serverEntryCommand,serverEntryTitle} from '../src/server-access.js'
import {layoutToolSlots,migrateServerToolSlots,moveToolToSlot} from '../src/tools-utils.js'
const entry={ssh_command:'ssh test@192.0.2.1 -p 2222',app_name:'dbp',theme_name:'main'}
assert.equal(serverEntryCommand(entry,'ssh'),'ssh test@192.0.2.1 -p 2222')
assert.equal(serverEntryCommand(entry,'cd'),'cd ~/apps/dbp/public/wp-content/themes/main')
assert.ok(serverEntryCommand(entry).startsWith('ssh -t test@192.0.2.1 -p 2222 '))
assert.ok(serverEntryCommand(entry).includes('cd ~/apps/dbp/public/wp-content/themes/main && exec'))
assert.ok(!serverEntryCommand(entry).includes('\n'))
assert.equal(serverEntryTitle(entry),'dbp / main')
assert.equal(serverEntryCommand({...entry,app_name:'',theme_name:''}),entry.ssh_command)
assert.deepEqual(migrateServerToolSlots(['calculator','theme-path','ssh-commands',null]),['calculator','server-access',null,null])
const original=['calculator',null,'lorem','strings','server-access','ratio','eyedropper','dns']
for(const columns of [1,2,3,5]){
 const layout=layoutToolSlots(original,columns),cells=new Set()
 for(let i=0;i<layout.slots.length;i++)if(layout.slots[i]){
  const span=layout.slots[i]==='server-access'?Math.min(2,columns):1
  assert.ok(i%columns+span<=columns)
  for(let n=0;n<span;n++){assert.ok(!cells.has(i+n));cells.add(i+n)}
 }
 assert.equal(layout.slots.filter(Boolean).length,original.filter(Boolean).length)
 const moved=layoutToolSlots(moveToolToSlot(layout.slots,'server-access',0),columns)
 assert.equal(moved.slots[0],'server-access')
}
console.log('PASS: three copy modes, interactive remote directory command, legacy layout conversion and non-overlapping two-column responsive placement')
// Exercise local-shell and remote-shell parsing without contacting any server.
const {mkdtempSync,writeFileSync,readFileSync,rmSync}=await import('node:fs')
const {tmpdir,homedir}=await import('node:os')
const {join}=await import('node:path')
const {spawnSync}=await import('node:child_process')
const folder=mkdtempSync(join(tmpdir(),'work-ssh-copy-'))
try{
 const capture=join(folder,'args')
 writeFileSync(join(folder,'ssh'),'#!/bin/sh\nprintf "%s\\0" "$@" > "$WORK_SSH_CAPTURE"\n',{mode:0o755})
 for(const app of ['dbp',"app with 'quotes'",'literal$(whoami)']){
  const sample={...entry,app_name:app,theme_name:'main theme'}
  const local=spawnSync('/bin/sh',['-c',serverEntryCommand(sample)],{env:{...process.env,PATH:folder+':'+process.env.PATH,WORK_SSH_CAPTURE:capture},encoding:'utf8'})
  assert.equal(local.status,0,local.stderr)
  const args=readFileSync(capture,'utf8').split('\0').slice(0,-1)
  assert.equal(args[0],'-t');assert.equal(args[1],'test@192.0.2.1')
  const script=args.at(-1)
  const remote=spawnSync('/bin/sh',['-c','cd() { printf "%s\\0" "$@"; }; work_test_exec() { printf "%s\\0" "$@"; }; '+script.replace(' && exec ',' && work_test_exec ')],{encoding:'utf8'})
  assert.equal(remote.status,0,remote.stderr)
  const remoteArgs=remote.stdout.split('\0').slice(0,-1)
  assert.equal(remoteArgs[0],join(homedir(),'apps',app,'public/wp-content/themes/main theme'))
  assert.equal(remoteArgs.at(-1),'-i')
 }
}finally{rmSync(folder,{recursive:true,force:true})}
console.log('PASS: local shell preserves the remote command and directory quoting; remote shell receives cd followed by an interactive shell')
