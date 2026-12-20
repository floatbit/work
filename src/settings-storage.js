import { reactive } from 'vue'
export const settingKeys = [
  'work-expanded-notes','work-show-archived','work-theme','work-board','work-hide-completed','work-column-widths','work-undo-cards','work-show-stocks',
  'work-scratchpad-expanded','work-weather-expanded','work-ambient-sound','work-ambient-volume','work-ambient-expanded','work-ambient-playing',
  'work-tools-layout','work-tools-order','work-tools-last','work-tools-tab','work-calculator-history','work-tools-string-length','work-tools-lorem-size',
  'work-tools-server-access-draft','work-tools-ssh-draft','work-tools-theme-path-draft','work-tools-case-text','work-tools-ratio','work-tools-ratio-history','work-tools-color-limit','work-tools-colors',
  ...['propagation','records'].flatMap(mode=>['domain','type','empty','result'].map(field=>`work-tools-dns-${mode}-${field}`))
]
const allowed = new Set(settingKeys), values = new Map(), pending = new Map()
const pendingKey = 'work-settings-pending'
export const settingsSync = reactive({ saving:false, error:'' })
let timer, sending = null, ready = false
function localRead(key) { try { return localStorage.getItem(key) } catch { return null } }
function localWrite(key,value) { try { localStorage.setItem(key,value) } catch {} }
function persistPending() { localWrite(pendingKey,JSON.stringify(Object.fromEntries(pending))) }
async function request(method, settings) {
  const body = settings ? JSON.stringify({settings}) : undefined
  const response = await fetch('/api/settings.php', {
    method, headers:{'Content-Type':'application/json'}, body,
    signal:AbortSignal.timeout(10000), keepalive:!!body && new TextEncoder().encode(body).length<60000
  })
  const result = await response.json()
  if (!response.ok) throw Error(result.error || 'Could not save shared settings.')
  return result.settings
}
export async function initializeSettings() {
  const local = Object.fromEntries(settingKeys.flatMap(key=>{const value=localRead(key);return value===null?[]:[[key,value]]}))
  // INSERT IGNORE imports old preferences without replacing settings saved by another client.
  const shared = await request('POST',local)
  let unsaved={};try { unsaved=JSON.parse(localRead(pendingKey)||'{}') } catch {}
  for (const [key,value] of Object.entries(unsaved||{})) if (allowed.has(key)&&typeof value==='string') pending.set(key,value)
  for (const key of settingKeys) {
    const value = pending.has(key) ? pending.get(key) : shared[key]
    if (typeof value==='string') { values.set(key,value);localWrite(key,value) }
  }
  ready=true
  if (pending.size) void flushSettings()
}
export const settingsStorage = {
  getItem(key) { return values.get(key) ?? null },
  setItem(key, value) {
    if (!allowed.has(key)) throw Error('Unknown shared preference.')
    value=String(value)
    if(values.get(key)===value)return
    values.set(key,value);localWrite(key,value);pending.set(key,value);persistPending()
    clearTimeout(timer);timer=setTimeout(()=>void flushSettings(),300)
  }
}
export async function flushSettings() {
  clearTimeout(timer)
  if (!ready||!pending.size) return
  if(sending) { await sending; if(pending.size&&!settingsSync.error)return flushSettings();return }
  const batch=Object.fromEntries(pending)
  settingsSync.saving=true
  sending=(async()=>{
    try {
      await request('PATCH',batch)
      for(const [key,value] of Object.entries(batch))if(pending.get(key)===value)pending.delete(key)
      persistPending();settingsSync.error=''
    } catch(e) { settingsSync.error='Settings haven’t synced to the database. Your changes are kept here and will retry.' }
    finally { settingsSync.saving=false }
  })()
  await sending;sending=null
  if(pending.size)timer=setTimeout(()=>void flushSettings(),settingsSync.error?5000:300)
}
if(typeof window!=='undefined') {
  window.addEventListener('pagehide',()=>void flushSettings())
  window.addEventListener('online',()=>void flushSettings())
  document.addEventListener('visibilitychange',()=>{if(document.visibilityState==='hidden')void flushSettings()})
}
