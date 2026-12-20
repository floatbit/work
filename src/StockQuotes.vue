<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue'
import { PhArrowClockwise,PhArrowUpRight,PhCaretUp,PhCaretDown,PhChartLineUp } from '@phosphor-icons/vue'
const props=defineProps({visible:{type:Boolean,default:true}})
const emit=defineEmits(['toggle'])
const quotes=ref([]),loading=ref(false),error=ref('')
const latestQuote = computed(() => Math.max(0,...quotes.value.filter(q=>q.price!==null).map(q=>q.as_of||0)))
const sessionNames={regular:'Regular',premarket:'Pre-market',afterhours:'After hours',overnight:'Overnight'}
const sessionLabel=computed(()=>{const labels=[...new Set(quotes.value.filter(q=>q.price!==null).map(q=>sessionNames[q.session]||'Regular'))];return labels.length===1?labels[0]:labels.length?'Mixed quote sessions':''})
let interval,active=true,controller
const zone='America/New_York'
function time(timestamp){return new Intl.DateTimeFormat('en',{timeZone:zone,month:'short',day:'numeric',hour:'numeric',minute:'2-digit',second:'2-digit'}).format(new Date(timestamp*1000))}
function money(value,currency){return new Intl.NumberFormat('en-US',{style:'currency',currency:currency||'USD',minimumFractionDigits:2,maximumFractionDigits:2}).format(value)}
function signed(value){return (value>=0?'+':'')+value.toFixed(2)}
async function load(){
  if(loading.value||!props.visible||document.visibilityState!=='visible')return
  loading.value=true;controller=new AbortController()
  try{const response=await fetch('/api/stocks.php',{signal:controller.signal});const result=await response.json();if(!response.ok)throw new Error(result.error||'Quotes unavailable.');if(active){quotes.value=result.quotes;error.value=''}}
  catch(e){if(active&&e.name!=='AbortError')error.value='Quotes temporarily unavailable. Retrying automatically.'}finally{loading.value=false}
}
function pageVisible(){if(document.visibilityState==='visible')void load()}
watch(()=>props.visible,value=>{if(value)void load();else controller?.abort()})
onMounted(()=>{void load();interval=setInterval(load,15000);document.addEventListener('visibilitychange',pageVisible)})
onUnmounted(()=>{active=false;controller?.abort();clearInterval(interval);document.removeEventListener('visibilitychange',pageVisible)})
</script>
<template>
  <section class="stocks-panel" aria-label="Stock quotes">
    <header><div class="stock-title-group"><strong><button class="module-title-toggle" :aria-expanded="visible" @click="emit('toggle')"><PhChartLineUp class="module-title-icon" :size="19" />Stocks</button></strong><span v-if="visible">Checks every 15s</span></div><div class="stock-header-actions"><button v-if="visible" :disabled="loading" aria-label="Refresh stock quotes" title="Refresh quotes" @click="load"><PhArrowClockwise :size="15" /></button><button :aria-label="visible?'Hide stock quotes':'Show stock quotes'" :title="visible?'Hide stocks':'Show stocks'" :aria-expanded="visible" @click="emit('toggle')"><PhCaretUp v-if="visible" :size="17" /><PhCaretDown v-else :size="17" /></button></div></header>
    <template v-if="visible">
    <p v-if="error" class="stock-error" role="status">{{error}}</p><p v-if="loading&&!quotes.length" class="stock-empty">Loading quotes…</p>
    <div class="stock-grid"><a v-for="quote in quotes" :key="quote.symbol" :href="`https://finance.yahoo.com/quote/${quote.symbol}/`" target="_blank" rel="noopener noreferrer" class="stock-quote" :title="[quote.name||quote.symbol,quote.as_of ? time(quote.as_of) : '',sessionNames[quote.session]||''].filter(Boolean).join(' · ')"><div class="stock-symbol">{{quote.symbol}}<PhArrowUpRight :size="12" /></div><template v-if="quote.price!==null"><strong class="stock-price">{{money(quote.price,quote.currency)}}</strong><span v-if="quote.percent!==null" class="stock-change" :class="quote.change>=0?'gain':'loss'">{{signed(quote.change)}} ({{signed(quote.percent)}}%)</span><small v-if="quote.session!=='regular'&&quote.regular_percent!==null" class="stock-day-change">Regular {{signed(quote.regular_change)}} ({{signed(quote.regular_percent)}}%)</small><small v-if="quote.stale" class="stock-error">Saved quote · retrying</small></template><span v-else class="stock-error">Unavailable</span></a></div>
    <footer><div v-if="latestQuote" class="stock-shared-meta"><time :datetime="new Date(latestQuote*1000).toISOString()">Latest quote {{time(latestQuote)}}</time><span v-if="sessionLabel">{{sessionLabel}}</span></div><div>Prices may be delayed · <a href="https://finance.yahoo.com/" target="_blank" rel="noopener noreferrer">Yahoo Finance</a></div></footer>
    </template>
  </section>
</template>
