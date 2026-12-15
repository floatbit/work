<script setup>
import {submitToolOnEnter} from './tools-utils.js'
import {ref,computed,onMounted,watch} from 'vue'
import {PhCopy,PhTrash} from '@phosphor-icons/vue'
import {settingsStorage} from './settings-storage.js'
import {themePathCommand,themePathTitle,sortThemePaths} from './theme-paths.js'
const emit=defineEmits(['copy','updated'])
let saved={};try{saved=JSON.parse(settingsStorage.getItem('work-tools-theme-path-draft'))||{}}catch{}
const app=ref(typeof saved.app==='string'?saved.app:''),theme=ref(typeof saved.theme==='string'?saved.theme:''),presets=ref([]),loading=ref(false),busy=ref(false),error=ref('')
const sorted=computed(()=>sortThemePaths(presets.value))
const command=computed(()=>{try{return themePathCommand(app.value,theme.value)}catch{return ''}})
watch([app,theme],()=>settingsStorage.setItem('work-tools-theme-path-draft',JSON.stringify({app:app.value,theme:theme.value})))
async function request(method='GET',data,id){const r=await fetch('/api/theme-paths.php'+(id?'?id='+id:''),{method,headers:{'Content-Type':'application/json'},...(data?{body:JSON.stringify(data)}:{})});const result=await r.json();if(!r.ok)throw Error(result.error||'Could not save preset.');return result}
async function load(){loading.value=true;error.value='';try{presets.value=(await request()).presets}catch(e){error.value=e.message}finally{loading.value=false;emit('updated')}}
async function save(){if(!command.value||busy.value||loading.value)return;emit('copy',command.value,'Command');busy.value=true;error.value='';try{const {preset}=await request('POST',{app_name:app.value.trim(),theme_name:theme.value.trim()||app.value.trim()});const index=presets.value.findIndex(p=>Number(p.id)===Number(preset.id));if(index<0)presets.value.push(preset);else presets.value[index]=preset;emit('updated')}catch(e){error.value=e.message}finally{busy.value=false}}
async function remove(preset){if(busy.value)return;busy.value=true;error.value='';try{await request('DELETE',{},preset.id);presets.value=presets.value.filter(p=>p.id!==preset.id)}catch(e){error.value=e.message}finally{busy.value=false}}
function copyPreset(preset){app.value=preset.app_name;theme.value=preset.theme_name;emit('copy',themePathCommand(preset.app_name,preset.theme_name),'Command')}
onMounted(load)
</script>
<template>
<form class="theme-path-form" @submit.prevent="save" @keydown.enter="submitToolOnEnter">
<div class="theme-path-fields"><label for="tool-theme-path-app">App name<input id="tool-theme-path-app" v-model="app" placeholder="APP_NAME" maxlength="191" required :disabled="busy" spellcheck="false" autocomplete="off" autocapitalize="off"></label>
<label for="tool-theme-path-theme">Theme name<input id="tool-theme-path-theme" v-model="theme" :placeholder="app.trim()||'Same as app'" maxlength="191" :disabled="busy" spellcheck="false" autocomplete="off" autocapitalize="off"></label></div>
<code v-if="command" class="theme-path-command">{{command}}</code>

</form>
<p v-if="error" class="tools-error" role="alert">{{error}} <button type="button" @click="load">Retry</button></p>
<p v-if="loading" class="tools-help">Loading presets…</p>
<ul v-if="sorted.length" class="theme-path-presets" aria-label="Saved theme paths"><li v-for="preset in sorted" :key="preset.id"><button class="theme-path-preset-copy" :title="themePathCommand(preset.app_name,preset.theme_name)" :aria-label="`Copy ${themePathTitle(preset)}`" @click="copyPreset(preset)"><span>{{themePathTitle(preset)}}</span><PhCopy :size="15"/></button><button class="theme-path-delete" :disabled="busy" :aria-label="`Delete ${themePathTitle(preset)}`" title="Delete preset" @click="remove(preset)"><PhTrash :size="15"/></button></li></ul>
</template>
