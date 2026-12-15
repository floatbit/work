<script setup>
import {ref,computed} from 'vue'
import {renderMarkdown,setMarkdownTask} from './markdown.js'
const props=defineProps({modelValue:String,id:String,label:String,placeholder:String,disabled:Boolean,maxlength:{type:Number,default:15000}})
const emit=defineEmits(['update:modelValue'])
const preview=ref(false),html=computed(()=>renderMarkdown(props.modelValue,{disabled:props.disabled}))
function toggleTask(event){
  const input=event.target
  if(props.disabled||!input.matches('input[data-task-line]'))return
  emit('update:modelValue',setMarkdownTask(props.modelValue,Number(input.dataset.taskLine),input.checked))
}
</script>
<template>
<div class="markdown-editor">
  <div class="markdown-editor-toolbar" role="group" :aria-label="`${label} editor mode`"><button type="button" :aria-pressed="!preview" @click="preview=false">Write</button><button type="button" :aria-pressed="preview" @click="preview=true">Preview</button><span>Markdown supported</span></div>
  <label class="sr-only" :for="id">{{label}}</label><textarea v-show="!preview" :id="id" :value="modelValue" :placeholder="placeholder" :disabled="disabled" :maxlength="maxlength" @input="emit('update:modelValue',$event.target.value)"></textarea>
  <div v-if="preview" class="markdown-preview markdown-content" :aria-label="`${label} preview`" tabindex="0" @change="toggleTask"><div v-if="modelValue" v-html="html"></div><p v-else class="markdown-preview-empty">Nothing to preview yet.</p></div>
</div>
</template>
