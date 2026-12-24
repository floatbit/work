<script setup>
import { settingsStorage } from './settings-storage.js'
import { ref, computed, watch, nextTick, onMounted, onUnmounted } from 'vue'
import { PhTerminalWindow, PhWrench, PhX, PhCalculator, PhShuffle, PhTextT, PhCopy, PhArrowClockwise, PhDotsSixVertical, PhTextAa, PhBoundingBox, PhEyedropper, PhGlobeHemisphereWest, PhListMagnifyingGlass, PhPlus } from '@phosphor-icons/vue'
import StringCaseTool from './StringCaseTool.vue'
import RatioTool from './RatioTool.vue'
import EyedropperTool from './EyedropperTool.vue'
import DnsTool from './DnsTool.vue'
import ServerAccessTool from './ServerAccessTool.vue'
import { migrateServerToolSlots, layoutToolSlots, submitToolOnEnter, calculate, randomStrings, loremIpsum, normalizeToolSlots, moveToolToSlot } from './tools-utils.js'
function stored(key,fallback){try{return JSON.parse(settingsStorage.getItem(key))??fallback}catch{return fallback}}
function remember(key,value){try{settingsStorage.setItem(key,JSON.stringify(value))}catch{}}
const props=defineProps({visible:Boolean,search:{type:String,default:''}})
const emit=defineEmits(['open','close'])
const tools=[{id:'server-access',label:'Server Access',icon:PhTerminalWindow},{id:'calculator',label:'Calculator',icon:PhCalculator},{id:'strings',label:'Random strings',icon:PhShuffle},{id:'lorem',label:'Lorem ipsum',icon:PhTextT},{id:'case',label:'String Case & Slugifier',icon:PhTextAa},{id:'ratio',label:'Ratio Calculator',icon:PhBoundingBox},{id:'eyedropper',label:'Image Eyedropper',icon:PhEyedropper},{id:'dns-propagation',label:'DNS Propagation',icon:PhGlobeHemisphereWest},{id:'dns-records',label:'DNS Records',icon:PhListMagnifyingGlass}]
const toolSlots=ref(normalizeToolSlots(migrateServerToolSlots(stored('work-tools-layout',null)),tools.map(tool=>tool.id),migrateServerToolSlots(stored('work-tools-order',[]))))
const scrollArea=ref(null),grid=ref(null),gridColumns=ref(3)
const orderedTools=computed(()=>toolSlots.value.filter(Boolean).map(id=>tools.find(tool=>tool.id===id)))
const toolLayout=computed(()=>layoutToolSlots(toolSlots.value,gridColumns.value))
const displaySlots=computed(()=>toolLayout.value.slots)
const toolIndex=id=>displaySlots.value.indexOf(id)
const toolSpan=id=>id==='server-access'?Math.min(2,gridColumns.value):1
const slotCount=computed(()=>Math.ceil(displaySlots.value.length/gridColumns.value)*gridColumns.value)
const emptySlots=computed(()=>Array.from({length:slotCount.value},(_,index)=>index).filter(index=>!toolLayout.value.occupied.has(index)))
const draggedTool=ref(null),dropTool=ref(null),eyedropperRef=ref(null)
watch(toolSlots,value=>remember('work-tools-layout',value),{deep:true})
function slotStyle(index,span=1){return {gridColumn:`${index%gridColumns.value+1} / span ${span}`,gridRow:String(Math.floor(index/gridColumns.value)+1)}}
function syncGridColumns() {
  if (!props.visible || !grid.value) return
  const layout = getComputedStyle(grid.value)
  if (layout.display !== 'grid') return
  // Count intended tracks from the available width, never implicit tracks
  // created by cards whose saved positions used a wider layout.
  const width=grid.value.clientWidth
  gridColumns.value=width<=560?1:width<=850?2:3
}
let gridObserver
onMounted(()=>{gridObserver=new ResizeObserver(syncGridColumns);if(grid.value)gridObserver.observe(grid.value)})
onUnmounted(()=>gridObserver?.disconnect())
async function addToolRow(){if(slotCount.value+gridColumns.value>500)return;toolSlots.value=[...displaySlots.value,...Array(slotCount.value-displaySlots.value.length+gridColumns.value).fill(null)];notice.value='New row added';await nextTick();scrollArea.value?.scrollTo({top:scrollArea.value.scrollHeight,behavior:'smooth'})}
const rawSavedTool=stored('work-tools-last',stored('work-tools-tab','calculator')),savedTool=['theme-path','ssh-commands'].includes(rawSavedTool)?'server-access':rawSavedTool,lastTool=ref(tools.some(tool=>tool.id===savedTool)?savedTool:'calculator')
const savedHistory=stored('work-calculator-history',[])
const history=ref(Array.isArray(savedHistory)?savedHistory.filter(x=>typeof x?.expression==='string'&&typeof x?.result==='string').slice(0,5):[])
const stringLengths=[8,10,12,16],savedStringLength=stored('work-tools-string-length',10)
const stringLength=ref(stringLengths.includes(savedStringLength)?savedStringLength:10)
const loremOptions=[{id:'sentence',label:'1 Sentence'},{id:'sentences',label:'2 Sentences'},{id:'paragraph',label:'1 Paragraph'},{id:'paragraphs',label:'2 Paragraphs'}]
const savedLorem=stored('work-tools-lorem-size','sentence')
const dialog=ref(null),expression=ref(''),result=ref(''),error=ref(''),notice=ref(''),strings=ref([]),loremPreset=ref(['sentence','sentences','paragraph','paragraphs'].includes(savedLorem)?savedLorem:'sentence')
watch(stringLength,value=>{remember('work-tools-string-length',value);refreshStrings()})
watch(loremPreset,value=>remember('work-tools-lorem-size',value))
let returnFocus=null
watch(history,value=>remember('work-calculator-history',value),{deep:true})
async function focusTool(){await nextTick();const selectors={'server-access':'#tool-server-ssh',calculator:'#tool-calculation',strings:'#refresh-strings',lorem:`#lorem-copy-${loremPreset.value}`,case:'#tool-case-input',ratio:'#tool-ratio-width',eyedropper:'.eyedropper-upload','dns-propagation':'#tool-dns-propagation','dns-records':'#tool-dns-records'};dialog.value?.querySelector(selectors[lastTool.value])?.focus()}
function startToolDrag(event,id){draggedTool.value=id;event.dataTransfer.effectAllowed='move';event.dataTransfer.setData('application/x-work-tool',id)}
function toolDragOver(event,id){if(!draggedTool.value)return;event.preventDefault();event.dataTransfer.dropEffect='move';dropTool.value=id}
async function finishToolDrop(event,index){if(!draggedTool.value)return;event.preventDefault();const source=draggedTool.value;toolSlots.value=moveToolToSlot(displaySlots.value,source,index);draggedTool.value=null;dropTool.value=null;notice.value='Tool layout saved';await nextTick();dialog.value.querySelector(`[data-tool="${source}"] .tool-drag-handle`)?.focus({preventScroll:true})}
function moveToolKey(event,id){let offset;if(event.key==='ArrowLeft')offset=-1;else if(event.key==='ArrowRight')offset=1;else if(event.key==='ArrowUp')offset=-gridColumns.value;else if(event.key==='ArrowDown')offset=gridColumns.value;else return;event.preventDefault();const index=toolIndex(id),target=index+offset;if(target<0||target>=slotCount.value)return;toolSlots.value=moveToolToSlot(displaySlots.value,id,target);notice.value='Tool layout saved';nextTick(()=>dialog.value?.querySelector(`[data-tool="${id}"] .tool-drag-handle`)?.focus({preventScroll:true}))}

watch(lastTool,value=>remember('work-tools-last',value))
function useTool(id){lastTool.value=id}
async function open(){returnFocus=document.activeElement;emit('open')}
watch(()=>props.visible,async visible=>{
  if(!visible)return
  returnFocus=document.activeElement
  if(!strings.value.length)refreshStrings()
  await nextTick();syncGridColumns()
})
watch(() => props.visible && props.search.trim(), query => {
  if (query) revealUpdatedTool('server-access', true)
})
async function revealUpdatedTool(id, searching=false){
  await nextTick()
  const modal=scrollArea.value
  if(!props.visible||(!searching && lastTool.value!==id))return
  const card=modal.querySelector(`[data-tool="${id}"]`)
  if(!card)return
  const bounds=modal.getBoundingClientRect(),rect=card.getBoundingClientRect()
  const safeTop=bounds.top+modal.clientTop+4
  const safeBottom=bounds.bottom-16
  if(rect.top>=safeTop&&rect.bottom<=safeBottom)return
  // A tall result card can exceed the viewport; align its heading without jumping on each poll.
  if(rect.height>safeBottom-safeTop&&Math.abs(rect.top-safeTop)<3)return
  modal.scrollTo({top:Math.max(0,modal.scrollTop+rect.top-safeTop),behavior:window.matchMedia('(prefers-reduced-motion: reduce)').matches?'instant':'smooth'})
}
function close(){emit('close');notice.value='';returnFocus?.focus?.({preventScroll:true})}
function shortcut(event){
  if(event.key==='Escape'&&event.target?.id==='board-search'&&props.search)return
  if(event.key==='Escape'&&props.visible&&!document.querySelector('dialog[open]')){event.preventDefault();close();return}
  if(event.defaultPrevented||event.repeat||event.isComposing||event.altKey||!(event.metaKey||event.ctrlKey)||event.code!=='KeyK')return
  if(event.shiftKey){
    if(document.querySelector('dialog[open]'))return
    event.preventDefault()
    if(props.visible)close();else void open()

  }
}
onMounted(()=>document.addEventListener('keydown',shortcut,true))
onUnmounted(()=>document.removeEventListener('keydown',shortcut,true))
function evaluate(){error.value='';notice.value='';try{result.value=calculate(expression.value);history.value=[{expression:expression.value.trim(),result:result.value},...history.value].slice(0,5)}catch(e){result.value='';error.value=e.message}}
async function reuse(entry){useTool('calculator');expression.value=entry.expression;result.value=entry.result;error.value='';await focusTool();dialog.value.querySelector('#tool-calculation')?.select()}
function refreshStrings(){try{strings.value=randomStrings(5,stringLength.value);notice.value='';error.value=''}catch{error.value='Could not generate random strings in this browser.'}}
async function copyLorem(option){loremPreset.value=option.id;useTool('lorem');await copy(loremIpsum(option.id),option.label)}
async function copy(value,label){try{await navigator.clipboard.writeText(value);notice.value=label+' copied'}catch{notice.value='Could not copy. Check clipboard permissions for this site.'}}

defineExpose({open})
</script>
<template>
<section v-show="visible" ref="dialog" id="workspace-tools" class="tools-dialog tools-workspace" aria-labelledby="tools-title"><header class="tools-heading column-heading"><div class="column-name"><span class="column-icon"><PhWrench :size="19" /></span><h2 id="tools-title">Tools</h2></div><p class="tools-header-status" role="status" aria-live="polite">{{notice}}</p><button class="add-icon" title="Close tools (Esc)" aria-label="Close tools" @click="close"><PhX :size="22" /></button></header>
<div ref="scrollArea" class="tools-scroll-area"><div ref="grid" class="tools-grid" :class="{'tools-arranging':draggedTool}">
<section v-for="tool in orderedTools" :key="tool.id" class="tool-card" :style="slotStyle(toolIndex(tool.id),toolSpan(tool.id))" :class="{'last-used':lastTool===tool.id,'tool-drop-target':dropTool===toolIndex(tool.id)&&draggedTool!==tool.id,'tool-dragging':draggedTool===tool.id}" :id="`tool-panel-${tool.id}`" :data-tool="tool.id" :aria-labelledby="`tool-heading-${tool.id}`" @focusin="useTool(tool.id)" @pointerdown="useTool(tool.id)" @dragover="tool.id==='eyedropper'&&!draggedTool?eyedropperRef?.dragOver($event):toolDragOver($event,toolIndex(tool.id))" @drop="tool.id==='eyedropper'&&!draggedTool?eyedropperRef?.onDrop($event):finishToolDrop($event,toolIndex(tool.id))" @dragleave="dropTool===toolIndex(tool.id) && !$event.currentTarget.contains($event.relatedTarget) && (dropTool=null)">
<header class="tool-card-header"><h3 class="tool-card-heading" :id="`tool-heading-${tool.id}`"><component :is="tool.icon" class="module-title-icon" :size="19" />{{tool.label}}</h3><div class="tool-card-actions"><button v-if="tool.id==='strings'" id="refresh-strings" title="Generate five new strings" aria-label="Generate five new strings" @click="refreshStrings"><PhArrowClockwise :size="19" /></button><button class="tool-drag-handle" draggable="true" :aria-label="`Reorder ${tool.label}`" title="Drag to a slot · Arrow keys move or swap" @dragstart="startToolDrag($event,tool.id)" @dragend="draggedTool=null;dropTool=null" @keydown="moveToolKey($event,tool.id)"><PhDotsSixVertical class="tool-action-icon" :size="20" /></button></div></header>
<template v-if="tool.id==='calculator'"><form class="tools-calculation" @submit.prevent="evaluate" @keydown.enter="submitToolOnEnter"><label for="tool-calculation">Calculation</label><div><input id="tool-calculation" v-model="expression" placeholder="(125 + 80) * 1.08" autocomplete="off" spellcheck="false" maxlength="500"></div></form><p class="tools-help">Enter to calculate · + − * / ^ · % divides by 100</p><div v-if="result!==''" class="tools-result"><output aria-label="Calculation result">{{result}}</output><button title="Copy result" aria-label="Copy calculation result" @click="copy(result,'Result')"><PhCopy class="tool-action-icon" :size="18" /></button></div><p v-if="error" class="tools-error" role="alert">{{error}}</p><ol v-if="history.length" class="tools-history"><li v-for="(entry,index) in history" :key="index"><button :aria-label="`Reuse ${entry.expression} equals ${entry.result}`" title="Reuse calculation" @click="reuse(entry)"><span>{{entry.expression}}</span><strong>= {{entry.result}}</strong></button><button :aria-label="`Copy result ${entry.result}`" title="Copy result" @click="copy(entry.result,'Result')"><PhCopy class="tool-action-icon" :size="16" /></button></li></ol><p v-else class="tools-help">Your calculations will appear here.</p></template>
<template v-if="tool.id==='strings'"><label class="tools-string-length" for="string-length">Length<select id="string-length" v-model.number="stringLength"><option v-for="length in stringLengths" :key="length" :value="length">{{length}} characters</option></select></label><ul class="tools-strings"><li v-for="(value,index) in strings" :key="index"><code>{{value}}</code><button :aria-label="`Copy random string ${index+1}`" title="Copy string" @click="copy(value,'String')"><PhCopy class="tool-action-icon" :size="18" /></button></li></ul><button class="text-button" @click="copy(strings.join('\n'),'All strings')">Copy all</button></template>
<template v-if="tool.id==='lorem'"><div class="tools-lorem-quick-copy"><button v-for="option in loremOptions" :key="option.id" :id="`lorem-copy-${option.id}`" :class="{'last-copied':loremPreset===option.id}" :title="`Copy ${option.label.toLowerCase()}`" @click="copyLorem(option)"><span>{{option.label}}</span><PhCopy class="tool-action-icon" :size="17" /></button></div></template>
<ServerAccessTool :search="search" v-if="tool.id==='server-access'" @copy="copy" @updated="revealUpdatedTool('server-access')" @notice="notice=$event" />
<StringCaseTool v-if="tool.id==='case'" @copy="copy" />
<RatioTool v-if="tool.id==='ratio'" @copy="copy" />
<EyedropperTool v-if="tool.id==='eyedropper'" :ref="el=>eyedropperRef=el" :selected="lastTool==='eyedropper'" @copy="copy" />
<DnsTool v-if="tool.id==='dns-propagation'" mode="propagation" @copy="copy" @updated="revealUpdatedTool('dns-propagation')" />
<DnsTool v-if="tool.id==='dns-records'" mode="records" @copy="copy" @updated="revealUpdatedTool('dns-records')" />
</section>
<div v-for="index in emptySlots" :key="`empty-${index}`" class="tool-empty-slot" :class="{'tool-slot-target':dropTool===index}" :style="slotStyle(index)" :aria-label="`Empty tool slot, row ${Math.floor(index/gridColumns)+1}, column ${index%gridColumns+1}`" @dragover="toolDragOver($event,index)" @drop="finishToolDrop($event,index)" @dragleave="dropTool===index&&(dropTool=null)"><span>Drop tool here</span></div>
</div><footer class="tools-layout-footer"><button class="tools-add-row" :disabled="slotCount+gridColumns>500" @click="addToolRow"><PhPlus :size="16" />Add row</button><kbd>Esc to close</kbd></footer></div></section>
</template>
