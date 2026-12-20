<script setup>
import {ref,nextTick,watch} from 'vue'
import CardActionMenu from './CardActionMenu.vue'
import {PhClipboardText,PhCheck,PhPencilSimple,PhCopy,PhTrash,PhDotsSixVertical,PhArrowUpRight,PhArrowUUpLeft} from '@phosphor-icons/vue'
const props=defineProps({item:Object,busy:Boolean,filtered:Boolean,renameKey:String,copiedId:Number,editingId:[Number,String]})
const emit=defineEmits(['rename','edit','copy','remove','visit','detach','drag','dragend','rowdrop','rowover'])
const naming=ref(false),name=ref(''),input=ref(null)
async function rename(){name.value=props.item.title;naming.value=true;await nextTick();input.value?.focus();input.value?.select()}
function save(){if(!name.value.trim())return;emit('rename',name.value.trim());naming.value=false}
watch(()=>props.renameKey,value=>{if(value===props.item.link_group)void rename()},{immediate:true})
</script>
<template>
  <div class="link-group-heading">
    <form v-if="naming" class="link-group-name-form" @submit.prevent="save"><input ref="input" v-model="name" aria-label="Group name" maxlength="100" required @keydown.esc.prevent="naming=false" @blur="save"></form>
    <h3 v-else @dblclick.stop="rename">{{item.title}}</h3>
    <CardActionMenu :title="item.title" :disabled="busy"><button @click="rename"><PhPencilSimple :size="15"/><span>Edit group name</span></button></CardActionMenu>
    <button class="drag-handle" :disabled="busy||filtered" :draggable="!busy&&!filtered" title="Drag group to reorder" aria-label="Drag group to reorder" @dragstart.stop="emit('drag',$event,{...item,_wholeGroup:true})" @dragend="emit('dragend')"><PhDotsSixVertical :size="16"/></button>
  </div>
  <div class="link-group-rows">
    <template v-for="link in item.children" :key="link.id">
    <div :id="`card-editor-${link.id}`" v-show="Number(editingId)===Number(link.id)"></div>
    <div v-show="Number(editingId)!==Number(link.id)" class="link-group-row" @dragover.stop="emit('rowover',$event,link)" @drop.stop="emit('rowdrop',$event,link)">
      <button v-if="link.link_kind==='snippet'" class="snippet-copy-target group-snippet" :title="`Copy ${link.title}`" :aria-label="`Copy snippet: ${link.title}`" @click="emit('copy',link)"><span>{{link.title}}</span><PhCheck v-if="copiedId===Number(link.id)" :size="14"/><PhClipboardText v-else :size="14"/><small v-if="copiedId===Number(link.id)" role="status">Copied</small></button>
      <a v-else :href="link.url" target="_blank" rel="noopener noreferrer" @click="emit('visit',link)" @auxclick.middle="emit('visit',link)">{{link.title}}<PhArrowUpRight :size="13"/></a>
      <CardActionMenu :title="link.title" :disabled="busy"><button @click="emit('edit',link)"><PhPencilSimple :size="15"/><span>Edit</span></button><button @click="emit('copy',link)"><PhCopy :size="15"/><span>{{link.link_kind==='snippet'?'Copy snippet':'Copy URL'}}</span></button><button @click="emit('detach',link)"><PhArrowUUpLeft :size="15"/><span>Move out of group</span></button><button @click="emit('remove',link)"><PhTrash :size="15"/><span>Delete</span></button></CardActionMenu>
      <button class="drag-handle" :disabled="busy||filtered" :draggable="!busy&&!filtered" :aria-label="`Drag ${link.title}`" title="Drag to another group or outside this card" @dragstart.stop="emit('drag',$event,link)" @dragend="emit('dragend')"><PhDotsSixVertical :size="15"/></button>
    </div>
    </template>
  </div>
</template>
