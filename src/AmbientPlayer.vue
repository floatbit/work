<script setup>
import { settingsStorage } from './settings-storage.js'
import { ref, computed, watch, onMounted, onUnmounted } from 'vue'
import { PhCloudRain, PhPlay, PhPause, PhSpeakerHigh, PhSpeakerSlash, PhCaretUp, PhCaretDown } from '@phosphor-icons/vue'
import { AmbientAudio, ambientSounds } from './ambient-audio.js'
function stored(key,fallback){try{return settingsStorage.getItem(key)??fallback}catch{return fallback}}
function remember(key,value){try{settingsStorage.setItem(key,String(value))}catch{}}
const savedSound=stored('work-ambient-sound','storm')
const sound=ref(ambientSounds.some(s=>s.id===savedSound)?savedSound:'storm')
const savedVolume=Number(stored('work-ambient-volume','35'))
const volume=ref(Number.isFinite(savedVolume)?Math.min(100,Math.max(0,savedVolume)):35)
const expanded=ref(stored('work-ambient-expanded','true')!=='false'),playing=ref(false),busy=ref(false),error=ref('')
const engine=new AmbientAudio(),media=ref(null),wantsPlaying=ref(stored('work-ambient-playing','false')==='true'),waitingToResume=ref(false)
const selectedSound=computed(()=>ambientSounds.find(option=>option.id===sound.value))
let disposed=false
watch(wantsPlaying,value=>remember('work-ambient-playing',value))
watch(expanded,value=>remember('work-ambient-expanded',value))
watch(volume,value=>{engine.setVolume(value/100);remember('work-ambient-volume',value)})
async function start(){
  if(busy.value||disposed)return
  busy.value=true;error.value='';waitingToResume.value=false
  try{await engine.start(sound.value,volume.value/100);if(!disposed)playing.value=true}
  catch(e){if(disposed)return;playing.value=false;await engine.pause();if(e.name==='NotAllowedError'){waitingToResume.value=true}else error.value=e.message||'Could not play ambient sound.'}
  finally{busy.value=false}
}
async function toggle(){
  if(busy.value)return
  if(playing.value){wantsPlaying.value=false;waitingToResume.value=false;await engine.pause();playing.value=false;error.value=''}
  else{wantsPlaying.value=true;await start()}
}
async function changeSound(){remember('work-ambient-sound',sound.value);if(wantsPlaying.value)await start()}
function retryAfterGesture(event){if(event.isTrusted&&waitingToResume.value&&wantsPlaying.value&&!event.target.closest?.('.ambient-module'))void start()}
function mediaError(){if(!disposed&&wantsPlaying.value){playing.value=false;error.value='Could not load this recording. Try Play again.'}}
onMounted(()=>{engine.media=media.value;document.addEventListener('pointerdown',retryAfterGesture,true);document.addEventListener('keydown',retryAfterGesture,true);if(wantsPlaying.value)void start()})
onUnmounted(()=>{disposed=true;document.removeEventListener('pointerdown',retryAfterGesture,true);document.removeEventListener('keydown',retryAfterGesture,true);void engine.dispose()})
</script>
<template>
<section class="ambient-module" aria-label="Ambient sounds">
  <audio ref="media" loop preload="none" hidden @error="mediaError" />
  <header><h2><button class="module-title-toggle" :aria-expanded="expanded" aria-controls="ambient-controls" @click="expanded=!expanded"><PhCloudRain class="module-title-icon" :size="19" />Ambient sounds</button></h2><button class="ambient-eye" :aria-label="expanded?'Hide ambient controls':'Show ambient controls'" :title="expanded?'Hide ambient controls':'Show ambient controls'" :aria-expanded="expanded" aria-controls="ambient-controls" @click="expanded=!expanded"><PhCaretUp v-if="expanded" :size="17" /><PhCaretDown v-else :size="17" /></button></header>
  <div v-show="expanded" id="ambient-controls"><label class="sr-only" for="ambient-sound">Ambient sound</label><select id="ambient-sound" v-model="sound" :disabled="busy" @change="changeSound"><option v-for="option in ambientSounds" :key="option.id" :value="option.id">{{option.label}}</option></select>
  <div class="ambient-playback"><PhSpeakerSlash v-if="volume===0" :size="17" /><PhSpeakerHigh v-else :size="17" /><label for="ambient-volume" class="sr-only">Ambient volume</label><input id="ambient-volume" v-model.number="volume" type="range" min="0" max="100" step="1" :aria-valuetext="`${volume}%`"><button class="ambient-play" :disabled="busy" :aria-label="playing?'Pause ambient sound':'Play ambient sound'" :title="playing?'Pause':'Play'" @click="toggle"><PhPause v-if="playing" :size="17" weight="fill" /><PhPlay v-else :size="17" weight="fill" /></button></div></div>
  <p v-if="expanded&&selectedSound?.file" class="ambient-credit">Audio: <a :href="selectedSound.source" target="_blank" rel="noopener noreferrer">{{selectedSound.credit}}</a> · <a :href="selectedSound.licenseUrl" target="_blank" rel="noopener noreferrer">{{selectedSound.license}}</a></p>
  <p v-if="waitingToResume" class="ambient-resume" role="status">Ready to resume. Interact with the page or press Play.</p>
  <p v-if="!expanded" class="ambient-compact-status">{{selectedSound?.label}} <button :aria-label="playing?'Pause ambient sound':'Play ambient sound'" :title="playing?'Pause':'Play'" :disabled="busy" @click="toggle"><PhPause v-if="playing" :size="15" weight="fill" /><PhPlay v-else :size="15" weight="fill" /></button></p>
  <p v-if="error" class="ambient-error" role="alert">{{error}}</p><span class="sr-only" role="status">{{playing?'Ambient sound playing':'Ambient sound paused'}}</span>
</section>
</template>
