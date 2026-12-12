// Retain the old IndexedDB image only as a migration source/local backup.
function openDatabase(){return new Promise((resolve,reject)=>{
  const request=indexedDB.open('work-tools-images',1)
  request.onupgradeneeded=()=>request.result.createObjectStore('images')
  request.onsuccess=()=>resolve(request.result)
  request.onerror=()=>reject(request.error||Error('Image storage is unavailable.'))
  request.onblocked=()=>reject(Error('Image storage is busy in another tab.'))
})}
async function transact(mode,operation){
  const database=await openDatabase()
  return new Promise((resolve,reject)=>{
    const transaction=database.transaction('images',mode)
    let value
    const request=operation(transaction.objectStore('images'))
    request.onsuccess=()=>{value=request.result}
    transaction.oncomplete=()=>{database.close();resolve(value)}
    transaction.onerror=transaction.onabort=()=>{database.close();reject(transaction.error||request.error||Error('Could not store the image.'))}
  })
}
let writes=Promise.resolve()
function saveLocalImage(blob,name){
  const task=writes.catch(()=>{}).then(()=>transact('readwrite',store=>store.put({blob,name},'last-image')))
  writes=task
  return task
}
function loadLocalImage(){return transact('readonly',store=>store.get('last-image'))}

async function readSharedImage() {
  const response=await fetch('/api/settings.php?resource=eyedropper',{cache:'no-store',signal:AbortSignal.timeout(15000)})
  if(!response.ok)throw Error('Could not load the shared eyedropper image.')
  if(response.headers.get('Content-Type')?.startsWith('application/json')) {
    const result=await response.json()
    if(result.exists===false)return null
    throw Error(result.error||'Could not load the shared eyedropper image.')
  }
  return {blob:await response.blob(),name:decodeURIComponent(response.headers.get('X-Image-Name')||'Saved image')}
}
async function uploadImage(blob,name,importOnly=false) {
  const body=new FormData();body.append('image',blob,name||'Pasted image');body.append('name',name||'Pasted image')
  if(importOnly)body.append('import','1')
  const response=await fetch('/api/settings.php?resource=eyedropper',{method:'POST',body,signal:AbortSignal.timeout(30000)})
  const result=await response.json()
  if(!response.ok)throw Error(result.error||'Could not save the shared eyedropper image.')
}
let sharedWrites=Promise.resolve()
export function saveEyedropperImage(blob,name) {
  const task=sharedWrites.catch(()=>{}).then(async()=>{
    await uploadImage(blob,name)
    try{await saveLocalImage(blob,name)}catch{}
  })
  sharedWrites=task;return task
}
export async function loadEyedropperImage() {
  const shared=await readSharedImage()
  if(shared)return shared
  let local;try{local=await loadLocalImage()}catch{}
  if(!local?.blob)return null
  await uploadImage(local.blob,local.name,true)
  return readSharedImage()
}
