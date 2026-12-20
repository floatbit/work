<script setup>
import CardActionMenu from './CardActionMenu.vue'
import { alarmDateLabel, alarmDaysLabel } from './time-labels.js'
import { ref, computed, watch, onMounted, onUnmounted, nextTick } from 'vue'
import { PhTimer, PhAlarm, PhPlus, PhTrash, PhX, PhStop, PhArrowCounterClockwise, PhPencilSimple } from '@phosphor-icons/vue'
const entries = ref([]), now = ref(Date.now()), busy = ref(false), error = ref(''), form = ref(null), soundReady = ref(false), editingId = ref(null), editingTimezone = ref(null)
const timer = ref({ label: '', hours: '', minutes: '' })
const alarm = ref({ label: '', hour: '', minute: '', period: 'AM', recurring: false, days: [1,2,3,4,5] })
const weekdays = ['Sun','Mon','Tue','Wed','Thu','Fri','Sat']
const dayGroups = [{ label: 'Weekdays', days: [1,2,3,4,5] }, { label: 'Weekends', days: [6,0] }]
function toggleDayGroup(days, checked) {
  const selected = new Set(alarm.value.days)
  for (const day of days) checked ? selected.add(day) : selected.delete(day)
  alarm.value.days = [...selected].sort((a,b) => a-b)
}
const timezone = Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC'
let context, pulseInterval, tickInterval, pollInterval, offset = 0, revision = 0, polling = false, disposed = false
const oscillators = new Set()
const isRinging = entry => entry.state === 'ringing' || (entry.state === 'scheduled' && entry.due_ms <= now.value)
const ringing = computed(() => entries.value.filter(isRinging))
const timers = computed(() => entries.value.filter(e => e.kind === 'timer').sort((a,b) => Number(a.duration_ms) - Number(b.duration_ms) || a.id - b.id))
const alarms = computed(() => entries.value.filter(e => e.kind === 'alarm').sort((a,b) => (Number(a.hour24) * 60 + Number(a.minute)) - (Number(b.hour24) * 60 + Number(b.minute)) || a.id - b.id))
function remaining(entry) {
  const reset = ['done','disabled'].includes(entry.state)
  const seconds = reset ? Math.max(0, Math.round(Number(entry.duration_ms || 0) / 1000)) : Math.max(0, Math.ceil((entry.due_ms - now.value) / 1000))
  const hours = Math.floor(seconds / 3600), minutes = Math.floor(seconds / 60) % 60
  return [hours,minutes,seconds%60].map(x => String(x).padStart(2,'0')).join(':')
}
function alarmTime(entry) { return `${Number(entry.hour24)%12 || 12}:${String(entry.minute).padStart(2,'0')} ${Number(entry.hour24)<12?'AM':'PM'}` }
function dateTime(ms, zone) { return alarmDateLabel(ms, now.value, zone) }
function happensToday(entry) {
  if (!['scheduled','ringing'].includes(entry.state)) return false
  const next = isRinging(entry) ? entry.next_occurrence_ms : entry.due_ms
  return !!next && dateTime(next, entry.timezone).startsWith('Today, ')
}
function alarmEnabled(entry){return ['scheduled','ringing'].includes(entry.state)}
function nextText(entry) {
  if (entry.state === 'disabled') return 'Off'
  if (entry.state === 'done') return 'Completed'
  const next = isRinging(entry) ? entry.next_occurrence_ms : entry.due_ms
  return next ? `Next: ${dateTime(next, entry.timezone)}` : 'Ringing now'
}
function alarmSummary(entry) {
  const schedule=entry.recurring?alarmDaysLabel(entry.days):'One time'
  if(entry.state==='disabled')return `${schedule} · Off`
  if(entry.state==='done')return `${schedule} · Completed`
  const next=isRinging(entry)?entry.next_occurrence_ms:entry.due_ms
  if(!next)return schedule
  const day=dateTime(next,entry.timezone).startsWith('Today, ')?'Today':new Intl.DateTimeFormat('en-US',{timeZone:entry.timezone,month:'short',day:'numeric'}).format(Number(next))
  return `${schedule} · ${day}`
}
async function request(method = 'GET', data, id) {
  const response = await fetch(`/api/times.php${id ? '?id='+id : ''}`, { method, headers:{'Content-Type':'application/json'}, ...(data ? { body:JSON.stringify(data) } : {}) })
  const result = await response.json()
  if (!response.ok) throw new Error(result.error || 'Could not save timer or alarm.')
  return result
}
async function load() {
  if (busy.value || polling) return
  const version = revision; polling = true
  try {
    const result = await request()
    if (version === revision && !disposed) { entries.value = result.entries; offset = result.server_ms - Date.now(); now.value = Date.now()+offset }
  } catch (e) { if (!disposed) error.value = e.message } finally { polling = false }
}
async function enableSound() {
  try {
    context ||= new (window.AudioContext || window.webkitAudioContext)()
    context.onstatechange = () => { soundReady.value = context.state === 'running' }
    await context.resume(); soundReady.value = context.state === 'running'
    if (ringing.value.length) startSound()
  } catch { error.value = 'Audio is unavailable in this browser. Keep this page open to see alerts.' }
}
function note(frequency, start, length, type='sine', volume=.16) {
  if (!context || context.state !== 'running') return
  const oscillator = context.createOscillator(), gain = context.createGain()
  oscillator.type = type; oscillator.frequency.value = frequency
  gain.gain.setValueAtTime(0, start); gain.gain.linearRampToValueAtTime(volume,start+.015); gain.gain.setValueAtTime(volume,start+length-.04); gain.gain.linearRampToValueAtTime(0,start+length)
  oscillator.connect(gain);gain.connect(context.destination);oscillators.add(oscillator)
  oscillator.onended = () => { oscillators.delete(oscillator); oscillator.disconnect();gain.disconnect() }
  oscillator.start(start);oscillator.stop(start+length)
}
function pattern(kind) {
  if (!context || context.state !== 'running') return
  const t=context.currentTime+.02
  if (kind === 'timer') { note(880,t,.17,'square',.06);note(880,t+.27,.17,'square',.06) }
  else { note(523.25,t,.24);note(659.25,t+.25,.24);note(783.99,t+.5,.35) }
}
function silence() { clearInterval(pulseInterval);pulseInterval=null;for(const node of oscillators) { try { node.stop() } catch {} } oscillators.clear() }
function startSound() {
  if (pulseInterval || !soundReady.value || !ringing.value.length) return
  const play = () => { const kinds=new Set(ringing.value.map(e=>e.kind));for (const kind of kinds) pattern(kind) }
  play();pulseInterval=setInterval(play,1400)
}
watch(() => ringing.value.map(e=>e.id).join(','), () => { silence(); startSound() })
async function open(kind, entry=null) {
  editingId.value=entry?.id||null;editingTimezone.value=entry?.timezone||timezone
  if(kind==='timer') { const minutes=entry?Math.round(Number(entry.duration_ms)/60000):0;timer.value={label:entry?.label||'',hours:entry?Math.floor(minutes/60):'',minutes:entry?minutes%60:''} }
  else alarm.value=entry?{label:entry.label,hour:Number(entry.hour24)%12||12,minute:Number(entry.minute),period:Number(entry.hour24)<12?'AM':'PM',recurring:!!entry.recurring,days:[...entry.days]}:{label:'',hour:'',minute:'',period:'AM',recurring:false,days:[1,2,3,4,5]}
  form.value=kind;error.value='';await enableSound();await nextTick();document.querySelector(`#${kind}-label`)?.focus() }
async function save(kind) {
  if(busy.value) return
  busy.value=true;revision++;error.value=''
  try {
    await enableSound()
    const draft=kind==='timer'?{...timer.value,hours:timer.value.hours===''?0:timer.value.hours,minutes:timer.value.minutes===''?0:timer.value.minutes}:{...alarm.value,minute:alarm.value.minute===''?0:alarm.value.minute}
    const { entry, server_ms }=await request(editingId.value?'PATCH':'POST',{ ...draft, kind, timezone:editingTimezone.value||timezone },editingId.value)
    if (server_ms) { offset = server_ms - Date.now(); now.value = server_ms }
    const index=entries.value.findIndex(e=>e.id===entry.id)
    if(index>=0)entries.value[index]=entry;else entries.value.push(entry)
    form.value=null;editingId.value=null
    if(kind==='timer') timer.value={label:'',hours:'',minutes:''};else alarm.value={label:'',hour:'',minute:'',period:'AM',recurring:false,days:[1,2,3,4,5]}
  } catch(e) {error.value=e.message} finally {busy.value=false}
}
async function change(entry, action, enabled) {
  if(busy.value) return
  busy.value=true;revision++;error.value=''
  try {
    const result=await request(action==='delete'?'DELETE':'POST',action==='delete'?{}:{action,enabled},entry.id)
    if(result.server_ms) { offset=result.server_ms-Date.now();now.value=result.server_ms }
    if(action==='delete') entries.value=entries.value.filter(e=>e.id!==entry.id)
    else Object.assign(entry,result.entry)
  }catch(e){error.value=e.message}finally{busy.value=false}
}
function unlock() { if(!soundReady.value) void enableSound() }
function resume() { now.value=Date.now()+offset;if(document.visibilityState==='visible') void load() }
onMounted(() => {
  void enableSound();
  void load();tickInterval=setInterval(()=>{now.value=Date.now()+offset},250);pollInterval=setInterval(load,5000)
  document.addEventListener('pointerdown',unlock);document.addEventListener('keydown',unlock);document.addEventListener('visibilitychange',resume);window.addEventListener('focus',resume)
})
onUnmounted(() => {disposed=true;clearInterval(tickInterval);clearInterval(pollInterval);silence();context?.close();document.removeEventListener('pointerdown',unlock);document.removeEventListener('keydown',unlock);document.removeEventListener('visibilitychange',resume);window.removeEventListener('focus',resume)})
</script>
<template>
  <aside class="time-column" aria-label="Timers and alarms">
    <div v-if="error" role="alert" class="time-error">{{ error }}<button aria-label="Dismiss timer error" @click="error='' "><PhX :size="14" /></button></div>
    <section class="time-section" aria-label="Alarms">
      <header class="column-heading"><div class="column-name"><span class="column-icon"><PhAlarm :size="19" /></span><h2>Alarms</h2></div><div class="time-header-actions"><button class="add-icon" title="Add alarm" aria-label="Add alarm" :disabled="busy" @click="open('alarm')"><PhPlus :size="21" /></button></div></header>
      <form v-if="form==='alarm'" class="time-form" @submit.prevent="save('alarm')" @keydown.esc.prevent="form=null">
        <div class="time-form-heading">{{editingId?'Edit alarm':'New alarm'}}</div><label for="alarm-label">Label <span>(optional)</span></label><input id="alarm-label" v-model="alarm.label" maxlength="100" :disabled="busy" placeholder="Alarm name">
        <div class="alarm-clock-fields"><label>Hour<input v-model.number="alarm.hour" type="number" min="1" max="12" required :disabled="busy"></label><label>Min<input v-model.number="alarm.minute" type="number" min="0" max="59" :disabled="busy"></label><label><span class="sr-only">AM or PM</span><select v-model="alarm.period" aria-label="AM or PM" :disabled="busy"><option>AM</option><option>PM</option></select></label></div>
        <label for="alarm-repeat">Repeat</label><select id="alarm-repeat" v-model="alarm.recurring" :disabled="busy"><option :value="false">One time (next available)</option><option :value="true">Recurring</option></select>
        <fieldset v-if="alarm.recurring" class="alarm-days"><legend>Days</legend>
          <div v-for="group in dayGroups" :key="group.label" class="alarm-day-group">
            <label class="alarm-day-group-toggle"><input type="checkbox" :aria-label="group.label" :checked="group.days.every(day=>alarm.days.includes(day))" :indeterminate="group.days.some(day=>alarm.days.includes(day))&&!group.days.every(day=>alarm.days.includes(day))" :disabled="busy" @change="toggleDayGroup(group.days,$event.target.checked)">{{group.label}}</label>
            <label v-for="day in group.days" :key="day"><input v-model="alarm.days" type="checkbox" :value="day" :disabled="busy">{{weekdays[day]}}</label>
          </div>
        </fieldset>
        <p class="time-meta">{{ editingTimezone||timezone }}</p>
        <div class="form-actions"><button type="button" class="text-button" :disabled="busy" @click="form=null">Cancel</button><button class="primary" :disabled="busy">{{editingId?'Save':'Set alarm'}}</button></div>
      </form>
      <article v-for="entry in alarms" :key="entry.id" class="time-card" :class="{ringing:isRinging(entry), 'alarm-off':!alarmEnabled(entry)}">
        <strong v-if="entry.label" class="time-label">{{entry.label}}</strong>
        <div class="alarm-time-row"><button class="alarm-time time-stop-target" :disabled="busy || !alarmEnabled(entry)" :aria-label="`Turn off ${entry.label || 'alarm'} at ${alarmTime(entry)}`" title="Turn off alarm" @click="isRinging(entry)?change(entry,'stop'):change(entry,'toggle',false)">{{alarmTime(entry)}}<span v-if="happensToday(entry)" class="alarm-today-dot" role="img" aria-label="Scheduled for today" title="Scheduled for today"></span></button><div class="alarm-card-controls"><CardActionMenu :title="entry.label || 'alarm'" :disabled="busy"><button :disabled="busy" :aria-label="`Edit ${entry.label || 'alarm'}`" @click="open('alarm',entry)"><PhPencilSimple :size="15" /><span>Edit</span></button><button :disabled="busy" :aria-label="`Permanently delete ${entry.label || 'alarm'}`" @click="change(entry,'delete')"><PhTrash :size="15" /><span>Delete</span></button></CardActionMenu><button class="alarm-toggle" role="switch" :aria-checked="alarmEnabled(entry)" :aria-label="`${entry.label || 'Alarm'} on or off`" :disabled="busy" @click="change(entry,'toggle',!alarmEnabled(entry))"><span></span></button></div></div>
        <p class="time-meta alarm-summary" :title="nextText(entry)">{{alarmSummary(entry)}}</p>
        <div v-if="isRinging(entry)" class="ringing-label" role="status">Alarm ringing</div>
        <button v-if="isRinging(entry)" class="stop-sound" :disabled="busy" @click="change(entry,'stop')"><PhStop :size="13" weight="fill" />Stop sound</button>
      </article>
      <p v-if="!alarms.length && form!=='alarm'" class="time-empty">No alarms.</p>
    </section>
    <section class="time-section" aria-label="Timers">
      <header class="column-heading"><div class="column-name"><span class="column-icon"><PhTimer :size="19" /></span><h2>Timers</h2></div><div class="time-header-actions"><button class="add-icon" title="Add timer" aria-label="Add timer" :disabled="busy" @click="open('timer')"><PhPlus :size="21" /></button></div></header>
      <form v-if="form==='timer'" class="time-form" @submit.prevent="save('timer')" @keydown.esc.prevent="form=null">
        <div class="time-form-heading">{{editingId?'Edit timer':'New timer'}}</div><label :for="'timer-label'">Label <span>(optional)</span></label><input id="timer-label" v-model="timer.label" maxlength="100" :disabled="busy" placeholder="Timer name">
        <div class="duration-fields"><label>Hours<input v-model.number="timer.hours" type="number" min="0" max="999" :disabled="busy"></label><label>Minutes<input v-model.number="timer.minutes" type="number" min="0" max="59" :disabled="busy"></label></div>
        <div class="form-actions"><button type="button" class="text-button" :disabled="busy" @click="form=null">Cancel</button><button class="primary" :disabled="busy">{{editingId?'Save':'Start'}}</button></div>
      </form>
      <article v-for="entry in timers" :key="entry.id" class="time-card" :class="{ringing:isRinging(entry), 'timer-stopped':['done','disabled'].includes(entry.state)}">
        <strong v-if="entry.label" class="time-label">{{entry.label}}</strong>
        <div class="timer-main"><button class="countdown time-stop-target" :disabled="busy" :aria-label="`${['done','disabled'].includes(entry.state)?'Start':'Stop and reset'} ${entry.label || 'timer'}: ${remaining(entry)}`" :title="['done','disabled'].includes(entry.state)?'Start timer':'Stop and reset timer'" @click="change(entry,['done','disabled'].includes(entry.state)?'restart':'stop')">{{remaining(entry)}}</button><div class="timer-actions"><button class="timer-control" :aria-label="isRinging(entry) ? 'Stop timer sound' : 'Stop timer'" title="Stop" :disabled="busy || ['done','disabled'].includes(entry.state)" @click="change(entry,'stop')"><PhStop :size="13" weight="fill" /></button><button class="timer-control" aria-label="Restart timer" title="Restart original duration" :disabled="busy" @click="change(entry,'restart')"><PhArrowCounterClockwise :size="15" /></button><CardActionMenu :title="entry.label || 'timer'" :disabled="busy"><button :disabled="busy" :aria-label="`Edit ${entry.label || 'timer'}`" @click="open('timer',entry)"><PhPencilSimple :size="15" /><span>Edit</span></button><button :disabled="busy" :aria-label="`Permanently delete ${entry.label || 'timer'}`" @click="change(entry,'delete')"><PhTrash :size="15" /><span>Delete</span></button></CardActionMenu></div></div>
        <p v-if="entry.state==='scheduled'&&!isRinging(entry)" class="timer-sounds-at">Sounds at {{dateTime(entry.due_ms,entry.timezone).replace(/^Today, /,'')}}</p>
        <div v-if="isRinging(entry)" class="ringing-label" role="status">Timer finished</div>
      </article>
      <p v-if="!timers.length && form!=='timer'" class="time-empty">No timers.</p>
    </section>
    <p v-if="ringing.length && !soundReady" class="time-error" role="alert">An alert is due. Click anywhere to hear it.</p>
  </aside>
</template>
