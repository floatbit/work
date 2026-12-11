<script setup>
import { ref } from 'vue'
const props=defineProps({label:String,width:Number,defaultWidth:Number,min:{type:Number,default:220},max:{type:Number,default:10000}})
const emit=defineEmits(['resize'])
const dragging=ref(false)
let startX=0,startWidth=0
function setWidth(value){emit('resize',Math.min(props.max,Math.max(props.min,Math.round(value))))}
function start(event){if(event.button!==0)return;event.preventDefault();startX=event.clientX;startWidth=props.width;dragging.value=true;event.currentTarget.setPointerCapture(event.pointerId)}
function move(event){if(dragging.value)setWidth(startWidth+event.clientX-startX)}
function finish(){dragging.value=false}
function key(event){let value;if(event.key==='ArrowRight')value=props.width+(event.shiftKey?50:10);else if(event.key==='ArrowLeft')value=props.width-(event.shiftKey?50:10);else if(event.key==='Home')value=props.min;else return;event.preventDefault();setWidth(value)}
</script>
<template><div class="column-resize-handle" :class="{'is-resizing':dragging}" role="separator" tabindex="0" aria-orientation="vertical" :aria-label="`Resize ${label} column`" :aria-valuemin="min" :aria-valuemax="max" :aria-valuenow="width" :aria-valuetext="`${width} pixels`" title="Drag to resize · Arrow keys adjust · Double-click resets" @pointerdown="start" @pointermove="move" @pointerup="finish" @pointercancel="finish" @lostpointercapture="finish" @keydown="key" @dblclick="setWidth(defaultWidth)"><span></span></div></template>
