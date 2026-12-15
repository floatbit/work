<script setup>
import { ref, nextTick, onMounted, onUnmounted, useId } from 'vue'
import { PhGear } from '@phosphor-icons/vue'
const props = defineProps({ title: String, disabled: Boolean })
const trigger = ref(null), panel = ref(null), opened = ref(false), position = ref({}), id = useId()
let dismissTimer
function cancelDismiss() { clearTimeout(dismissTimer) }
function close() { cancelDismiss(); opened.value = false }
async function show() {
  if (props.disabled) return
  cancelDismiss(); opened.value = true
  await nextTick()
  if (!trigger.value || !panel.value) return
  const rect = trigger.value.getBoundingClientRect(), menu = panel.value.getBoundingClientRect()
  const top = rect.bottom + 5 + menu.height > innerHeight - 8 ? rect.top - menu.height - 5 : rect.bottom + 5
  position.value = { left: `${Math.max(8, Math.min(rect.right - menu.width, innerWidth - menu.width - 8))}px`, top: `${Math.max(8, top)}px` }
}
async function editCard() {
  if (props.disabled) return
  await show()
  const first = panel.value?.querySelector('button:not(:disabled)')
  if (first && /^edit\b/i.test(first.textContent.trim())) { first.click(); close() }
}
function scheduleDismiss() { cancelDismiss(); dismissTimer = setTimeout(() => { if (!panel.value?.contains(document.activeElement) && document.activeElement !== trigger.value) close() }, 150) }
function focusOut(event) { if (!panel.value?.contains(event.relatedTarget) && event.relatedTarget !== trigger.value) close() }
function outside(event) { if (!panel.value?.contains(event.target) && !trigger.value?.contains(event.target)) close() }
function escape(event) { if (opened.value && event.key === 'Escape') { event.preventDefault(); close(); trigger.value?.focus(); close() } }
async function focusFirst() { await show(); panel.value?.querySelector('button:not(:disabled)')?.focus() }
function onScroll(event) { if (!panel.value?.contains(event.target)) close() }
onMounted(() => { document.addEventListener('pointerdown',outside); document.addEventListener('keydown',escape); window.addEventListener('resize',close); document.addEventListener('scroll',onScroll,true) })
onUnmounted(() => { close(); document.removeEventListener('pointerdown',outside); document.removeEventListener('keydown',escape); window.removeEventListener('resize',close); document.removeEventListener('scroll',onScroll,true) })
</script>
<template>
  <button ref="trigger" class="card-gear" :disabled="disabled" :aria-label="`Actions for ${title}`" :aria-expanded="opened" :aria-controls="opened?id:undefined" title="Click to edit · Hover for actions" @pointerenter="show" @pointerleave="scheduleDismiss" @focus="show" @blur="focusOut" @click.stop="editCard" @keydown.down.prevent="focusFirst"><PhGear :size="15" /></button>
  <Teleport to="body"><div v-if="opened" :id="id" ref="panel" class="card-action-menu" role="group" :aria-label="`Actions for ${title}`" :style="position" @pointerenter="cancelDismiss" @pointerleave="scheduleDismiss" @focusout="focusOut" @click="close"><slot /></div></Teleport>
</template>
