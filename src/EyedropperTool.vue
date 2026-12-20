<script setup>
import { settingsStorage } from './settings-storage.js'
import { ref, watch, onMounted, onUnmounted } from 'vue'
import { loadEyedropperImage, saveEyedropperImage } from './eyedropper-storage.js'
import { PhImage, PhCopy } from '@phosphor-icons/vue'
const props=defineProps({selected:Boolean})
const emit=defineEmits(['copy'])
function stored(key,fallback){try{return JSON.parse(settingsStorage.getItem(key))??fallback}catch{return fallback}}
function remember(key,value){try{settingsStorage.setItem(key,JSON.stringify(value))}catch{}}
const savedLimit=stored('work-tools-color-limit',10),limit=[5,10,20,50].includes(savedLimit)?savedLimit:10
const savedColors=stored('work-tools-colors',[]),history=ref(Array.isArray(savedColors)?savedColors.filter(value=>/^#[a-f0-9]{6}([a-f0-9]{2})?$/i.test(value)).slice(0,limit):[])
const magnifier=ref(null),loupePosition=ref({left:'0px',top:'0px'})
const canvas=ref(null),picker=ref(null),hasImage=ref(false),fileName=ref(''),hoverHex=ref(''),selectedHex=ref(''),error=ref(''),loading=ref(false),dropping=ref(false)
let revision=0
watch(history,value=>remember('work-tools-colors',value),{deep:true})
async function loadFile(file,{persist=true,name}={}){
  if(!file)return
  if(!file.type.startsWith('image/')){error.value='Choose or paste an image file.';return}
  if(file.size>20*1024*1024){error.value='Choose an image under 20 MB.';return}
  const current=++revision;loading.value=true;error.value=''
  const url=URL.createObjectURL(file)
  try{const image=new Image();await new Promise((resolve,reject)=>{image.onload=resolve;image.onerror=()=>reject(Error('This image could not be opened. Try PNG, JPEG or WebP.'));image.src=url});if(current!==revision)return;if(image.naturalWidth*image.naturalHeight>40000000)throw Error('Choose an image smaller than 40 megapixels.');const context=canvas.value?.getContext('2d',{willReadFrequently:true});if(!context)throw Error('Image color sampling is unavailable.');canvas.value.width=image.naturalWidth;canvas.value.height=image.naturalHeight;context.drawImage(image,0,0);hasImage.value=true;fileName.value=name||file.name||'Pasted image';hoverHex.value='';selectedHex.value='';if(persist){try{await saveEyedropperImage(file,fileName.value)}catch{if(current===revision)error.value='Image loaded, but it could not be saved to the shared database. Upload it again to retry.'}}}catch(e){if(current===revision)error.value=e.message}finally{URL.revokeObjectURL(url);if(current===revision)loading.value=false}
}
function filePicked(event){const file=event.target.files?.[0];event.target.value='';void loadFile(file)}
function onDrop(event){if(!event.dataTransfer?.types.includes('Files'))return;event.preventDefault();event.stopPropagation();dropping.value=false;void loadFile([...event.dataTransfer.files].find(file=>file.type.startsWith('image/'))||event.dataTransfer.files[0])}
function dragOver(event){if(!event.dataTransfer?.types.includes('Files'))return;event.preventDefault();event.stopPropagation();event.dataTransfer.dropEffect='copy';dropping.value=true}
function paste(event){if(!props.selected||!canvas.value?.closest('dialog')?.open)return;const item=[...(event.clipboardData?.items||[])].find(item=>item.kind==='file'&&item.type.startsWith('image/'));if(!item)return;event.preventDefault();event.stopPropagation();void loadFile(item.getAsFile())}
function sample(event){
  if(!hasImage.value)return ''
  const rect=canvas.value.getBoundingClientRect(),x=Math.min(canvas.value.width-1,Math.max(0,Math.floor((event.clientX-rect.left)*canvas.value.width/rect.width))),y=Math.min(canvas.value.height-1,Math.max(0,Math.floor((event.clientY-rect.top)*canvas.value.height/rect.height)))
  try{drawMagnifier(x,y,event);const pixel=canvas.value.getContext('2d').getImageData(x,y,1,1).data;const hex='#'+[...pixel].slice(0,pixel[3]===255?3:4).map(value=>value.toString(16).padStart(2,'0')).join('').toUpperCase();hoverHex.value=hex;return hex}catch{error.value='Could not sample this image. Try a PNG or JPEG.';return ''}
}
function drawMagnifier(x,y,event){
  const zoom=magnifier.value?.getContext('2d');if(!zoom)return
  zoom.clearRect(0,0,121,121);zoom.imageSmoothingEnabled=false;zoom.drawImage(canvas.value,x-5,y-5,11,11,0,0,121,121)
  zoom.strokeStyle='#000';zoom.lineWidth=3;zoom.strokeRect(54.5,54.5,12,12);zoom.strokeStyle='#fff';zoom.lineWidth=1;zoom.strokeRect(54.5,54.5,12,12)
  let left=event.clientX+18;if(left+139>window.innerWidth)left=event.clientX-157
  loupePosition.value={left:`${Math.max(8,Math.min(window.innerWidth-147,left))}px`,top:`${Math.max(8,Math.min(window.innerHeight-167,event.clientY-80))}px`}
}
function selectColor(hex){if(!hex)return;selectedHex.value=hex;history.value=[hex,...history.value.filter(value=>value.toUpperCase()!==hex)].slice(0,limit);emit('copy',hex,'Hex color')}
defineExpose({dragOver,onDrop})
onMounted(async()=>{document.addEventListener('paste',paste,true);const initialRevision=revision;loading.value=true;try{const saved=await loadEyedropperImage();if(revision===initialRevision&&saved?.blob instanceof Blob)await loadFile(saved.blob,{persist:false,name:saved.name})}catch{if(revision===initialRevision)error.value='Could not load the last image from the shared database.'}finally{if(revision===initialRevision)loading.value=false}})
onUnmounted(()=>{revision++;document.removeEventListener('paste',paste,true)})
</script>
<template>
<div class="eyedropper-tool" :class="{'image-dropping':dropping}" @dragover="dragOver" @drop="onDrop" @dragleave="!$event.currentTarget.contains($event.relatedTarget)&&(dropping=false)">
<input ref="picker" class="sr-only" type="file" accept="image/*" aria-label="Choose eyedropper image" @change="filePicked">
<button class="eyedropper-upload" @click="picker.click()"><PhImage :size="18" />{{hasImage?'Replace image':'Choose image'}}</button><p class="tools-help">Drop an image here, or paste while this card is selected.</p>
<div v-show="hasImage" class="eyedropper-stage"><canvas ref="canvas" aria-label="Image color sampler. Hover to preview a hex color, click to save and copy it." @pointermove="sample" @pointerleave="hoverHex=''" @click="selectColor(sample($event))" /></div>
<div v-if="hasImage" class="eyedropper-current"><span class="color-swatch" :style="{background:hoverHex||selectedHex||'transparent'}"></span><code>{{hoverHex||selectedHex||'Hover to sample'}}</code><button :disabled="!(hoverHex||selectedHex)" title="Save and copy color" aria-label="Save and copy sampled hex color" @click="selectColor(hoverHex||selectedHex)"><PhCopy class="tool-action-icon" :size="16" /></button></div>
<p v-if="loading" class="tools-help" role="status">Opening image…</p><p v-if="error" class="tools-error" role="alert">{{error}}</p>

<div v-show="hoverHex" class="eyedropper-loupe" :style="loupePosition" aria-hidden="true"><canvas ref="magnifier" width="121" height="121" /><code>{{hoverHex}}</code></div>
<div v-if="history.length" class="eyedropper-history" aria-label="Recently selected hex colors"><button v-for="hex in history" :key="hex" :aria-label="`Copy color ${hex}`" :title="`Copy ${hex}`" @click="selectedHex=hex;emit('copy',hex,'Hex color')"><span class="color-swatch" :style="{background:hex}"></span><code>{{hex}}</code></button></div>
</div>
</template>
