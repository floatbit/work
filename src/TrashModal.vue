<script setup>
import { ref, computed, nextTick, onUnmounted } from 'vue'
import { PhClipboardText, PhTrash, PhX, PhArrowUUpLeft, PhCheck, PhNote, PhArrowUpRight } from '@phosphor-icons/vue'
const props=defineProps({boardId:Number,boards:{type:Array,default:()=>[]}}),emit=defineEmits(['restored'])
const dialog=ref(null),scope=ref(0),items=ref([]),search=ref(''),loading=ref(false),restoring=ref(null),error=ref(''),status=ref('')
let controller,revision=0,returnFocus
const labels={todo:'To-do',note:'Note',link:'Link'},icons={todo:PhCheck,note:PhNote,link:PhArrowUpRight}
const groups=computed(()=>{
  const groups=new Map(),query=search.value.trim().toLowerCase()
  for(const item of items.value){if(query&&![item.title,item.content,...item.tags].join(' ').toLowerCase().includes(query))continue;const id=Number(item.board_id);if(!groups.has(id))groups.set(id,{id,name:item.board_name,items:[]});groups.get(id).items.push(item)}
  return [...groups.values()]
})
function date(ms){return new Intl.DateTimeFormat('en-US',{timeZone:'America/New_York',month:'short',day:'numeric',year:'numeric'}).format(Number(ms))}
function daysLeft(item){return Math.max(1,Math.ceil((Number(item.expires_ms)-Date.now())/86400000))}
async function load(){
  controller?.abort();controller=new AbortController();const current=++revision;loading.value=true;error.value=''
  try{const response=await fetch(`/api/index.php?resource=trash&board=${scope.value}`,{signal:controller.signal});const result=await response.json();if(!response.ok)throw Error(result.error||'Could not load Trash.');if(current===revision)items.value=result.items}
  catch(e){if(current===revision&&e.name!=='AbortError')error.value=e.message}
  finally{if(current===revision)loading.value=false}
}
async function open(){
  if(document.querySelector('dialog[open]'))return
  returnFocus=document.activeElement;scope.value=props.boardId;search.value='';status.value='';items.value=[]
  dialog.value.showModal();await nextTick();dialog.value.querySelector('input')?.focus();void load()
}
function close(){if(restoring.value)return;controller?.abort();revision++;loading.value=false;dialog.value.close();returnFocus?.focus?.({preventScroll:true})}
async function restore(item){
  if(restoring.value)return
  restoring.value=item.id;error.value='';status.value=''
  try{const response=await fetch(`/api/index.php?resource=trash&board=${item.board_id}&id=${item.id}`,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action:'restore'})});const result=await response.json();if(!response.ok)throw Error(result.error||'Could not restore this item.');items.value=items.value.filter(entry=>entry.id!==item.id);emit('restored',result.item);status.value=`Restored “${item.title}” to ${item.board_name}.`}
  catch(e){error.value=e.message}finally{restoring.value=null}
}
onUnmounted(()=>{revision++;controller?.abort()})
defineExpose({open})
</script>
<template>
<Teleport to="body"><dialog ref="dialog" class="trash-dialog" aria-labelledby="trash-title" @cancel.prevent="close">
  <header class="trash-heading"><h2 id="trash-title"><PhTrash :size="21" />Trash</h2><button aria-label="Close Trash" title="Close Trash" :disabled="!!restoring" @click="close"><PhX :size="22" /></button></header>
  <p class="trash-help">Deleted to-dos, notes, links, and snippets stay here for 30 days. Restore returns them to their original board and column.</p>
  <div class="trash-filters"><label>Board<select v-model.number="scope" :disabled="!!restoring" @change="load"><option :value="0">All boards</option><option v-for="board in boards" :key="board.id" :value="Number(board.id)">{{board.name}}</option></select></label><label>Search<input v-model="search" type="search" placeholder="Search Trash…" aria-label="Search Trash"></label></div>
  <p v-if="error" class="trash-error" role="alert">{{error}} <button :disabled="loading||!!restoring" @click="load">Refresh Trash</button></p>
  <p v-if="status" class="trash-status" role="status">{{status}}</p>
  <p v-if="loading" class="trash-help" role="status">Loading Trash…</p>
  <div v-else class="trash-groups"><section v-for="group in groups" :key="group.id" :aria-label="`${group.name} deleted items`"><h3>{{group.name}}</h3><article v-for="item in group.items" :key="item.id" class="trash-item"><component :is="item.link_kind==='snippet'?PhClipboardText:icons[item.type]" class="trash-kind-icon" :size="18" /><div class="trash-item-content"><h4>{{item.title}}</h4><small>{{item.link_kind==='snippet'?'Snippet':labels[item.type]}} · Deleted {{date(item.deleted_ms)}} · {{daysLeft(item)}} {{daysLeft(item)===1?'day':'days'}} left</small><p v-if="item.content">{{item.content.slice(0,180)}}{{item.content.length>180?'…':''}}</p><small v-if="item.attachments.length">{{item.attachments.length}} {{item.attachments.length===1?'image':'images'}} retained</small></div><button class="trash-restore" :disabled="!!restoring" :aria-label="`Restore ${item.title}`" @click="restore(item)"><PhArrowUUpLeft :size="16" />{{restoring===item.id?'Restoring…':'Restore'}}</button></article></section><p v-if="!groups.length" class="trash-help">{{search.trim()?'No matching deleted items.':scope?'No deleted items in this board.':'Trash is empty.'}}</p></div>
</dialog></Teleport>
</template>
