<script setup>
import { settingsStorage } from './settings-storage.js'
import { ref, computed, nextTick, onMounted, onUnmounted, watch } from 'vue'
import { fitColumnWidths, resizeColumnPair } from './column-widths.js'
import ColumnResizeHandle from './ColumnResizeHandle.vue'
import ToolsModal from './ToolsModal.vue'
import AmbientPlayer from './AmbientPlayer.vue'
import Scratchpad from './Scratchpad.vue'
import TimeColumn from './TimeColumn.vue'
import WeatherSidebar from './WeatherSidebar.vue'
import StockQuotes from './StockQuotes.vue'
import ImageAttachments from './ImageAttachments.vue'
import CardActionMenu from './CardActionMenu.vue'
import LinkGroupCard from './LinkGroupCard.vue'
import AddLinkMenu from './AddLinkMenu.vue'
import TrashModal from './TrashModal.vue'
import { themes, resolveTheme, applyTheme } from './themes.js'
import { renderMarkdown } from './markdown.js'
import MarkdownEditor from './MarkdownEditor.vue'
import { pastedUrl } from './paste-url.js'
import { PhClipboardText, PhCheck, PhNote, PhArrowUpRight, PhPlus, PhX, PhMagnifyingGlass, PhDotsSixVertical, PhClock, PhWrench, PhHouse, PhPencilSimple, PhTrash, PhPalette, PhArrowElbowDownLeft, PhTag, PhImage, PhPushPin, PhCopy, PhCaretUp, PhCaretDown, PhArchive, PhArrowUUpLeft, PhArrowsOutSimple, PhArrowsInSimple } from '@phosphor-icons/vue'
const columns = [{ type: 'todo', name: 'To-dos', icon: PhCheck }, { type: 'note', name: 'Notes', icon: PhNote }, { type: 'link', name: 'Links & Snippets', icon: PhArrowUpRight }]
const mobileTabs=['dashboard','todo','note','link','alarms','tools']
let savedMobileTab='todo'
try { const saved=localStorage.getItem('work-mobile-tab');if(mobileTabs.includes(saved))savedMobileTab=saved } catch {}
const mobileView = ref(savedMobileTab)
const toolsVisible=ref(savedMobileTab==='tools' && window.matchMedia('(max-width:720px)').matches)
let previousMobileView=savedMobileTab==='tools'?'todo':savedMobileTab
watch(mobileView,view=>{if(window.matchMedia('(max-width:720px)').matches)try{localStorage.setItem('work-mobile-tab',view)}catch{}})
function showTools(){if(mobileView.value!=='tools')previousMobileView=mobileView.value;toolsVisible.value=true;mobileView.value='tools'}
function hideTools(){toolsVisible.value=false;if(mobileView.value==='tools')mobileView.value=previousMobileView}
function toggleTools(){if(toolsVisible.value)hideTools();else showTools()}
function selectMobileView(view){hideTools();mobileView.value=view}
const items = ref([]), search = ref(''), hideDone = ref(stored('work-hide-completed')==='true'), loading = ref(true), busy = ref(false), error = ref(''), status = ref(''), forms = ref({}), dragged = ref(null), over = ref(null)
const defaultColumnWidths={info:250,todo:420,note:420,link:300,time:220}
const columnWidths=ref((()=>{let saved={};try{saved=JSON.parse(stored('work-column-widths')||'{}')}catch{}return Object.fromEntries(Object.entries(defaultColumnWidths).map(([key,value])=>[key,Number.isFinite(saved?.[key])?Math.min(10000,Math.max(220,saved[key])):value]))})())
watch(columnWidths,value=>{if(!fittingColumns)remember('work-column-widths',JSON.stringify(value))},{deep:true,flush:'sync'})
const columnWidthStyles=computed(()=>Object.fromEntries(Object.entries(columnWidths.value).map(([key,value])=>[`--column-${key}-width`,`${value}px`])))
const columnLayout=ref(null),columnsFit=ref(false)
let columnLayoutObserver, fittingColumns=false
function fitColumns(){
  if(!columnLayout.value||!window.matchMedia('(min-width:1100px)').matches)return
  const gap=parseFloat(getComputedStyle(columnLayout.value).columnGap)||18
  const budget=Math.floor(columnLayout.value.clientWidth)-Math.round(gap*4)
  columnsFit.value=budget>=1100
  fittingColumns=true
  try{columnWidths.value=fitColumnWidths(columnWidths.value,budget)}finally{fittingColumns=false}
}
function resizeColumn(key,width){columnWidths.value=resizeColumnPair(columnWidths.value,key,width)}
function columnMaximum(key){const keys=['info','todo','note','link','time'];return columnWidths.value[key]+columnWidths.value[keys[keys.indexOf(key)+1]]-220}
onMounted(()=>{columnLayoutObserver=new ResizeObserver(fitColumns);if(columnLayout.value)columnLayoutObserver.observe(columnLayout.value);fitColumns()})
onUnmounted(()=>columnLayoutObserver?.disconnect())
const fullScreenNote=ref(false),trashRef=ref(null),toolsRef=ref(null)
const undoCards=ref((()=>{try{return JSON.parse(stored('work-undo-cards')||'[]').filter(x=>x.expires>Date.now())}catch{return []}})())
watch(undoCards,value=>remember('work-undo-cards',JSON.stringify(value)),{deep:true})
const undoToastVisible=ref(false)
let undoToastTimer
function showUndoToast(){clearTimeout(undoToastTimer);undoToastVisible.value=true;undoToastTimer=setTimeout(()=>{undoToastVisible.value=false},2000)}
onUnmounted(()=>clearTimeout(undoToastTimer))
watch(fullScreenNote,async value=>{await nextTick();const dialog=document.querySelector('#fullscreen-note');if(value){dialog?.showModal();document.querySelector('#title-note')?.focus()}else dialog?.close()})
async function undoDelete(){
  const entry=undoCards.value.at(-1);if(!entry||busy.value)return
  busy.value=true;error.value=''
  try{const r=await fetch(`/api/index.php?board=${entry.board}&id=${entry.id}`,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action:'restore',token:entry.token})});const data=await r.json();if(!r.ok)throw Error(data.error);if(activeBoard.value===entry.board)items.value.push(data.item);else{const board=boards.value.find(b=>Number(b.id)===entry.board);if(board&&data.item.type==='todo'&&!Number(data.item.completed))board.todo_count=Number(board.todo_count||0)+1}undoCards.value.pop();undoToastVisible.value=false;status.value='Card restored'}catch(e){error.value=e.message}finally{busy.value=false}
}
async function toggleStep(item,index){
  if(busy.value)return;busy.value=true;error.value=''
  const checklist=item.checklist.map((step,i)=>({...step,done:i===index?!step.done:step.done}))
  try{const {item:updated}=await request('PATCH',{checklist},item.id);Object.assign(item,updated);if(forms.value.todo?.id===item.id)forms.value.todo.checklist=checklist.map(x=>({...x}))}catch(e){error.value=e.message}finally{busy.value=false}
}
const expandedNotes=ref(new Set((()=>{try{const ids=JSON.parse(stored('work-expanded-notes')||'[]');return Array.isArray(ids)?ids.filter(id=>Number.isSafeInteger(id)&&id>0):[]}catch{return []}})()))
watch(hideDone,value=>remember('work-hide-completed',String(value)))
const showArchived=ref(stored('work-show-archived')==='true')
watch(showArchived,value=>remember('work-show-archived',String(value)))
function toggleNoteDescription(item) {const id=Number(item.id);if(expandedNotes.value.has(id))expandedNotes.value.delete(id);else expandedNotes.value.add(id);remember('work-expanded-notes',JSON.stringify([...expandedNotes.value]))}
const copiedSnippet=ref(null)
let snippetCopyTimer
async function copySnippet(item){
  try{await navigator.clipboard.writeText(item.content||'');copiedSnippet.value=Number(item.id);status.value='Snippet copied';clearTimeout(snippetCopyTimer);snippetCopyTimer=setTimeout(()=>copiedSnippet.value=null,2000)}catch{error.value='Could not copy this snippet. Check clipboard permissions for this site.'}
}
async function copyUrl(item) {
  if(item.link_kind==='snippet'){await copySnippet(item);return}
  try{await navigator.clipboard.writeText(item.url||'');status.value='Link URL copied'}
  catch{error.value='Could not copy this URL. Check clipboard permissions for this site.'}
}
const clock = ref(new Date())
const dateLabel = computed(() => new Intl.DateTimeFormat('en', { weekday: 'long', month: 'long', day: 'numeric' }).format(clock.value))
const timeLabel = computed(() => new Intl.DateTimeFormat('en', { hour: 'numeric', minute: '2-digit', hour12: true }).format(clock.value))
let clockInterval
onMounted(() => { clockInterval = setInterval(() => clock.value = new Date(), 1000) })
onUnmounted(() => {clearInterval(clockInterval);clearTimeout(snippetCopyTimer)})
const boards = ref([]), activeBoard = ref(1), boardForm = ref(false), boardName = ref('')
const dropColumn=ref(null)
const linkDropMode=ref(null),renameGroupKey=ref(null)
const drafts = new Map()
let linkClickQueue=Promise.resolve(), linkClickVersion=0
const imageRefs = new Map(), imageOver = ref(null)
function applyOrder(type, ids) {
  const positions=new Map(ids.map((id,index)=>[Number(id),index]));for(const item of items.value)if(item.type===type&&positions.has(Number(item.id)))item.position=positions.get(Number(item.id))
}
function floatLink(item) {
  if(item.link_group)return
  const board=activeBoard.value, version=++linkClickVersion
  const peers=ordered('link').filter(x=>x.id!==item.id),same=peers.filter(x=>!!Number(x.pinned)===!!Number(item.pinned)),other=peers.filter(x=>!!Number(x.pinned)!==!!Number(item.pinned))
  applyOrder('link',Number(item.pinned)?[item.id,...same.map(x=>x.id),...other.map(x=>x.id)]:[...other.map(x=>x.id),item.id,...same.map(x=>x.id)])
  linkClickQueue=linkClickQueue.then(async()=>{
    try {
      const response=await fetch(`/api/index.php?board=${board}&id=${item.id}`,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action:'float'}),keepalive:true})
      const result=await response.json();if(!response.ok)throw new Error(result.error)
      if(activeBoard.value===board&&version===linkClickVersion)applyOrder('link',result.order)
    }catch(e){if(activeBoard.value===board){error.value=e.message||'Could not save link order.'}}
  })
}
function updateImages(item, attachments) {
  item.attachments=attachments
  const card=items.value.find(x=>Number(x.id)===Number(item.id));if(card)card.attachments=attachments
  const draft=forms.value[item.type];if(draft&&Number(draft.id)===Number(item.id))draft.attachments=attachments
}
const tagInput = ref({ todo: '', note: '', link: '' }), tagFilter = ref({ todo: '', note: '', link: '' }), recentTags = ref([])
const allTags = type => [...new Map(items.value.filter(x => x.type === type).flatMap(x => x.tags || []).map(t => [t.toLowerCase(), t])).values()].sort((a, b) => a.localeCompare(b))
const suggestedTags = type => recentTags.value.filter(tag => !forms.value[type]?.tags?.some(t => t.toLowerCase() === tag.toLowerCase()) && tag.toLowerCase().includes(tagInput.value[type].trim().toLowerCase()))
function addTag(type, value = tagInput.value[type]) {
  const draft = forms.value[type]
  const columnScroll=document.querySelector(`.${type} .column-body`)
  const savedScroll=columnScroll?.scrollTop||0
  if (!draft) return
  const valueText = value.trim()
  if (!valueText) return
  if (valueText.length > 40 || draft.tags.length >= 20) { error.value = 'Use up to 20 tags, each up to 40 characters.'; return }
  const tag = recentTags.value.find(t => t.toLowerCase() === valueText.toLowerCase()) || valueText
  if (!draft.tags.some(t => t.toLowerCase() === tag.toLowerCase())) draft.tags.push(tag)
  tagInput.value[type] = ''
}
function tagKey(event, type) {
  if (event.key === 'Enter' || event.key === ',') { event.preventDefault(); event.stopPropagation(); addTag(type) }
}
const currentBoard = computed(() => boards.value.find(b => Number(b.id) === activeBoard.value)?.name || 'My board')
function stored(key) { try { return settingsStorage.getItem(key) } catch { return null } }
function remember(key, value) { try { settingsStorage.setItem(key, value) } catch { /* Storage can be disabled. */ } }
const showStocks=ref(stored('work-show-stocks')!=='false')
watch(showStocks,value=>remember('work-show-stocks',String(value)))
const theme = ref(resolveTheme(stored('work-theme'),window.matchMedia('(prefers-color-scheme: dark)').matches))
watch(theme, value => { applyTheme(value); remember('work-theme', value); nextTick(fitColumns) }, { immediate: true })
function boardLabel(board) {
  const count=Number(board.id)===activeBoard.value&&!loading.value?items.value.filter(x=>x.type==='todo'&&!Number(x.completed)).length:Number(board.todo_count||0)
  return count?`${board.name} (${count})`:board.name
}
watch(()=>items.value.filter(x=>x.type==='todo'&&!Number(x.completed)).length,count=>{if(!loading.value){const board=boards.value.find(b=>Number(b.id)===activeBoard.value);if(board)board.todo_count=count}})
async function copyNote(item) {
  try{await navigator.clipboard.writeText(item.content||'');status.value='Note description copied'}
  catch{error.value='Could not copy this note. Check clipboard permissions for this site.'}
}
function selectBoard(event) {
  const value=event.target.value
  if(value==='tools'){event.target.value=String(activeBoard.value);void toolsRef.value?.open()}
  else if(value==='trash'){event.target.value=String(activeBoard.value);void trashRef.value?.open()}
  else if(value==='new'){event.target.value=String(activeBoard.value);void showBoardForm()}
  else void switchBoard(value)
}
function restoredFromTrash(item) {
  undoCards.value=undoCards.value.filter(entry=>Number(entry.id)!==Number(item.id))
  if(Number(item.board_id)===Number(activeBoard.value)) {
    if(!items.value.some(entry=>Number(entry.id)===Number(item.id)))items.value.push(item)
  }else if(item.type==='todo'&&!Number(item.completed)){
    const board=boards.value.find(board=>Number(board.id)===Number(item.board_id));if(board)board.todo_count=Number(board.todo_count||0)+1
  }
  status.value='Item restored'
}
async function showBoardForm() { boardForm.value = true; await nextTick(); document.querySelector('#board-name')?.focus() }
async function switchBoard(id) {
  if (busy.value || loading.value || Number(id) === activeBoard.value) return
  drafts.set(activeBoard.value, forms.value)
  tagInput.value = { todo: '', note: '', link: '' }; tagFilter.value = { todo: '', note: '', link: '' }
  activeBoard.value = Number(id); forms.value = drafts.get(activeBoard.value) || {}
  remember('work-board', String(id)); items.value = []; search.value = ''; status.value = ''; dragged.value = null; over.value = null
  await load()
}
async function createBoard() {
  if (busy.value || !boardName.value.trim()) return
  busy.value = true; error.value = ''
  try {
    const { board } = await request('POST', { name: boardName.value }, null, 'boards')
    boards.value.push(board); boardForm.value = false; boardName.value = ''; busy.value = false
    await switchBoard(board.id)
  } catch (e) { error.value = e.message } finally { busy.value = false }
}
async function initialize() {
  try {
    boards.value = (await request('GET', null, null, 'boards')).boards
    const saved = Number(stored('work-board'))
    if (boards.value.some(b => Number(b.id) === saved)) activeBoard.value = saved
    await load()
  } catch (e) { loading.value = false; error.value = e.message }
}
const ordered = type => items.value.filter(x => x.type === type).sort((a, b) => Number(b.pinned) - Number(a.pinned) || Number(a.position) - Number(b.position) || Number(a.id) - Number(b.id))
const visible = type => ordered(type).filter(x => [x.title, x.content, x.url, ...(x.tags || [])].join(' ').toLowerCase().includes(search.value.toLowerCase()) && (!tagFilter.value[type] || (x.tags || []).some(t => t.toLowerCase() === tagFilter.value[type].toLowerCase())))
const isFiltered = type => !!search.value || !!tagFilter.value[type]
const availableLinkGroups=computed(()=>[...new Map(ordered('link').filter(x=>x.link_group).map(x=>[x.link_group,{id:x.link_group,name:x.link_group_name||'New group'}])).values()])
function linkCards() {
  const matches=visible('link'),seen=new Set(),cards=[]
  for(const link of ordered('link')) {
    if(!link.link_group){if(matches.includes(link))cards.push(link);continue}
    if(seen.has(link.link_group))continue
    seen.add(link.link_group)
    const children=ordered('link').filter(x=>x.link_group===link.link_group)
    const nameMatch=(link.link_group_name||'').toLowerCase().includes(search.value.toLowerCase())
    const shown=children.filter(x=>matches.includes(x)||(nameMatch&&(!tagFilter.value.link||(x.tags||[]).includes(tagFilter.value.link))))
    if(shown.length)cards.push({...link,title:link.link_group_name||'New group',children:shown})
  }
  return cards
}
async function linkGroupAction(action,item,extra={}) {
  if(busy.value)return
  busy.value=true;error.value=''
  try {
    const result=await request('POST',{action,...extra},item.id)
    items.value=[...items.value.filter(x=>x.type!=='link'),...result.items]
    status.value='Link group saved'
    return result
  }catch(e){error.value=e.message}finally{busy.value=false}
}
function cardGroups(type) {
  const cards=type==='link'?linkCards():visible(type)
  const secondary=item=>type==='todo'?!!Number(item.completed):type==='note'?!!Number(item.archived):false
  const groups=[{id:'active',cards:cards.filter(item=>!secondary(item)),open:true}]
  if(type!=='link')groups.push({id:'inactive',label:type==='todo'?'Completed':'Archived',cards:cards.filter(secondary),open:type==='todo'?!hideDone.value:showArchived.value})
  return groups
}
function toggleInactive(type) { if(type==='todo')hideDone.value=!hideDone.value;else showArchived.value=!showArchived.value }
async function toggleArchive(item) {
  if(busy.value)return
  busy.value=true;error.value=''
  try {
    const result=await request('POST',{action:'archive',archived:!Number(item.archived)},item.id)
    Object.assign(item,result.item);applyOrder('note',result.order)
    status.value=Number(item.archived)?'Note archived':'Note restored'
  }catch(e){error.value=e.message}finally{busy.value=false}
}
async function request(method = 'GET', data, id, resource) {
  const params = new URLSearchParams(resource ? { resource } : { board: String(activeBoard.value) })
  if (id) params.set('id', id)
  const response = await fetch(`/api/index.php?${params}`, { method, headers: { 'Content-Type': 'application/json' }, ...(data ? { body: JSON.stringify(data) } : {}) })
  const result = await response.json()
  if (!response.ok) throw new Error(result.error || 'Could not save your changes.')
  return result
}
async function load() {
  loading.value = true; error.value = ''
  try { const result = await request(); items.value = result.items; recentTags.value = result.recent_tags || [] } catch (e) { error.value = e.message } finally { loading.value = false }
}
async function toggleMarkdownTask(event,item){
  const input=event.target
  if(!input.matches('input[data-task-line]'))return
  if(busy.value)return
  const checked=input.checked
  busy.value=true;error.value=''
  try {
    const result=await request('POST',{action:'markdown-task',line:Number(input.dataset.taskLine),checked,expected_content:item.content},item.id)
    Object.assign(item,result.item);status.value='Checkbox saved'
  }catch(e){input.checked=!checked;error.value=e.message}finally{busy.value=false}
}
function editOnDoubleClick(event,item) {
  if (!['todo','note'].includes(item.type) || busy.value || loading.value) return
  if (event.target.closest('a,button,input,textarea,select,label,dialog,[contenteditable="true"],[role="button"]')) return
  event.preventDefault()
  if(item.type==='note'){toggleNoteDescription(item);return}
  if (forms.value[item.type]?.id === item.id) {
    document.querySelector(`#title-${item.type}`)?.focus()
    return
  }
  void open(item.type,item)
}
async function open(type, item = null, fullscreen = false, linkKind = 'url') {
  if (busy.value) return
  if (forms.value[type] && !window.confirm('Discard the open draft in this column?')) return
  if(type==='note')fullScreenNote.value=fullscreen
  forms.value[type] = item ? { ...item, checklist:(item.checklist||[]).map(x=>({...x})), tags: [...(item.tags || [])] } : { checklist:[], files: [], attachments: [], tags: [], type, link_kind:linkKind,link_group:null, title: '', content: '', url: '', due_date: '', completed: 0 }
  tagInput.value[type] = ''
  await nextTick(); document.querySelector(`#title-${type}`)?.focus({preventScroll:!!item})
}
function cancel(type) { if (!busy.value) {delete forms.value[type];if(type==='note')fullScreenNote.value=false} }
async function save(type) {
  if (busy.value) return
  const draft = forms.value[type]
  const columnScroll=document.querySelector(`.${type} .column-body`)
  const savedScroll=columnScroll?.scrollTop||0
  if (tagInput.value[type].trim()) { addTag(type); if (tagInput.value[type].trim()) return }
  busy.value = true; error.value = ''; status.value = ''
  try {
    const { item, recent_tags, order } = await request(draft.id ? 'PATCH' : 'POST', draft, draft.id)
    recentTags.value = recent_tags || []
    const index = items.value.findIndex(x => Number(x.id) === Number(item.id))
    if (index < 0) items.value.push(item); else items.value[index] = item
    if(order)applyOrder(type,order)
    // Save the card first, then upload any draft images to its real ID.
    const pending=[...(draft.files||[])];draft.id=item.id;draft.attachments=item.attachments;draft.files=pending
    while(draft.files.length){
      const body=new FormData();body.append('image',draft.files[0])
      const response=await fetch(`/api/attachments.php?board=${activeBoard.value}&item=${item.id}`,{method:'POST',body})
      const result=await response.json();if(!response.ok)throw new Error(result.error||'The card was saved, but its image could not be attached. Try saving again.')
      if(result.order)applyOrder(type,result.order)
      item.attachments.push(result.attachment);draft.attachments=item.attachments;draft.files=draft.files.slice(1)
    }
    delete forms.value[type]; if(type==='note')fullScreenNote.value=false; status.value = 'Saved just now'; busy.value = false
    await nextTick(); document.querySelector(`#add-${type}`)?.focus({preventScroll:true})
    if(type==='note'&&columnScroll)columnScroll.scrollTop=savedScroll
  } catch (e) { error.value = e.message } finally { busy.value = false }
}
async function togglePin(item) {
  if(busy.value)return
  busy.value=true;error.value=''
  try{const result=await request('POST',{action:'pin',pinned:!Number(item.pinned)},item.id);Object.assign(item,result.item);applyOrder(item.type,result.order);if(forms.value[item.type]?.id===item.id)forms.value[item.type].pinned=item.pinned;status.value=Number(item.pinned)?'Card pinned':'Card unpinned'}
  catch(e){error.value=e.message}finally{busy.value=false}
}
async function toggle(item) {
  if (busy.value) return
  busy.value = true; error.value = ''
  try { const { item: updated } = await request('PATCH', { completed: Number(item.completed) ? 0 : 1 }, item.id); Object.assign(item, updated); status.value = 'Saved just now' }
  catch (e) { error.value = e.message } finally { busy.value = false }
}
async function remove(deleted) {
  if (busy.value) return
  busy.value = true; error.value = ''
  try { const result=await request('DELETE', {}, deleted.id);undoCards.value.push({id:deleted.id,board:activeBoard.value,title:deleted.title,token:result.token,expires:Date.now()+30*86400000}); items.value = items.value.filter(x => x.id !== deleted.id); showUndoToast(); status.value = 'Card moved to Trash' }
  catch (e) { error.value = e.message } finally { busy.value = false }
}
function startDrag(event, item) {
  if (busy.value || (item.type==='link' && isFiltered(item.type))) { event.preventDefault(); return }
  dragged.value = item; event.dataTransfer.effectAllowed = 'move'; event.dataTransfer.setData('text/plain', String(item.id))
}
function canMoveTo(type) { return dragged.value && ['todo','note'].includes(dragged.value.type) && ['todo','note'].includes(type) }
function columnDragOver(event,type) {
  if(!busy.value&&type==='link'&&dragged.value?.type==='link'){event.preventDefault();event.dataTransfer.dropEffect='move';dropColumn.value='link';return}
  if(!busy.value && canMoveTo(type) && dragged.value.type!==type){event.preventDefault();event.dataTransfer.dropEffect='move';dropColumn.value=type}
}
async function moveCard(source,type) {
  if(busy.value||source.type===type||!['todo','note'].includes(source.type)||!['todo','note'].includes(type))return
  busy.value=true;error.value=''
  try {
    const result=await request('POST',{action:'move',target_type:type},source.id)
    Object.assign(source,result.item);applyOrder(type,result.order)
    status.value=`Moved to ${type==='todo'?'To-dos':'Notes'}`
    const draft=forms.value[type==='todo'?'note':'todo'];if(draft&&Number(draft.id)===Number(source.id))delete forms.value[draft.type]
  }catch(e){error.value=e.message}finally{busy.value=false}
}
async function columnDrop(event,type) {
  const source=dragged.value;dropColumn.value=null;dragged.value=null;over.value=null
  if(type==='link'&&source?.type==='link'&&source.link_group&&!source._wholeGroup){event.preventDefault();await linkGroupAction('link-ungroup',source);return}
  if(source&&source.type!==type){event.preventDefault();await moveCard(source,type)}
}
function dragOver(event, item) {
  if(dragged.value?.type==='link'&&item.type==='link'&&!busy.value&&dragged.value.id!==item.id){
    event.preventDefault();event.stopPropagation();event.dataTransfer.dropEffect='move';over.value=item.id
    const rect=event.currentTarget.getBoundingClientRect(),y=event.clientY-rect.top
    linkDropMode.value=dragged.value._wholeGroup?'reorder':y<Math.min(10,rect.height*.25)?'before':y>rect.height-Math.min(10,rect.height*.25)?'after':'group'
    return
  }
  if(event.dataTransfer.types.includes('Files')) {
    if(item.type!=='link'&&!busy.value){event.preventDefault();event.dataTransfer.dropEffect='copy';imageOver.value=item.id}
    return
  }
  if(canMoveTo(item.type)&&dragged.value.type!==item.type&&!busy.value){event.preventDefault();event.dataTransfer.dropEffect='move';dropColumn.value=item.type;return}
  if (dragged.value?.type === item.type && !busy.value) { event.preventDefault(); event.dataTransfer.dropEffect = 'move'; over.value = item.id }
}
async function drop(event, target) {
  event.preventDefault()
  if(event.dataTransfer.types.includes('Files')){imageOver.value=null;if(target.type!=='link')await imageRefs.get(target.id)?.addFiles(event.dataTransfer.files);return}
  const source = dragged.value;let mode=linkDropMode.value
  if(source?.type==='link'&&target.type==='link'&&!source._wholeGroup){const rect=event.currentTarget.getBoundingClientRect(),y=event.clientY-rect.top;mode=target.children&&event.currentTarget.classList.contains('link-group-row')?'group':y<Math.min(10,rect.height*.25)?'before':y>rect.height-Math.min(10,rect.height*.25)?'after':'group';if(source.link_group&&source.link_group===target.link_group&&!target.children)mode='within'}
  dragged.value = null; over.value = null;dropColumn.value=null;linkDropMode.value=null
  if(source&&source.type!==target.type){await moveCard(source,target.type);return}
  if (!source || source.type !== target.type || source.id === target.id || busy.value || isFiltered(source.type)) return
  if(source.type==='link') {
    if(mode==='group'&&!source._wholeGroup){
      if(source.link_group&&source.link_group===target.link_group)return
      const result=await linkGroupAction('link-group',source,{target:target.id})
      if(result&&!target.link_group)renameGroupKey.value=result.group
      return
    }
    // Reordering moves a group as one block; a row dragged out becomes standalone.
    if(mode!=='within'&&source.link_group&&!source._wholeGroup){await linkGroupAction('link-ungroup',source);if(error.value)return}
    const list=ordered('link'),moving=source._wholeGroup?list.filter(x=>x.link_group===source.link_group):list.filter(x=>Number(x.id)===Number(source.id))
    const rest=list.filter(x=>!moving.includes(x)),targets=rest.filter(x=>mode!=='within'&&target.link_group?x.link_group===target.link_group:Number(x.id)===Number(target.id))
    if(!targets.length)return
    const index=mode==='after'?rest.indexOf(targets.at(-1))+1:rest.indexOf(targets[0])
    rest.splice(index,0,...moving);rest.sort((a,b)=>Number(b.pinned)-Number(a.pinned));await persistOrder('link',rest);return
  }
  if(!!Number(source.pinned)!==!!Number(target.pinned)){status.value='Reorder cards within the pinned or unpinned group.';return}
  const list = ordered(source.type); const from = list.findIndex(x => x.id === source.id), to = list.findIndex(x => x.id === target.id)
  list.splice(from, 1); list.splice(to, 0, source)
  await persistOrder(source.type, list)
}
async function persistOrder(type, list) {
  const before = items.value.map(x => ({ ...x }))
  list.forEach((x, i) => x.position = i); busy.value = true; error.value = ''
  try { await request('POST', { action: 'reorder', type, ids: list.map(x => Number(x.id)) }); status.value = 'Order saved' }
  catch (e) { items.value = before; error.value = e.message } finally { busy.value = false }
}
async function move(item, offset) {
  const list = ordered(item.type), i = list.findIndex(x => x.id === item.id), j = i + offset
  if (j < 0 || j >= list.length || busy.value || isFiltered(item.type) || !!Number(list[j].pinned)!==!!Number(item.pinned)) return
  ;[list[i], list[j]] = [list[j], list[i]]; await persistOrder(item.type, list)
}
function hostname(url) { try { return new URL(url).hostname.replace(/^www\./, '') } catch { return url } }
function dueLabel(value) { return new Intl.DateTimeFormat('en', { month: 'short', day: 'numeric' }).format(new Date(value + 'T12:00:00')) }
function overdue(item) { return item.due_date && !Number(item.completed) && item.due_date < new Date().getFullYear() + '-' + String(new Date().getMonth()+1).padStart(2,'0') + '-' + String(new Date().getDate()).padStart(2,'0') }

function capturePastedUrl(event) {
  if(event.defaultPrevented || busy.value || loading.value || boardForm.value || Object.keys(forms.value).length || document.querySelector('dialog[open],.time-form'))return
  const target=event.target
  if(target instanceof HTMLElement && (target.isContentEditable || target.closest('input,textarea,select,[contenteditable="true"],[role="textbox"]')))return
  const url=pastedUrl(event.clipboardData?.getData('text/plain')||'')
  if(!url)return
  event.preventDefault()
  void open('link').then(()=>{forms.value.link.url=url;document.querySelector('#title-link')?.focus()})
}
onMounted(()=>document.addEventListener('paste',capturePastedUrl))
onUnmounted(()=>document.removeEventListener('paste',capturePastedUrl))
function keyboardShortcut(event) {
  if(event.defaultPrevented || event.repeat || event.isComposing || (fullScreenNote.value || document.querySelector('dialog[open]')))return
  const target=event.target
  const typing=target instanceof HTMLElement && (target.isContentEditable || !!target.closest('input,textarea,select,[contenteditable="true"],[role="textbox"]'))
  const searchShortcut=(event.code==='KeyK' && (event.metaKey||event.ctrlKey) && !event.altKey && !event.shiftKey) || (event.key==='/' && !typing && !event.metaKey && !event.ctrlKey && !event.altKey)
  if(searchShortcut){event.preventDefault();const field=document.querySelector('#board-search');field?.focus();field?.select();return}
  if(typing || busy.value || loading.value || !event.altKey || event.metaKey || event.ctrlKey || event.shiftKey)return
  const type={KeyT:'todo',KeyN:'note',KeyL:'link'}[event.code]
  if(!type)return
  event.preventDefault()
  if(forms.value[type])document.querySelector(`#title-${type}`)?.focus()
  else void open(type)
}
onMounted(()=>document.addEventListener('keydown',keyboardShortcut))
onUnmounted(()=>document.removeEventListener('keydown',keyboardShortcut))
function openToolsFromWrapper(){void toolsRef.value?.open()}
onMounted(()=>{
  window.addEventListener('work-open-tools',openToolsFromWrapper)
  document.documentElement.dataset.workToolsReady='true'
  window.dispatchEvent(new Event('work-tools-ready'))
})
onUnmounted(()=>{window.removeEventListener('work-open-tools',openToolsFromWrapper);delete document.documentElement.dataset.workToolsReady})
onMounted(initialize)
</script>

<template>
  <div class="workspace">
    <dialog id="fullscreen-note" class="fullscreen-note" aria-label="Full-screen note editor" @cancel.prevent="!busy && (fullScreenNote=false)"></dialog>
    <main :class="{'mobile-dashboard':mobileView==='dashboard','mobile-alarms':mobileView==='alarms'}" :inert="fullScreenNote || undefined">


      <div v-if="error" class="error" role="alert">{{ error }} <button :disabled="busy" @click="initialize">Refresh board</button><button aria-label="Dismiss error" @click="error = ''"><PhX :size="18" /></button></div>
      <div ref="columnLayout" class="board-with-time resizable-columns" :class="{'columns-fit':columnsFit,'tools-visible':toolsVisible}" :style="columnWidthStyles"><div class="resizable-main"><div class="resizable-shell info-shell"><ColumnResizeHandle label="information" :width="columnWidths.info" :default-width="defaultColumnWidths.info" :max="columnMaximum('info')" @resize="resizeColumn('info',$event)" /><aside class="info-column" aria-label="Clock, weather and stocks"><div class="header-board-controls info-board-controls"><a class="header-brand" href="/" aria-label="Work home"><span class="brand-mark">w.</span></a><select class="header-board-select" aria-label="Select board" :value="activeBoard" :disabled="busy || loading" @change="selectBoard($event)"><option v-for="board in boards" :key="board.id" :value="board.id">{{boardLabel(board)}}</option><option value="tools">Tools…</option><option value="trash">Trash…</option><option value="new">＋ New board…</option></select><form v-if="boardForm" class="board-create header-board-create" @submit.prevent="createBoard" @keydown.esc.prevent="boardForm=false"><label for="board-name">New board</label><input id="board-name" v-model="boardName" placeholder="Board name…" required maxlength="100" :disabled="busy"><div class="form-actions"><button type="button" class="text-button" :disabled="busy" @click="boardForm=false">Cancel</button><button class="primary" :disabled="busy || loading || !boardName.trim()">Create</button></div></form></div><div class="info-clock-module info-module"><div class="toolbar-clock"><span class="date">{{dateLabel}}</span><time :datetime="clock.toISOString()">{{timeLabel}}</time></div><label class="theme-picker" :title="`Theme: ${themes.find(option=>option.id===theme)?.label}`"><PhPalette :size="18" /><span class="sr-only">Theme</span><select v-model="theme" aria-label="Theme"><option v-for="option in themes" :key="option.id" :value="option.id">{{option.label}}</option></select></label><button class="tools-trigger tools-toggle" type="button" :class="{'is-active':toolsVisible}" :aria-pressed="toolsVisible" aria-controls="workspace-tools" :title="toolsVisible?'Hide Tools':'Show Tools'" :aria-label="toolsVisible?'Hide Tools':'Show Tools'" @click="toggleTools"><PhWrench :size="18" /></button></div><div class="board-utility-controls"><label class="search"><PhMagnifyingGlass :size="19" /><input id="board-search" v-model="search" type="search" aria-keyshortcuts="/ Meta+K Control+K" title="Search (/ or Cmd/Ctrl+K)" placeholder="Find something…" aria-label="Search cards and server access"></label></div><div class="info-module"><AmbientPlayer /></div><div class="info-module"><Scratchpad /></div><div class="info-module"><WeatherSidebar /></div><div class="info-module"><StockQuotes :visible="showStocks" @toggle="showStocks=!showStocks" /></div></aside></div><ToolsModal :search="search" ref="toolsRef" :visible="toolsVisible" @open="showTools" @close="hideTools" /><div v-show="!toolsVisible" class="board" :aria-busy="loading || busy">
        <section v-for="column in columns" :key="column.type" class="column" :class="[column.type,{'column-move-target':dropColumn===column.type,'mobile-active':mobileView===column.type}]" :aria-label="column.name" @dragover="columnDragOver($event,column.type)" @drop="columnDrop($event,column.type)" @dragleave="!$event.currentTarget.contains($event.relatedTarget) && (dropColumn=null)">
          <ColumnResizeHandle :label="column.name" :width="columnWidths[column.type]" :default-width="defaultColumnWidths[column.type]" :max="columnMaximum(column.type)" @resize="resizeColumn(column.type,$event)" />
          <header class="column-heading"><div class="column-name"><span class="column-icon"><component :is="column.icon" :size="19" /></span><h2>{{ column.name }}</h2><span class="count">{{ column.type==='todo' ? ordered('todo').filter(item=>!Number(item.completed)).length : column.type==='note' ? ordered('note').filter(item=>!Number(item.archived)).length : ordered(column.type).length }}</span></div><div class="column-header-actions"><AddLinkMenu v-if="column.type==='link'" :disabled="loading||busy" @select="open('link',null,false,$event)"/><button v-else :id="`add-${column.type}`" class="add-icon" :disabled="loading || busy" :aria-label="column.type==='link'?'Add link or snippet':`Add ${column.type}`" :title="`Add ${column.type} (Alt+${{todo:'T',note:'N',link:'L'}[column.type]})`" :aria-keyshortcuts="`Alt+${{todo:'T',note:'N',link:'L'}[column.type]}`" :aria-expanded="!!forms[column.type]" @click="open(column.type)"><PhPlus :size="21" /></button></div></header>
          <div class="column-body" tabindex="0" :aria-label="`${column.name} cards`">

          <label v-if="column.type!=='link'&&(allTags(column.type).length || tagFilter[column.type])" class="tag-filter"><PhTag :size="16" /><span class="sr-only">Filter {{ column.name.toLowerCase() }} by tag</span><select v-model="tagFilter[column.type]" :aria-label="`Filter ${column.name.toLowerCase()} by tag`"><option value="">All tags</option><option v-for="tag in allTags(column.type)" :key="tag" :value="tag">{{ tag }}</option></select><button v-if="tagFilter[column.type]" aria-label="Clear tag filter" @click="tagFilter[column.type] = ''"><PhX :size="15" /></button></label>
          <Teleport v-if="forms[column.type]" defer :to="column.type==='note'&&fullScreenNote?'#fullscreen-note':forms[column.type].id?`#card-editor-${forms[column.type].id}`:'#fullscreen-note'" :disabled="!(column.type==='note'&&fullScreenNote)&&!forms[column.type].id">
          <form v-if="forms[column.type]" class="card composer" @submit.prevent="save(column.type)" @keydown.esc.prevent="cancel(column.type)" @keydown.ctrl.enter.prevent="save(column.type)" @keydown.meta.enter.prevent="save(column.type)">
            <div class="form-heading">{{ forms[column.type].id ? 'Edit' : 'New' }} {{ column.type === 'todo' ? 'to-do' : column.type==='link' ? forms.link.link_kind==='snippet'?'snippet':'link' : column.type }}<button type="button" class="close" :disabled="busy" aria-label="Close form" @click="cancel(column.type)"><PhX :size="18" /></button></div>
            <p v-if="fullScreenNote&&column.type==='note'&&error" class="error" role="alert">{{error}}</p>
            <label :for="`title-${column.type}`" class="sr-only">Title</label><input :id="`title-${column.type}`" v-model="forms[column.type].title" class="title-input" placeholder="Give it a title…" required maxlength="255" :disabled="busy">
            <div v-if="column.type==='link'" class="link-composer-options"><label class="field-label">Type<select v-model="forms.link.link_kind" :disabled="busy"><option value="url">Link</option><option value="snippet">Snippet</option></select></label><label v-if="availableLinkGroups.length" class="field-label">Group<select v-model="forms.link.link_group" :disabled="busy"><option :value="null">Standalone item</option><option v-for="option in availableLinkGroups" :key="option.id" :value="option.id">{{option.name}}</option></select></label></div>
            <label v-if="column.type==='link'&&forms.link.link_kind==='snippet'" class="field-label">Snippet<textarea v-model="forms.link.content" class="snippet-input" rows="4" placeholder="Paste your snippet…" required maxlength="4096" :disabled="busy" spellcheck="false" autocomplete="off" autocapitalize="off"></textarea></label>
            <label v-if="column.type === 'link'&&forms.link.link_kind!=='snippet'" class="field-label">URL<input v-model="forms[column.type].url" type="url" placeholder="https://…" required maxlength="2048" :disabled="busy"></label>
            <MarkdownEditor v-if="column.type!=='link'" :key="`${column.type}-${forms[column.type].id||'new'}`" :id="`body-${column.type}`" v-model="forms[column.type].content" :label="column.type==='note'?'Note':'Details'" :placeholder="column.type==='note'?'Write your note…':'Add a few details (optional)…'" :disabled="busy" />
            <div class="tag-editor">
              <label class="field-label" :for="`${column.type}-tags`">Tags</label>
              <div v-if="forms[column.type].tags.length" class="tag-chips"><span v-for="tag in forms[column.type].tags" :key="tag" class="tag-chip"><PhTag :size="12" />{{ tag }}<button type="button" :disabled="busy" :aria-label="`Remove tag ${tag}`" @click="forms[column.type].tags = forms[column.type].tags.filter(t => t !== tag)"><PhX :size="12" /></button></span></div>
              <div class="tag-input-row"><input :id="`${column.type}-tags`" v-model="tagInput[column.type]" placeholder="Type a tag…" maxlength="40" :list="`${column.type}-tag-options`" autocomplete="off" :disabled="busy" @keydown="tagKey($event, column.type)"><button type="button" class="tag-add" :disabled="busy || !tagInput[column.type].trim()" aria-label="Add tag" @click="addTag(column.type)"><PhPlus :size="18" /></button></div>
              <datalist :id="`${column.type}-tag-options`"><option v-for="tag in suggestedTags(column.type)" :key="tag" :value="tag" /></datalist>
              <p class="tag-help">Press Enter to add a tag.</p>
              <template v-if="suggestedTags(column.type).length"><div class="recent-label">{{ tagInput[column.type].trim() ? 'Matching tags' : 'Recently used · newest first' }}</div><div class="recent-tags"><button v-for="tag in suggestedTags(column.type).slice(0, 10)" :key="tag" type="button" :disabled="busy" @click="addTag(column.type, tag)"><PhTag :size="12" />{{ tag }}</button></div></template>
            </div>
            <label v-if="column.type === 'todo'" class="field-label">Due date <span>(optional)</span><input v-model="forms[column.type].due_date" type="date" :disabled="busy"></label>
            <ImageAttachments v-if="column.type !== 'link'" :item="forms[column.type]" :board="activeBoard" :disabled="busy" @files="forms[column.type].files=$event" @order="applyOrder(column.type,$event)" @change="updateImages(forms[column.type],$event)" @busy="busy=$event" @error="error=$event" />
            <div class="form-actions"><button type="button" class="text-button" :disabled="busy" @click="cancel(column.type)">Cancel</button><button class="primary" :disabled="busy">{{ busy ? 'Saving…' : forms[column.type].id ? 'Save changes' : 'Add ' + (column.type === 'todo' ? 'to-do' : column.type==='link'&&forms.link.link_kind==='snippet'?'snippet':column.type) }} <PhArrowElbowDownLeft :size="15" /></button></div>
          </form>
          </Teleport>
          <div v-if="loading" class="empty-state">Gathering your things…</div>
          <template v-for="group in cardGroups(column.type)" :key="group.id">
            <button v-if="group.id==='inactive'" class="card-accordion-toggle" :aria-expanded="group.open" :aria-controls="`${column.type}-inactive-cards`" @click="toggleInactive(column.type)"><PhCaretUp v-if="group.open" :size="16" weight="fill" /><PhCaretDown v-else :size="16" weight="fill" /><span>{{group.open?'Hide':'Show'}} {{group.label.toLowerCase()}}</span></button>
            <div v-show="group.open" :id="group.id==='inactive'?`${column.type}-inactive-cards`:undefined" class="card-group" :class="{'inactive-cards':group.id==='inactive'}">
          <template v-for="item in group.cards" :key="item.id">
          <div v-if="item.children" class="card link-group-card" :class="{'link-group-target':over===item.id&&linkDropMode==='group','link-drop-before':over===item.id&&linkDropMode==='before','link-drop-after':over===item.id&&linkDropMode==='after'}" @dragover="dragOver($event,item)" @drop.stop="drop($event,item)" @dragleave="!$event.currentTarget.contains($event.relatedTarget)&&(over=null)">
            <LinkGroupCard :item="item" :busy="busy" :filtered="isFiltered('link')" :rename-key="renameGroupKey" :copied-id="copiedSnippet" :editing-id="forms.link?.id" @rename="linkGroupAction('link-group-name',item,{name:$event});renameGroupKey=null" @edit="open('link',$event)" @copy="copyUrl" @remove="remove" @visit="floatLink" @detach="linkGroupAction('link-ungroup',$event)" @drag="startDrag" @dragend="dragged=null;over=null;linkDropMode=null" @rowover="($event,row)=>{if(dragged?.link_group===row.link_group){$event.preventDefault();over=row.id;linkDropMode='within'}else if(dragged?.type==='link'&&!busy){$event.preventDefault();over=item.id;linkDropMode='group'}}" @rowdrop="($event,row)=>drop($event,dragged?.link_group===row.link_group?row:item)" />
            <span v-if="over===item.id&&linkDropMode==='group'" class="link-drop-label">Add to {{item.title}}</span>
          </div>
          <div v-if="!item.children" :id="`card-editor-${item.id}`" v-show="Number(forms[column.type]?.id)===Number(item.id)&&!(column.type==='note'&&fullScreenNote)"></div>
          <div v-if="!item.children" v-show="Number(forms[column.type]?.id)!==Number(item.id)||column.type==='note'&&fullScreenNote" class="card" @dblclick="editOnDoubleClick($event,item)" :class="{ done: Number(item.completed), pinned: Number(item.pinned), dragging: dragged?.id === item.id, 'drop-target': over === item.id, 'link-group-target':column.type==='link'&&over===item.id&&linkDropMode==='group', 'link-drop-before':column.type==='link'&&over===item.id&&linkDropMode==='before','link-drop-after':column.type==='link'&&over===item.id&&linkDropMode==='after', 'image-drop-target': imageOver === item.id }" @dragover="dragOver($event, item)" @drop.stop="drop($event, item)" @dragleave="over === item.id && (over = null); imageOver === item.id && (imageOver = null)">
            <span v-if="column.type==='link'&&over===item.id&&linkDropMode==='group'" class="link-drop-label">Create group</span>
            <div class="card-top"><CardActionMenu :title="item.title" :disabled="busy"><button :disabled="busy" :aria-label="`Edit ${item.title}`" title="Edit" @click="open(column.type, item)"><PhPencilSimple :size="15" /><span>Edit</span></button><button v-if="column.type==='note'" :disabled="busy" :aria-label="`Edit full screen ${item.title}`" title="Edit full screen" @click="open('note',item,true)"><PhArrowsOutSimple :size="15" /><span>Edit full screen</span></button><button class="pin-menu-action" :class="{'is-pinned':Number(item.pinned)}" :aria-pressed="!!Number(item.pinned)" :aria-label="`${Number(item.pinned)?'Unpin':'Pin'} ${item.title}`" :title="Number(item.pinned)?'Unpin card':'Pin card'" :disabled="busy" @click="togglePin(item)"><PhPushPin :size="15" :weight="Number(item.pinned)?'fill':'regular'" /><span>{{Number(item.pinned)?'Unpin':'Pin'}}</span></button><button v-if="column.type==='note'&&item.content" :aria-expanded="expandedNotes.has(Number(item.id))" :aria-controls="`note-description-${item.id}`" :aria-label="expandedNotes.has(Number(item.id))?'Collapse description':'Show full description'" :title="expandedNotes.has(Number(item.id))?'Collapse description':'Show full description'" @click="toggleNoteDescription(item)"><PhArrowsInSimple v-if="expandedNotes.has(Number(item.id))" :size="15" /><PhArrowsOutSimple v-else :size="15" /><span>{{expandedNotes.has(Number(item.id))?'Collapse description':'Show full description'}}</span></button><button v-if="column.type==='link'" :aria-label="`Copy ${item.link_kind==='snippet'?'snippet':'URL'} of ${item.title}`" :title="item.link_kind==='snippet'?'Copy snippet':'Copy URL'" @click="copyUrl(item)"><PhCopy :size="15" /><span>{{item.link_kind==='snippet'?'Copy snippet':'Copy URL'}}</span></button><button v-if="column.type==='note'" :aria-label="`Copy description of ${item.title}`" title="Copy description" @click="copyNote(item)"><PhCopy :size="15" /><span>Copy description</span></button><template v-if="column.type !== 'link'"><button :disabled="busy" :aria-label="`Add images to ${item.title}`" title="Add images" @click="imageRefs.get(item.id)?.openPicker()"><PhImage :size="15" /><span>Add images</span></button></template><button v-if="column.type==='note'" :disabled="busy" :aria-label="`${Number(item.archived)?'Unarchive':'Archive'} ${item.title}`" @click="toggleArchive(item)"><PhArrowUUpLeft v-if="Number(item.archived)" :size="15" /><PhArchive v-else :size="15" /><span>{{Number(item.archived)?'Unarchive note':'Archive note'}}</span></button><button :disabled="busy" :aria-label="`Delete ${item.title}`" title="Delete" @click="remove(item)"><PhTrash :size="15" /><span>Delete</span></button></CardActionMenu><button class="drag-handle" :draggable="!busy && (column.type!=='link' || !isFiltered(column.type))" :disabled="busy || (column.type==='link' && isFiltered(column.type))" :aria-label="column.type==='link'?'Drag to reorder; use arrow keys to move':'Drag to reorder or move between To-dos and Notes'" :title="column.type==='link'?'Drag within Links & Snippets, or use ↑ and ↓':'Drag into To-dos / Notes, or use ← / → to move between them'" @dragstart="startDrag($event, item)" @dragend="dragged = null; over = null; dropColumn=null" @keydown.up.prevent="move(item, -1)" @keydown.down.prevent="move(item, 1)" @keydown.right.prevent="item.type==='todo' && moveCard(item,'note')" @keydown.left.prevent="item.type==='note' && moveCard(item,'todo')"><PhDotsSixVertical :size="20" /></button></div>
            <div class="card-title"><button v-if="column.type === 'todo'" class="check" :class="{ checked: Number(item.completed) }" :aria-label="Number(item.completed) ? 'Mark incomplete' : 'Mark complete'" :aria-pressed="!!Number(item.completed)" :disabled="busy" @click="toggle(item)"><PhCheck v-if="Number(item.completed)" :size="13" weight="bold" /></button><h3><button v-if="column.type==='link'&&item.link_kind==='snippet'" class="snippet-copy-target" :title="`Copy ${item.title}`" :aria-label="`Copy snippet: ${item.title}`" @click="copySnippet(item)"><span>{{item.title}}</span><PhCheck v-if="copiedSnippet===Number(item.id)" :size="17"/><PhClipboardText v-else :size="17"/><span v-if="copiedSnippet===Number(item.id)" class="snippet-copied" role="status">Copied</span></button><a v-else-if="column.type === 'link'" :href="item.url" target="_blank" rel="noopener noreferrer" @click="floatLink(item)" @auxclick.middle="floatLink(item)">{{ item.title }} <PhArrowUpRight :size="18" /></a><template v-else>{{ item.title }}</template></h3></div>
            <div v-if="item.content&&column.type!=='link'" class="card-content markdown-content" :class="{'description-expanded':column.type==='note'&&expandedNotes.has(Number(item.id))}" :id="column.type==='note'?`note-description-${item.id}`:undefined" @change="toggleMarkdownTask($event,item)" v-html="renderMarkdown(item.content,{shortLinks:true,disabled:busy||Number(forms[column.type]?.id)===Number(item.id)})"></div>
            <div v-if="column.type==='todo'&&item.checklist?.length" class="card-checklist"><small>{{item.checklist.filter(x=>x.done).length}} / {{item.checklist.length}} done</small><label v-for="(step,index) in item.checklist" :key="index" :class="{'step-done':step.done}"><input type="checkbox" :checked="step.done" :disabled="busy" @change="toggleStep(item,index)"><span>{{step.text}}</span></label></div>
            <div v-if="column.type !== 'link' && item.tags?.length" class="tag-chips card-tags"><button v-for="tag in item.tags" :key="tag" class="tag-chip" :class="{ selected: tagFilter[column.type] === tag }" @click="tagFilter[column.type] = tagFilter[column.type] === tag ? '' : tag"><PhTag :size="12" />{{ tag }}</button></div>
            <ImageAttachments v-if="column.type !== 'link'" :ref="el => el ? imageRefs.set(item.id,el) : imageRefs.delete(item.id)" :item="item" :board="activeBoard" :disabled="busy" :show-picker-button="false" @order="applyOrder(column.type,$event)" @change="updateImages(item,$event)" @busy="busy=$event" @error="error=$event" />
            <footer v-if="item.due_date" class="card-footer"><span class="due" :class="{ overdue: overdue(item) }"><PhClock :size="13" /> {{ dueLabel(item.due_date) }}</span></footer>
          </div>
          </template>
            <div v-if="group.id==='active'&&!loading&&!group.cards.length&&!forms[column.type]" class="empty-state"><p>{{isFiltered(column.type)?'No matching active cards.':column.type==='todo'?'No open to-dos.':column.type==='note'?'No active notes.':'No links or snippets yet.'}}</p></div>
            <p v-if="group.id==='inactive'&&!group.cards.length" class="inactive-empty">{{column.type==='todo'?'No completed to-dos.':'No archived notes.'}}</p>
            </div>
          </template>
          </div>
        </section>
      </div>
      </div><div class="resizable-shell time-shell"><TimeColumn /></div></div>
      <span class="sr-only" role="status">{{ busy ? 'Saving…' : status }}</span>
    </main>
    <nav class="mobile-nav" aria-label="Mobile navigation">
      <button type="button" :class="{'is-active':mobileView==='dashboard'}" :aria-current="mobileView==='dashboard'?'page':undefined" @click="selectMobileView('dashboard')"><PhHouse :size="20" /><span>Home</span></button>
      <button v-for="column in columns" :key="column.type" type="button" :class="{'is-active':mobileView===column.type}" :aria-current="mobileView===column.type?'page':undefined" @click="selectMobileView(column.type)"><component :is="column.icon" :size="20" /><span>{{column.name}}</span></button>
      <button type="button" :class="{'is-active':mobileView==='alarms'}" :aria-current="mobileView==='alarms'?'page':undefined" @click="selectMobileView('alarms')"><PhClock :size="20" /><span>Alarms/Timers</span></button>
      <button type="button" :class="{'is-active':mobileView==='tools'}" :aria-current="mobileView==='tools'?'page':undefined" @click="toggleTools"><PhWrench :size="20" /><span>Tools</span></button>
    </nav>
    <TrashModal ref="trashRef" :board-id="activeBoard" :boards="boards" @restored="restoredFromTrash" />
    <div v-if="undoToastVisible&&undoCards.length&&!fullScreenNote" class="undo-toast" role="status"><span>Deleted “{{undoCards.at(-1).title}}”</span><button :disabled="busy" @click="undoDelete">Undo delete</button><button title="Dismiss undo" aria-label="Dismiss undo" @click="undoToastVisible=false"><PhX :size="16" /></button></div>
  </div>
</template>
