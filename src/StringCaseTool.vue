<script setup>
import { settingsStorage } from './settings-storage.js'
import { ref, computed, watch } from 'vue'
import { PhCopy } from '@phosphor-icons/vue'
import { stringCases } from './tools-utils.js'
const emit=defineEmits(['copy'])
function saved(){try{const value=settingsStorage.getItem('work-tools-case-text');return typeof value==='string'?value:''}catch{return ''}}
const text=ref(saved()),cases=computed(()=>stringCases(text.value))
const formats=[{id:'kebab',label:'kebab-case',short:'kebab'},{id:'camel',label:'camelCase',short:'camelCase'},{id:'snake',label:'snake_case',short:'snake'},{id:'constant',label:'CONSTANT_CASE',short:'CONST'},
  {id:'upper',label:'UPPERCASE',short:'UPPER'},
  {id:'lower',label:'lowercase',short:'lower'},
  {id:'sentence',label:'Sentence case',short:'Sentence'},
  {id:'title',label:'Title Case',short:'Title Case'}
]
watch(text,value=>{try{settingsStorage.setItem('work-tools-case-text',value)}catch{}})
</script>
<template>
<label class="tools-field" for="tool-case-input">Title or text<input id="tool-case-input" v-model="text" placeholder="My New Project Page" maxlength="2000" autocomplete="off" spellcheck="false"></label>
<div class="case-copy-options"><button v-for="format in formats" :key="format.id" :disabled="!cases[format.id]" :title="`Copy ${format.label}`" :aria-label="`Copy ${format.label}`" @click="emit('copy',cases[format.id],format.label)"><code>{{cases[format.id]||'—'}}</code><span class="case-format-label">{{format.short}}<PhCopy class="tool-action-icon" :size="16" /></span></button></div>
</template>
