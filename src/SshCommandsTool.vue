<script setup>
import {submitToolOnEnter} from './tools-utils.js'
import {ref,computed,onMounted,watch} from 'vue'
import {PhCopy,PhTrash} from '@phosphor-icons/vue'
import {settingsStorage} from './settings-storage.js'
const emit=defineEmits(['copy','updated'])
const command=ref(settingsStorage.getItem('work-tools-ssh-draft')||''),presets=ref([]),busy=ref(false),loading=ref(false),error=ref('')
const sorted=computed(()=>[...presets.value].sort((a,b)=>a.command.localeCompare(b.command,'en',{sensitivity:'base'})||Number(a.id)-Number(b.id)))
const valid=computed(()=>!!command.value.trim()&&[...command.value.trim()].length<=4096&&!/[\x00-\x08\x0a-\x1f\x7f]/.test(command.value))
watch(command,value=>settingsStorage.setItem('work-tools-ssh-draft',value))
async function request(method='GET',data,id){const r=await fetch('/api/ssh-commands.php'+(id?'?id='+id:''),{method,headers:{'Content-Type':'application/json'},...(data?{body:JSON.stringify(data)}:{})});const result=await r.json();if(!r.ok)throw Error(result.error||'Could not save SSH command.');return result}
async function load(){loading.value=true;error.value='';try{presets.value=(await request()).presets}catch(e){error.value=e.message}finally{loading.value=false;emit('updated')}}
async function save(){if(!valid.value||busy.value||loading.value)return;const value=command.value.trim();emit('copy',value,'SSH command');busy.value=true;error.value='';try{const {preset}=await request('POST',{command:value});if(!presets.value.some(p=>Number(p.id)===Number(preset.id)))presets.value.push(preset);emit('updated')}catch(e){error.value=e.message}finally{busy.value=false}}
async function remove(preset){if(busy.value)return;busy.value=true;error.value='';try{await request('DELETE',{},preset.id);presets.value=presets.value.filter(p=>p.id!==preset.id)}catch(e){error.value=e.message}finally{busy.value=false}}
function copy(preset){command.value=preset.command;emit('copy',preset.command,'SSH command')}
onMounted(load)
</script>
<template>
<form class="theme-path-form ssh-command-form" @submit.prevent="save" @keydown.enter="submitToolOnEnter"><label for="tool-ssh-command">SSH command</label><input id="tool-ssh-command" v-model="command" placeholder="ssh test@xxx.xxx.xxx.xxx" maxlength="4096" required :disabled="busy" spellcheck="false" autocomplete="off" autocapitalize="off"></form>
<p v-if="error" class="tools-error" role="alert">{{error}} <button type="button" @click="load">Retry</button></p><p v-if="loading" class="tools-help">Loading commands…</p>
<ul v-if="sorted.length" class="theme-path-presets ssh-command-presets" aria-label="Saved SSH commands"><li v-for="preset in sorted" :key="preset.id"><button class="theme-path-preset-copy" :title="preset.command" :aria-label="`Copy ${preset.command}`" @click="copy(preset)"><code>{{preset.command}}</code><PhCopy :size="15"/></button><button class="theme-path-delete" :disabled="busy" :aria-label="`Delete ${preset.command}`" title="Delete command" @click="remove(preset)"><PhTrash :size="15"/></button></li></ul>
</template>
