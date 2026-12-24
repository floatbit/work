<script setup>
import {ref,computed,onMounted,watch} from 'vue'
import {PhCopy,PhTrash,PhPencilSimple,PhX} from '@phosphor-icons/vue'
import {settingsStorage} from './settings-storage.js'
import {submitToolOnEnter} from './tools-utils.js'
import {themePathCommand} from './theme-paths.js'
import {serverEntryCommand,serverEntryTitle,sortServerEntries} from './server-access.js'
const emit=defineEmits(['copy','updated','notice'])
let saved={};try{saved=JSON.parse(settingsStorage.getItem('work-tools-server-access-draft'))||{};if(!Object.keys(saved).length){const path=JSON.parse(settingsStorage.getItem('work-tools-theme-path-draft'))||{};saved={ssh:settingsStorage.getItem('work-tools-ssh-draft')||'',app:path.app||'',theme:path.theme||''}}}catch{}
const ssh=ref(saved.ssh||''),app=ref(saved.app||''),theme=ref(saved.theme||''),entries=ref([]),editing=ref(null),busy=ref(false),loading=ref(false),error=ref('')
const props = defineProps({search:{type:String,default:''}})
const sorted = computed(() => {
  const query = props.search.trim().toLowerCase()
  const all = sortServerEntries(entries.value)
  if (!query) return all
  return all.filter(entry => [
    entry.ssh_command, entry.app_name, entry.theme_name,
    entry.app_name ? serverEntryCommand(entry,'cd') : ''
  ].join(' ').toLowerCase().includes(query))
})
watch([ssh,app,theme],()=>settingsStorage.setItem('work-tools-server-access-draft',JSON.stringify({ssh:ssh.value,app:app.value,theme:theme.value})))
async function request(method='GET',data,id){const r=await fetch('/api/server-access.php'+(id?'?id='+id:''),{method,headers:{'Content-Type':'application/json'},...(data?{body:JSON.stringify(data)}:{})});const result=await r.json();if(!r.ok)throw Error(result.error||'Could not save server entry.');return result}
async function load(){loading.value=true;error.value='';try{entries.value=(await request()).presets}catch(e){error.value=e.message}finally{loading.value=false;emit('updated')}}
async function save(){if(busy.value||loading.value)return;error.value='';const entry={ssh_command:ssh.value.trim(),app_name:app.value.trim(),theme_name:theme.value.trim()||app.value.trim()};if(!entry.ssh_command&&!entry.app_name){error.value='Enter an SSH command or app name.';return}if(entry.app_name){try{themePathCommand(entry.app_name,entry.theme_name)}catch(e){error.value=e.message;return}}busy.value=true;try{const {preset}=await request(editing.value?'PATCH':'POST',entry,editing.value);const index=entries.value.findIndex(e=>Number(e.id)===Number(preset.id));if(index<0)entries.value.push(preset);else entries.value[index]=preset;editing.value=null;ssh.value='';app.value='';theme.value='';emit('notice','Entry saved');emit('updated')}catch(e){error.value=e.message}finally{busy.value=false}}
function edit(entry){editing.value=entry.id;ssh.value=entry.ssh_command;app.value=entry.app_name;theme.value=entry.theme_name;document.querySelector('#tool-server-ssh')?.focus();emit('updated')}
function cancel(){editing.value=null;ssh.value='';app.value='';theme.value=''}
async function remove(entry){if(busy.value)return;busy.value=true;try{await request('DELETE',{},entry.id);entries.value=entries.value.filter(e=>e.id!==entry.id);if(editing.value===entry.id)cancel()}catch(e){error.value=e.message}finally{busy.value=false}}
function copy(entry,part){try{const value=serverEntryCommand(entry,part);if(value)emit('copy',value,part==='both'?'SSH + theme path':part==='ssh'?'SSH command':'Theme path')}catch(e){error.value=e.message}}
onMounted(load)
</script>
<template>
<form class="server-access-form" @submit.prevent="save" @keydown.enter="submitToolOnEnter"><div v-if="editing" class="server-edit-heading">Edit entry<button type="button" title="Cancel editing" aria-label="Cancel editing server entry" @click="cancel"><PhX :size="15"/></button></div>
<label for="tool-server-ssh">SSH command<input id="tool-server-ssh" v-model="ssh" placeholder="ssh user@server" maxlength="4096" :disabled="busy" spellcheck="false" autocomplete="off" autocapitalize="off"></label>
<div class="theme-path-fields"><label for="tool-server-app">App name<input id="tool-server-app" v-model="app" placeholder="APP_NAME" maxlength="191" :disabled="busy" spellcheck="false" autocomplete="off" autocapitalize="off"></label><label for="tool-server-theme">Theme name<input id="tool-server-theme" v-model="theme" :placeholder="app||'Same as app'" maxlength="191" :disabled="busy" spellcheck="false" autocomplete="off" autocapitalize="off"></label></div>
</form>
<p v-if="error" class="tools-error" role="alert">{{error}} <button type="button" @click="load">Retry</button></p><p v-if="loading" class="tools-help">Loading entries…</p>
<p v-if="search.trim() && !loading && !error && !sorted.length" class="tools-help" role="status">No matching server entries.</p>
<ul class="server-access-entries" aria-label="Saved server entries"><li v-for="entry in sorted" :key="entry.id"><header><div class="server-entry-actions"><button v-if="entry.ssh_command&&entry.app_name" :disabled="busy" :aria-label="`Copy both commands for ${serverEntryTitle(entry)}`" title="Copy SSH connection that opens in the theme folder" @click="copy(entry,'both')"><PhCopy class="tool-action-icon" :size="15"/></button><button :disabled="busy" :aria-label="`Edit ${serverEntryTitle(entry)}`" title="Edit entry" @click="edit(entry)"><PhPencilSimple class="tool-action-icon" :size="15"/></button><button :disabled="busy" :aria-label="`Delete ${serverEntryTitle(entry)}`" title="Delete entry" @click="remove(entry)"><PhTrash class="tool-action-icon" :size="15"/></button></div></header>
<div class="server-command-columns"><button v-if="entry.ssh_command" class="server-command-row" :aria-label="`Copy SSH for ${serverEntryTitle(entry)}`" :title="entry.ssh_command" @click="copy(entry,'ssh')"><code>{{entry.ssh_command}}</code></button>
<button v-if="entry.app_name" class="server-command-row" :aria-label="`Copy theme path for ${serverEntryTitle(entry)}`" :title="serverEntryCommand(entry,'cd')" @click="copy(entry,'cd')"><code>{{serverEntryCommand(entry,'cd')}}</code></button></div>
</li></ul>
</template>
