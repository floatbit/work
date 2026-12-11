// Keep the original image blob locally, without localStorage's small text quota.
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
export function saveEyedropperImage(blob,name){
  const task=writes.catch(()=>{}).then(()=>transact('readwrite',store=>store.put({blob,name},'last-image')))
  writes=task
  return task
}
export function loadEyedropperImage(){return transact('readonly',store=>store.get('last-image'))}
