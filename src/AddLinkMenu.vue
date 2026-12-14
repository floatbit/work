<script setup>
import {ref,nextTick,onMounted,onUnmounted,useId} from 'vue'
import {PhPlus,PhArrowUpRight,PhClipboardText} from '@phosphor-icons/vue'
const props=defineProps({disabled:Boolean})
const emit=defineEmits(['select'])
const opened=ref(false),trigger=ref(null),panel=ref(null),position=ref({}),id=useId()
function close(focus=false){opened.value=false;if(focus)trigger.value?.focus()}
async function show(){if(props.disabled)return;opened.value=true;await nextTick();const r=trigger.value.getBoundingClientRect();const p=panel.value.getBoundingClientRect();position.value={left:`${Math.max(8,Math.min(r.right-p.width,innerWidth-p.width-8))}px`,top:`${Math.max(8,Math.min(r.bottom+6,innerHeight-p.height-8))}px`};panel.value.querySelector('button')?.focus()}
function select(kind){close();emit('select',kind)}
// Safari does not focus buttons on mouse click; keep focus in the menu until click runs.
function focusOut(e){if(e.relatedTarget&&!panel.value?.contains(e.relatedTarget)&&e.relatedTarget!==trigger.value)close()}
function outside(e){if(!trigger.value?.contains(e.target)&&!panel.value?.contains(e.target))close()}
function keyboard(e){if(opened.value&&e.key==='Escape'){e.preventDefault();e.stopPropagation();close(true)}}
function navigate(e){if(!['ArrowDown','ArrowUp','Home','End'].includes(e.key))return;e.preventDefault();const buttons=[...panel.value.querySelectorAll('button')],index=buttons.indexOf(document.activeElement);buttons[e.key==='Home'?0:e.key==='End'?buttons.length-1:(index+(e.key==='ArrowDown'?1:-1)+buttons.length)%buttons.length]?.focus()}
function scroll(e){if(!panel.value?.contains(e.target))close()}
onMounted(()=>{document.addEventListener('pointerdown',outside);document.addEventListener('keydown',keyboard,true);document.addEventListener('scroll',scroll,true);window.addEventListener('resize',scroll)})
onUnmounted(()=>{document.removeEventListener('pointerdown',outside);document.removeEventListener('keydown',keyboard,true);document.removeEventListener('scroll',scroll,true);window.removeEventListener('resize',scroll)})
</script>
<template>
<button id="add-link" ref="trigger" class="add-icon" :disabled="disabled" aria-label="Add link or snippet" title="Add URL or snippet (Alt+L)" aria-keyshortcuts="Alt+L" aria-haspopup="menu" :aria-expanded="opened" :aria-controls="opened?id:undefined" @click="opened?close():show()" @keydown.down.prevent="show"><PhPlus :size="21"/></button>
<Teleport to="body"><div v-if="opened" :id="id" ref="panel" class="card-action-menu link-add-menu" role="menu" aria-label="Add to Links & Snippets" :style="position" @keydown="navigate" @mousedown.prevent @focusout="focusOut"><button role="menuitem" @click="select('url')"><PhArrowUpRight :size="16"/><span>Add URL</span></button><button role="menuitem" @click="select('snippet')"><PhClipboardText :size="16"/><span>Add snippet</span></button></div></Teleport>
</template>
