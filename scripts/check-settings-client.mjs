import assert from 'node:assert/strict'
import 'vue'
const base=process.env.WORK_SETTINGS_QA_URL
if(!base)throw Error('Run through scripts/check-settings.py (isolated test database).')
const originalFetch=globalThis.fetch
const stores={a:new Map([['work-theme','dark'],['work-hide-completed','true']]),b:new Map([['work-theme','light'],['work-ambient-volume','61']])}
let current='a'
globalThis.localStorage={getItem:key=>stores[current].get(key)??null,setItem:(key,value)=>stores[current].set(key,value)}
globalThis.window={addEventListener(){}}
globalThis.document={addEventListener(){}}
globalThis.fetch=(url,options)=>originalFetch(base+url,options)
const a=await import('../src/settings-storage.js?client=a')
await a.initializeSettings()
assert.equal(a.settingsStorage.getItem('work-theme'),'dark')
current='b'
const b=await import('../src/settings-storage.js?client=b')
await b.initializeSettings()
assert.equal(b.settingsStorage.getItem('work-theme'),'dark','database wins over stale browser theme')
assert.equal(b.settingsStorage.getItem('work-ambient-volume'),'61','missing preferences import independently')
current='a';a.settingsStorage.setItem('work-tools-order',JSON.stringify(['lorem','calculator']))
current='a';await a.flushSettings()
current='b';b.settingsStorage.setItem('work-tools-string-length','16');await b.flushSettings()
const settings=(await (await originalFetch(base+'/api/settings.php')).json()).settings
assert.equal(settings['work-tools-string-length'],'16')
assert.equal(settings['work-tools-order'],'["lorem","calculator"]','independent saves do not replace unrelated settings')
assert.equal(settings['work-hide-completed'],'true')
// Failed saves remain pending locally and survive a fresh client startup.
current='a'
globalThis.fetch=()=>Promise.reject(Error('Offline fixture'))
a.settingsStorage.setItem('work-tools-case-text','Offline draft');await a.flushSettings()
assert.ok(a.settingsSync.error)
assert.equal(JSON.parse(stores.a.get('work-settings-pending'))['work-tools-case-text'],'Offline draft')
globalThis.fetch=(url,options)=>originalFetch(base+url,options)
const reloaded=await import('../src/settings-storage.js?client=reloaded')
await reloaded.initializeSettings();await reloaded.flushSettings()
assert.equal(reloaded.settingsStorage.getItem('work-tools-case-text'),'Offline draft')
const restored=(await (await originalFetch(base+'/api/settings.php')).json()).settings
assert.equal(restored['work-tools-case-text'],'Offline draft')
// Ensure client and server agree on the entire key set.
const all=Object.fromEntries(a.settingKeys.map(key=>[key,'fixture']))
const response=await originalFetch(base+'/api/settings.php',{method:'PATCH',headers:{'Content-Type':'application/json'},body:JSON.stringify({settings:all})})
assert.equal(response.status,200,'all preference keys are accepted by the API')
console.log('PASS: preference import, database priority, independent clients, pending-save recovery, all keys')
process.exit(0)
