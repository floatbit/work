<script setup>
import { settingsStorage } from './settings-storage.js'
import { ref, watch, nextTick, onMounted, onUnmounted } from 'vue'
import { PhNotePencil, PhX, PhArrowsOutSimple, PhCaretUp, PhCaretDown } from '@phosphor-icons/vue'
const dialog=ref(null),content=ref(''),version=ref(0),loading=ref(false),saving=ref(false),error=ref(''),saved=ref('')
const expanded=ref((()=>{try{return settingsStorage.getItem('work-scratchpad-expanded')!=='false'}catch{return true}})())
watch(expanded,value=>{try{settingsStorage.setItem('work-scratchpad-expanded',String(value))}catch{}})
let timer,baseline='',pending=null
async function api(method,data){const r=await fetch('/api/index.php?resource=scratchpad',{method,headers:{'Content-Type':'application/json'},...(data?{body:JSON.stringify(data)}:{})});const result=await r.json();if(!r.ok)throw Error(result.error||'Could not save scratchpad.');return result}
async function load(){loading.value=true;error.value='';try{const data=await api('GET');content.value=data.content;baseline=data.content;version.value=Number(data.version);saved.value='Saved'}catch(e){error.value=e.message}finally{loading.value=false}}
async function open(){dialog.value.showModal();await nextTick();dialog.value.querySelector('textarea')?.focus()}
onMounted(load)
async function save(){clearTimeout(timer);if(pending){await pending;if(error.value)return false;return save()}if(content.value===baseline)return true;const text=content.value;saving.value=true;error.value='';pending=(async()=>{try{const data=await api('PATCH',{content:text,version:version.value});version.value=data.version;baseline=text;saved.value='Saved';return true}catch(e){error.value=e.message;return false}finally{saving.value=false}})();const ok=await pending;pending=null;return ok}
watch(content,()=>{if(loading.value)return;saved.value='Unsaved';clearTimeout(timer);timer=setTimeout(()=>void save(),650)})
async function close(){if(loading.value){dialog.value.close();return}if(await save()){if(content.value!==baseline)return close();dialog.value.close()}}
onUnmounted(()=>clearTimeout(timer))
</script>
<template>
<section class="scratchpad-module" :class="{'scratchpad-collapsed':!expanded}" aria-label="Scratchpad"><header><h2><button class="module-title-toggle" :aria-expanded="expanded" aria-controls="scratchpad-body" @click="expanded=!expanded"><PhNotePencil class="module-title-icon" :size="19" />Scratchpad</button></h2><div class="scratchpad-header-actions"><button v-if="expanded" title="Expand scratchpad" aria-label="Expand scratchpad" @click="open"><PhArrowsOutSimple :size="18" /></button><button :title="expanded?'Hide scratchpad':'Show scratchpad'" :aria-label="expanded?'Hide scratchpad':'Show scratchpad'" :aria-expanded="expanded" aria-controls="scratchpad-body" @click="expanded=!expanded"><PhCaretUp v-if="expanded" :size="17" /><PhCaretDown v-else :size="17" /></button></div></header><div id="scratchpad-body" v-show="expanded"><textarea @keydown.esc.stop.prevent="$event.target.blur()" v-model="content" aria-label="Scratchpad text" placeholder="Brain dump here…" :disabled="loading" maxlength="50000" /><p v-if="error" class="error" role="alert">{{error}} <button @click="save">Retry save</button></p><small role="status">{{loading?'Loading…':saving?'Saving…':saved}} · All boards</small></div></section>
<Teleport to="body"><dialog ref="dialog" class="scratchpad-dialog" aria-labelledby="scratchpad-title" @cancel.prevent="close"><header><h2 id="scratchpad-title">Scratchpad</h2><button title="Close scratchpad" aria-label="Close scratchpad" :disabled="saving" @click="close"><PhX :size="22" /></button></header><p v-if="error" role="alert" class="error">{{error}}</p><textarea @keydown.esc.stop.prevent="$event.target.blur()" v-model="content" aria-label="Expanded scratchpad text" placeholder="Brain dump here…" :disabled="loading" maxlength="50000" /><footer><span role="status">{{loading?'Loading…':saving?'Saving…':saved}}</span><button v-if="error&&!loading" @click="save">Retry save</button><span>Shared across all boards · saves automatically</span></footer></dialog></Teleport>
</template>
