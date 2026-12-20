<script setup>
import { settingsStorage } from './settings-storage.js'
import { ref, watch, onUnmounted } from 'vue'
import { PhCopy, PhLockSimple, PhArrowsLeftRight } from '@phosphor-icons/vue'
import { matchingDimension } from './tools-utils.js'
const emit=defineEmits(['copy'])
function stored(key,fallback){try{return JSON.parse(settingsStorage.getItem(key))??fallback}catch{return fallback}}
function remember(key,value){try{settingsStorage.setItem(key,JSON.stringify(value))}catch{}}
const settings=stored('work-tools-ratio',{})
const valid=value=>typeof value==='string'||typeof value==='number'
const ratioWidth=ref(valid(settings.ratioWidth)?String(settings.ratioWidth):'16'),ratioHeight=ref(valid(settings.ratioHeight)?String(settings.ratioHeight):'9')
const width=ref(valid(settings.width)?String(settings.width):''),height=ref(valid(settings.height)?String(settings.height):''),source=ref(settings.source==='height'?'height':'width')
const savedHistory=stored('work-tools-ratio-history',[])
const history=ref(Array.isArray(savedHistory)?savedHistory.filter(entry=>entry&&['ratioWidth','ratioHeight','width','height'].every(key=>valid(entry[key]))&&matchingDimension(entry.ratioWidth,entry.ratioHeight,entry.width)).slice(0,5):[])
const presets=[[16,9],[4,3],[1,1],[21,9]]
let timer
function saveSettings(){remember('work-tools-ratio',{ratioWidth:ratioWidth.value,ratioHeight:ratioHeight.value,width:width.value,height:height.value,source:source.value})}
function record(){clearTimeout(timer);if(!width.value||!height.value||!matchingDimension(ratioWidth.value,ratioHeight.value,width.value))return;const entry={ratioWidth:ratioWidth.value,ratioHeight:ratioHeight.value,width:width.value,height:height.value,source:source.value};const key=value=>`${value.ratioWidth}:${value.ratioHeight}:${value.width}:${value.height}`;history.value=[entry,...history.value.filter(value=>key(value)!==key(entry))].slice(0,5);remember('work-tools-ratio-history',history.value)}
function recalculate(){const result=matchingDimension(ratioWidth.value,ratioHeight.value,source.value==='width'?width.value:height.value,source.value);if(source.value==='width')height.value=result;else width.value=result;saveSettings();clearTimeout(timer);if(result)timer=setTimeout(record,650)}
function editDimension(key,event){source.value=key;if(key==='width')width.value=event.target.value;else height.value=event.target.value;recalculate()}
function selectRatio(w,h){ratioWidth.value=String(w);ratioHeight.value=String(h);recalculate()}
function swap(){selectRatio(ratioHeight.value,ratioWidth.value)}
function restore(entry){clearTimeout(timer);ratioWidth.value=String(entry.ratioWidth);ratioHeight.value=String(entry.ratioHeight);width.value=String(entry.width);height.value=String(entry.height);source.value=entry.source==='height'?'height':'width';saveSettings()}
function copyDimension(key){record();emit('copy',key==='width'?width.value:height.value,`${key==='width'?'Width':'Height'} in pixels`)}
watch(history,value=>remember('work-tools-ratio-history',value),{deep:true})
onUnmounted(()=>{clearTimeout(timer);record()})
</script>
<template>
<div class="ratio-presets" aria-label="Quick ratios"><button v-for="[w,h] in presets" :key="w+':'+h" :class="{'is-selected':Number(ratioWidth)===w&&Number(ratioHeight)===h}" :aria-pressed="Number(ratioWidth)===w&&Number(ratioHeight)===h" @click="selectRatio(w,h)">{{w}}:{{h}}</button></div>
<div class="ratio-custom"><label class="sr-only" for="tool-ratio-w">Ratio width</label><input id="tool-ratio-w" v-model="ratioWidth" type="number" min="0.000001" step="any" aria-label="Ratio width" @input="recalculate" @change="record"><span>:</span><label class="sr-only" for="tool-ratio-h">Ratio height</label><input id="tool-ratio-h" v-model="ratioHeight" type="number" min="0.000001" step="any" aria-label="Ratio height" @input="recalculate" @change="record"><button title="Swap ratio width and height" aria-label="Swap ratio width and height" @click="swap"><PhArrowsLeftRight :size="18" /></button><PhLockSimple :size="16" class="ratio-lock" aria-label="Dimensions stay linked to the ratio" /></div>
<div class="ratio-dimensions"><div v-for="key in ['width','height']" :key="key"><label :for="`tool-ratio-${key}`">{{key==='width'?'Width':'Height'}} <span>px</span></label><div class="ratio-dimension-input"><input :id="`tool-ratio-${key}`" :value="key==='width'?width:height" :class="{'is-calculated':source!==key}" type="number" min="0" step="any" :placeholder="key==='width'?'1920':'1080'" @input="editDimension(key,$event)" @blur="record" @keydown.enter.prevent="record"><button v-if="source!==key&&(key==='width'?width:height)" :aria-label="`Copy calculated ${key}`" :title="`Copy ${key} in pixels`" @click="copyDimension(key)"><PhCopy class="tool-action-icon" :size="16" /></button></div></div></div>
<ol v-if="history.length" class="ratio-history" aria-label="Recent ratio calculations"><li v-for="(entry,index) in history" :key="index"><button :aria-label="`Reuse ${entry.width} by ${entry.height} at ${entry.ratioWidth} to ${entry.ratioHeight}`" title="Reuse ratio" @click="restore(entry)"><span>{{entry.width}} × {{entry.height}}</span><small>{{entry.ratioWidth}}:{{entry.ratioHeight}}</small></button><button title="Copy dimensions" :aria-label="`Copy dimensions ${entry.width} by ${entry.height}`" @click="emit('copy',`${entry.width} × ${entry.height}`,'Dimensions')"><PhCopy class="tool-action-icon" :size="15" /></button></li></ol>
</template>
