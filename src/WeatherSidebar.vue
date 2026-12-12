<script setup>
import { settingsStorage } from './settings-storage.js'
import { ref, computed, onMounted, onUnmounted, nextTick, watch } from 'vue'
import { PhSun,PhMoon,PhCloudSun,PhCloudMoon,PhCloud,PhCloudRain,PhCloudFog,PhCloudSnow,PhCloudLightning,PhArrowClockwise,PhCaretUp,PhCaretDown } from '@phosphor-icons/vue'
import { weatherCondition } from './weather.js'
const data=ref(null),loading=ref(true),error=ref(''),now=ref(new Date()),hourList=ref(null),expanded=ref((()=>{try{return settingsStorage.getItem('work-weather-expanded')!=='false'}catch{return true}})())
watch(expanded,value=>{try{settingsStorage.setItem('work-weather-expanded',String(value))}catch{}})
const icons={sun:PhSun,moon:PhMoon,cloudSun:PhCloudSun,cloudMoon:PhCloudMoon,cloud:PhCloud,rain:PhCloudRain,fog:PhCloudFog,snow:PhCloudSnow,storm:PhCloudLightning}
const zone='America/New_York'
const today=computed(()=>new Intl.DateTimeFormat('en-CA',{timeZone:zone,year:'numeric',month:'2-digit',day:'2-digit'}).format(now.value))
const currentHour=computed(()=>Number(new Intl.DateTimeFormat('en',{timeZone:zone,hour:'numeric',hourCycle:'h23'}).format(now.value)))
const forecast=computed(()=>data.value?.forecast)
const current=computed(()=>forecast.value?.current ? {...weatherCondition(forecast.value.current.weather_code,!!forecast.value.current.is_day),temperature:forecast.value.current.temperature_2m}:null)
const hours=computed(()=>{
  const h=forecast.value?.hourly;if(!h)return []
  return h.time.map((time,i)=>({time,hour:Number(time.slice(11,13)),temperature:h.temperature_2m[i],chance:h.precipitation_probability[i],...weatherCondition(h.weather_code[i],!!h.is_day[i])})).filter(h=>h.time.startsWith(today.value) && h.hour>=currentHour.value)
})
const days=computed(()=>{
  const d=forecast.value?.daily;if(!d)return []
  return d.time.map((date,i)=>({date,high:d.temperature_2m_max[i],low:d.temperature_2m_min[i],chance:d.precipitation_probability_max[i],...weatherCondition(d.weather_code[i],true)})).filter(d=>d.date>today.value).slice(0,7)
})
function degree(value){return value===null||value===undefined?'—':Math.round(value)+'°'}
function hourLabel(hour){return `${hour%12||12}${hour<12?'AM':'PM'}`}
function dayLabel(date){return new Intl.DateTimeFormat('en',{weekday:'short',timeZone:zone}).format(new Date(date+'T12:00:00-05:00'))}
const updated=computed(()=>data.value?new Intl.DateTimeFormat('en',{timeZone:zone,hour:'numeric',minute:'2-digit'}).format(new Date(data.value.fetched_at*1000)):'')
let refresh,clock
async function load(){
  loading.value=true;error.value=''
  try{const response=await fetch('/api/weather.php');const result=await response.json();if(!response.ok)throw new Error(result.error);data.value=result;await nextTick();const row=hourList.value?.querySelector('[data-current="true"]');if(row)hourList.value.scrollTop=Math.max(0,row.offsetTop-(hourList.value.clientHeight-row.offsetHeight)/2)}
  catch(e){error.value=e.message||'Weather unavailable.'}finally{loading.value=false}
}
function visible(){if(document.visibilityState==='visible')void load()}
onMounted(()=>{void load();refresh=setInterval(()=>{if(document.visibilityState==='visible')void load()},900000);clock=setInterval(()=>now.value=new Date(),60000);document.addEventListener('visibilitychange',visible)})
onUnmounted(()=>{clearInterval(refresh);clearInterval(clock);document.removeEventListener('visibilitychange',visible)})
</script>
<template>
  <section class="weather-panel" :class="{'weather-collapsed':!expanded}" aria-label="Weather for Flushing, NY 11358">
    <header class="weather-heading"><button class="weather-location" :aria-expanded="expanded" :title="expanded?'Collapse weather':'Expand weather'" @click="expanded=!expanded"><strong class="weather-title"><PhCloudSun class="module-title-icon" :size="19" />Flushing, NY</strong><span v-if="expanded">11358</span><span v-else-if="current" class="weather-compact-summary" :class="current.tone" :title="data?.stale?'Saved weather':''"><component :is="icons[current.icon]" :size="19" /><b>{{degree(current.temperature)}}F</b><span>{{current.label}}</span></span><span v-else>{{loading?'Loading weather…':'Weather unavailable'}}</span></button><div class="weather-header-actions"><button v-if="expanded" class="weather-refresh" :disabled="loading" aria-label="Refresh weather" title="Refresh weather" @click="load"><PhArrowClockwise :size="15" /></button><button class="weather-refresh" :aria-label="expanded?'Collapse weather':'Expand weather'" :title="expanded?'Collapse weather':'Expand weather'" :aria-expanded="expanded" @click="expanded=!expanded"><PhCaretUp v-if="expanded" :size="17" /><PhCaretDown v-else :size="17" /></button></div></header>
    <div v-show="expanded" class="weather-content">
      <p v-if="error" class="weather-error" role="alert">{{error}}</p><p v-if="loading&&!data" class="weather-empty">Loading weather…</p>
      <template v-if="data">
        <div v-if="current" class="weather-current" :class="current.tone"><component :is="icons[current.icon]" :size="34" /><div><strong>{{degree(current.temperature)}}<span>F</span></strong><p>{{current.label}}</p></div></div>
        <div class="weather-section-title">Today · hourly</div>
        <div ref="hourList" class="weather-hours" tabindex="0" aria-label="Upcoming hours today">
          <div v-for="hour in hours" :key="hour.time" class="weather-hour" :class="[hour.tone,{'current-hour':hour.hour===currentHour}]" :data-current="hour.hour===currentHour" :title="`${hour.label}, ${hour.chance ?? '—'}% precipitation chance`"><time>{{hourLabel(hour.hour)}}</time><component :is="icons[hour.icon]" :size="17" /><span class="weather-condition">{{hour.label}}</span><strong>{{degree(hour.temperature)}}</strong></div>
        </div>
        <div class="weather-section-title weather-week-title">Next 7 days</div>
        <div class="weather-days"><div v-for="day in days" :key="day.date" class="weather-day" :class="day.tone"><time :datetime="day.date">{{dayLabel(day.date)}}</time><div class="day-condition"><component :is="icons[day.icon]" :size="17" /><span>{{day.label}}<small>{{day.chance ?? '—'}}% precip.</small></span></div><div class="day-temperatures"><strong>{{degree(day.high)}}</strong><span>{{degree(day.low)}}</span></div></div></div>
        <p class="weather-updated">{{data.stale?'Saved forecast · ':'Updated '}}{{updated}}<br><a href="https://open-meteo.com/" target="_blank" rel="noopener noreferrer">Open-Meteo</a></p>
      </template>
    </div>
  </section>
</template>
