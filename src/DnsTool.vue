<script setup>
import {submitToolOnEnter} from './tools-utils.js'
import { settingsStorage } from './settings-storage.js'
import { ref, computed, watch, onUnmounted } from 'vue'
import { PhCopy, PhArrowClockwise } from '@phosphor-icons/vue'
const props=defineProps({mode:{type:String,required:true}}),emit=defineEmits(['copy','updated'])
function stored(key,fallback){try{return JSON.parse(settingsStorage.getItem(key))??fallback}catch{return fallback}}
function remember(key,value){try{settingsStorage.setItem(key,JSON.stringify(value))}catch{}}
const key=`work-tools-dns-${props.mode}`
const savedDomain=stored(key+'-domain',''),domain=ref(typeof savedDomain==='string'?savedDomain:'')
const savedType=stored(key+'-type','A'),recordType=ref(savedType==='AAAA'?'AAAA':'A'),showEmpty=ref(stored(key+'-empty',false)===true)
const savedResult=stored(key+'-result',null)
const validResult=result=>result&&typeof result.domain==='string'&&Array.isArray(result[props.mode==='propagation'?'results':'groups'])&&result[props.mode==='propagation'?'results':'groups'].every(row=>row&&Array.isArray(row.answers))
const restoredResult=validResult(savedResult)?savedResult:null
const loading=ref(false),error=ref(''),info=ref(restoredResult?.status==='in-progress'?'Saved partial results. Resume to check the remaining probes.':''),data=ref(restoredResult)
watch(data,value=>{if(validResult(value))remember(key+'-result',value)},{deep:true})
let controller,timer,resolveWait,disposed=false
watch(domain,value=>remember(key+'-domain',value))
watch(recordType,value=>remember(key+'-type',value))
watch(showEmpty,value=>remember(key+'-empty',value))
watch([data,loading,error,info,showEmpty],()=>emit('updated'),{flush:'post'})
const propagation=computed(()=>props.mode==='propagation')
const resultRows=computed(()=>data.value?.results||[])
const readyRows=computed(()=>resultRows.value.filter(row=>row.status==='finished'&&row.dns_status==='NOERROR'&&row.answers.length))
const ipSets=computed(()=>new Set(readyRows.value.map(row=>[...new Set(row.answers.map(answer=>answer.value))].sort().join('|'))).size)
const visibleGroups=computed(()=>(data.value?.groups||[]).filter(group=>showEmpty.value||group.answers.length||!['NOERROR','NXDOMAIN'].includes(group.status)))
const missingDomain=computed(()=>data.value?.groups?.find(group=>group.name===data.value.domain&&group.type==='A')?.status==='NXDOMAIN')
const checkedLabel=computed(()=>data.value?.checked_at?new Date(data.value.checked_at*1000).toLocaleString([],{month:'short',day:'numeric',hour:'numeric',minute:'2-digit'}):'')
async function api(url,options={}){const response=await fetch(url,{...options,signal:controller.signal});const result=await response.json();if(!response.ok)throw Error(result.error||'DNS check failed.');return result}
function wait(){return new Promise(resolve=>{resolveWait=resolve;timer=setTimeout(()=>{resolveWait=null;resolve()},1500)})}
async function poll(){for(let attempt=0;attempt<20&&!disposed;attempt++){await wait();if(disposed)return;data.value=await api(`/api/dns.php?mode=propagation&id=${encodeURIComponent(data.value.id)}`);if(data.value.status!=='in-progress')return}if(!disposed)info.value='Some probes are still running. Resume to fetch the remaining results.'}
async function run(){if(loading.value||!domain.value.trim())return;controller?.abort();controller=new AbortController();loading.value=true;error.value='';info.value='';data.value=null;try{if(propagation.value){data.value=await api('/api/dns.php?mode=propagation',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({domain:domain.value,type:recordType.value})});await poll()}else data.value=await api(`/api/dns.php?mode=records&domain=${encodeURIComponent(domain.value)}`)}catch(e){if(e.name!=='AbortError')error.value=e.message}finally{loading.value=false}}
async function resume(){if(loading.value||!data.value?.id)return;controller=new AbortController();loading.value=true;error.value='';info.value='';try{await poll()}catch(e){if(e.name!=='AbortError')error.value=e.message}finally{loading.value=false}}
function rowStatus(row){if(row.dns_status&&row.dns_status!=='NOERROR')return row.dns_status;if(row.status==='finished')return row.answers.length?'':'No '+data.value.type+' records';if(row.status==='in-progress')return 'Checking…';return 'Probe unavailable'}
function copyAll(){const lines=[`${data.value.domain} — ${propagation.value?data.value.type+' geographic DNS results':'DNS records'}`];if(propagation.value){for(const row of resultRows.value)lines.push(`${row.city}, ${row.country} | ${row.resolver||'Local resolver'} | ${row.answers.map(answer=>`${answer.value} (TTL ${answer.ttl}s)`).join(', ')||rowStatus(row)}`)}else for(const group of data.value.groups){lines.push(`\n${group.name} ${group.type} — ${group.status}${group.authenticated?' (DNSSEC authenticated)':''}`);for(const answer of group.answers)lines.push(`${answer.name} ${answer.ttl} IN ${answer.type} ${answer.value}`)}emit('copy',lines.join('\n'),'DNS results')}
onUnmounted(()=>{disposed=true;controller?.abort();clearTimeout(timer);resolveWait?.()})
</script>
<template>
<form class="dns-form" :class="{'dns-form-inline':propagation}" @submit.prevent="run" @keydown.enter="submitToolOnEnter"><label class="tools-field" :for="`tool-dns-${mode}`">Domain<input :id="`tool-dns-${mode}`" v-model="domain" placeholder="example.com" maxlength="2048" autocomplete="off" autocapitalize="none" spellcheck="false" :disabled="loading" required></label><div class="dns-form-actions"><select v-if="propagation" v-model="recordType" aria-label="DNS address type" :disabled="loading"><option value="A">IPv4 (A)</option><option value="AAAA">IPv6 (AAAA)</option></select></div></form><p v-if="loading" class="tools-help" role="status">Checking DNS…</p>
<p v-if="error" class="tools-error" role="alert">{{error}}</p><p v-if="info" class="tools-help" role="status">{{info}}</p>
<template v-if="data">
<div class="dns-result-heading"><strong>{{data.domain}}</strong><button v-if="propagation?resultRows.length:data.groups?.length" aria-label="Copy all DNS results" title="Copy all DNS results" @click="copyAll"><PhCopy class="tool-action-icon" :size="16" /></button></div>
<template v-if="propagation"><p v-if="readyRows.length" class="tools-help">{{readyRows.length}} locations answered · {{ipSets}} IP {{ipSets===1?'set':'sets'}}</p><p v-else-if="loading" class="tools-help" role="status">Checking probes in the US, Germany, Brazil, Singapore, Australia and South Africa…</p><ul class="dns-probe-list"><li v-for="(row,index) in resultRows" :key="index"><strong>{{row.city}}, {{row.country}}</strong><small :title="row.network">{{row.resolver||'Local resolver'}}<template v-if="row.elapsed_ms!==null"> · {{row.elapsed_ms}} ms</template></small><div v-for="(answer,answerIndex) in row.answers" :key="answerIndex" class="dns-address"><code>{{answer.value}}</code><button :aria-label="`Copy IP ${answer.value}`" title="Copy IP" @click="emit('copy',answer.value,'IP address')"><PhCopy class="tool-action-icon" :size="14" /></button><small>TTL {{answer.ttl}}s</small></div><p v-if="rowStatus(row)" class="dns-probe-status">{{rowStatus(row)}}</p></li></ul><button v-if="!loading&&data.status==='in-progress'" class="text-button" @click="resume">Resume check</button></template>
<template v-else><p v-if="missingDomain" class="tools-error">NXDOMAIN — this domain does not exist in public DNS.</p><label class="dns-show-empty"><input v-model="showEmpty" type="checkbox">Show empty record types</label><div class="dns-record-list" @toggle.capture="emit('updated')"><details v-for="(group,index) in visibleGroups" :key="group.name+':'+group.type" :open="index<3"><summary><strong>{{group.type}}</strong><span>{{group.name}}</span><small>{{group.answers.length}}</small></summary><div v-for="(answer,answerIndex) in group.answers" :key="answerIndex" class="dns-record"><small>{{answer.type}} · TTL {{answer.ttl}}s<template v-if="group.authenticated"> · DNSSEC ✓</template></small><div><code>{{answer.value}}</code><button :aria-label="`Copy ${answer.type} record ${answerIndex+1} for ${group.name}`" title="Copy record value" @click="emit('copy',answer.value,'DNS record')"><PhCopy class="tool-action-icon" :size="14" /></button></div></div><p v-if="!group.answers.length" class="tools-help">{{group.status==='NOERROR'?'No records returned':group.status}}</p></details></div><p v-if="!visibleGroups.length&&!missingDomain" class="tools-help">No records found. Enable empty types to see DNS response statuses.</p></template>
<p v-if="checkedLabel" class="dns-checked">Checked {{checkedLabel}}</p>
</template>
<p class="dns-provider-note" v-if="propagation">Real geographic probes via <a href="https://globalping.io/" target="_blank" rel="noopener noreferrer">Globalping</a>. Probe availability varies. Different answers can be normal for CDNs.</p><p v-else class="dns-provider-note">Public records via <a href="https://developers.google.com/speed/public-dns/" target="_blank" rel="noopener noreferrer">Google DNS</a>. Checks common record types, www and DMARC. DNS cannot enumerate every subdomain or DKIM selector.</p>
</template>
