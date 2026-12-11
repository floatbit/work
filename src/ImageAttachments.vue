<script setup>
import { ref, watch, onUnmounted, nextTick } from 'vue'
import { PhImage, PhX, PhMagnifyingGlassPlus } from '@phosphor-icons/vue'
const props=defineProps({item:{type:Object,required:true},board:{type:Number,required:true},disabled:Boolean,showPickerButton:{type:Boolean,default:true}})
const emit=defineEmits(['change','files','busy','error','order'])
const picker=ref(null), dialog=ref(null), viewing=ref(null), zoom=ref(false), previews=ref([]), uploading=ref(false), hovering=ref(false)
const accept='image/png,image/jpeg,image/gif,image/webp,image/avif'
function url(image){return `/api/attachments.php?board=${props.board}&item=${props.item.id}&id=${image.id}`}
function revoke(){for(const p of previews.value)URL.revokeObjectURL(p.url)}
watch(()=>props.item.files,files=>{revoke();previews.value=(files||[]).map(file=>({file,name:file.name,url:URL.createObjectURL(file)}))},{immediate:true,deep:true})
onUnmounted(revoke)
async function show(image,source){viewing.value={...image,url:source};zoom.value=false;await nextTick();dialog.value.showModal()}
function close(){dialog.value?.close();viewing.value=null;zoom.value=false}
async function addFiles(input){
  if(props.disabled||uploading.value)return
  const files=Array.from(input);if(!files.length)return
  if(files.some(f=>!accept.split(',').includes(f.type)||f.size>10*1024*1024)){emit('error','Choose PNG, JPEG, GIF, WebP, or AVIF images, up to 10 MB each.');return}
  if((props.item.attachments?.length||0)+(props.item.files?.length||0)+files.length>20){emit('error','Attach up to 20 images per card.');return}
  if(!props.item.id){emit('files',[...(props.item.files||[]),...files]);return}
  uploading.value=true;emit('busy',true)
  const attachments=[...(props.item.attachments||[])]
  try{
    for(const file of files){
      const body=new FormData();body.append('image',file)
      const response=await fetch(`/api/attachments.php?board=${props.board}&item=${props.item.id}`,{method:'POST',body})
      const result=await response.json();if(!response.ok)throw new Error(result.error||'Image upload failed.')
      attachments.push(result.attachment);emit('change',attachments);if(result.order)emit('order',result.order)
    }
  }catch(e){emit('error',e.message)}finally{uploading.value=false;emit('busy',false)}
}
async function remove(image){
  if(props.disabled||uploading.value||!confirm('Remove this image permanently?'))return
  uploading.value=true;emit('busy',true)
  try{const response=await fetch(`${url(image)}`,{method:'DELETE',headers:{'Content-Type':'application/json'},body:'{}'});const result=await response.json();if(!response.ok)throw new Error(result.error);emit('change',(props.item.attachments||[]).filter(a=>a.id!==image.id));if(result.order)emit('order',result.order)}
  catch(e){emit('error',e.message)}finally{uploading.value=false;emit('busy',false)}
}
function dragOver(event){if(event.dataTransfer.types.includes('Files')){event.preventDefault();event.stopPropagation();hovering.value=true}}
function drop(event){if(event.dataTransfer.types.includes('Files')){event.preventDefault();event.stopPropagation();hovering.value=false;void addFiles(event.dataTransfer.files)}}
defineExpose({addFiles,openPicker:()=>picker.value?.click()})
</script>
<template>
  <div class="image-attachments" :class="{'image-hover':hovering,'image-attachments-empty':!showPickerButton&&!item.attachments?.length&&!previews.length}" @dragover="dragOver" @dragleave="hovering=false" @drop="drop">
    <div v-if="item.attachments?.length || previews.length" class="image-thumbnails">
      <div v-for="image in item.attachments||[]" :key="image.id" class="image-thumbnail"><button type="button" class="image-open" :aria-label="`View image ${image.name}`" @click="show(image,url(image))"><img :src="url(image)" :alt="image.name" loading="lazy" draggable="false"></button><button type="button" class="image-remove" title="Remove image" :aria-label="`Remove image ${image.name}`" :disabled="disabled||uploading" @click="remove(image)"><PhX :size="12" /></button></div>
      <div v-for="(image,index) in previews" :key="index" class="image-thumbnail"><button type="button" class="image-open" :aria-label="`Preview image ${image.name}`" @click="show(image,image.url)"><img :src="image.url" :alt="image.name" draggable="false"></button><button type="button" class="image-remove" title="Remove image" :aria-label="`Remove pending image ${image.name}`" :disabled="disabled" @click="emit('files',(item.files||[]).filter((_,i)=>i!==index))"><PhX :size="12" /></button></div>
    </div>
    <input ref="picker" type="file" :accept="accept" multiple class="sr-only" tabindex="-1" aria-label="Choose images" :disabled="disabled||uploading" @change="addFiles($event.target.files);$event.target.value=''">
    <button v-if="showPickerButton" type="button" class="attach-image" :disabled="disabled||uploading" @click="picker.click()"><PhImage :size="15" />{{uploading?'Attaching…':'Add images'}}<span v-if="!item.id">or drop here</span></button>
  </div>
  <dialog ref="dialog" class="image-dialog" aria-label="Image preview" @cancel.prevent="close" @click.self="close">
    <template v-if="viewing"><header><span>{{viewing.name}}</span><div><button type="button" :aria-pressed="zoom" aria-label="Toggle actual image size" title="Toggle actual size" @click="zoom=!zoom"><PhMagnifyingGlassPlus :size="20" /></button><button type="button" aria-label="Close image preview" autofocus @click="close"><PhX :size="22" /></button></div></header><div class="image-stage" :class="{'image-actual-size':zoom}"><img :src="viewing.url" :alt="viewing.name" @click="zoom=!zoom"></div></template>
  </dialog>
</template>
