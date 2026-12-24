// Parse arithmetic directly. Expressions never execute JavaScript.
export function calculate(expression){
  const text=expression.trim()
  if(!text||text.length>500)throw Error('Enter a calculation using up to 500 characters.')
  const tokens=[];let offset=0
  while(offset<text.length){const match=/^(?:\s+|(?:\d+(?:\.\d*)?|\.\d+)(?:e[+-]?\d+)?|[+\-*/^()%])/i.exec(text.slice(offset));if(!match)throw Error('Use numbers, +, −, *, /, ^, %, and parentheses.');if(match[0].trim())tokens.push(match[0]);offset+=match[0].length}
  let index=0,depth=0
  function primary(){if(++depth>64)throw Error('This calculation is too deeply nested.');let value;if(tokens[index]==='('){index++;value=sum();if(tokens[index++]!==')')throw Error('Check your parentheses.')}else{const token=tokens[index++];if(!token||!/^\d|^\.\d/.test(token))throw Error('A number is missing.');value=Number(token)}while(tokens[index]==='%'){index++;value/=100}depth--;return value}
  function power(){const value=primary();if(tokens[index]==='^'){index++;return value**unary()}return value}
  function unary(){if(tokens[index]==='+'){index++;if(++depth>64)throw Error('Too many operators.');const value=unary();depth--;return value}if(tokens[index]==='-'){index++;if(++depth>64)throw Error('Too many operators.');const value=-unary();depth--;return value}return power()}
  function product(){let value=unary();while(tokens[index]==='*'||tokens[index]==='/'){const operator=tokens[index++],right=unary();if(operator==='/'&&right===0)throw Error('Cannot divide by zero.');value=operator==='*'?value*right:value/right}return value}
  function sum(){let value=product();while(tokens[index]==='+'||tokens[index]==='-'){const operator=tokens[index++],right=product();value=operator==='+'?value+right:value-right}return value}
  const result=sum();if(index!==tokens.length)throw Error('Check the operators between your numbers.');if(!Number.isFinite(result))throw Error('This calculation does not have a finite result.');return String(Number(result.toPrecision(12)))
}
export function randomStrings(count=5,length=10){
  const alphabet='ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789',limit=256-256%alphabet.length
  return Array.from({length:count},()=>{let value='';while(value.length<length){const bytes=new Uint8Array(length*2);crypto.getRandomValues(bytes);for(const byte of bytes){if(byte<limit)value+=alphabet[byte%alphabet.length];if(value.length===length)break}}return value})
}
const sentences=[
  'Lorem ipsum dolor sit amet, consectetur adipiscing elit.',
  'Sed do eiusmod tempor incididunt ut labore et dolore magna aliqua.',
  'Ut enim ad minim veniam, quis nostrud exercitation ullamco laboris nisi ut aliquip ex ea commodo consequat.',
  'Duis aute irure dolor in reprehenderit in voluptate velit esse cillum dolore eu fugiat nulla pariatur.',
  'Excepteur sint occaecat cupidatat non proident, sunt in culpa qui officia deserunt mollit anim id est laborum.',
  'Curabitur pretium tincidunt lacus, nulla gravida orci a odio.',
  'Nullam varius, turpis et commodo pharetra, est eros bibendum elit, nec luctus magna felis sollicitudin mauris.',
  'Integer in mauris eu nibh euismod gravida.',
  'Duis ac tellus et risus vulputate vehicula.',
  'Donec lobortis risus a elit, etiam tempor neque ac eros.',
]
export function loremIpsum(preset='sentence'){switch(preset){case 'sentences':return sentences.slice(0,2).join(' ');case 'paragraph':return sentences.slice(0,5).join(' ');case 'paragraphs':return sentences.slice(0,5).join(' ')+'\n\n'+sentences.slice(5).join(' ');default:return sentences[0]}}

export function stringCases(text){
  const words=String(text).normalize('NFKD').replace(/[\u0300-\u036f]/g,'').replace(/ß/g,'ss').replace(/[’']/g,'').replace(/([a-z0-9])([A-Z])/g,'$1 $2').replace(/([A-Z])([A-Z][a-z])/g,'$1 $2').match(/[A-Za-z0-9]+/g)?.map(word=>word.toLowerCase())||[]
  const lower=String(text).toLowerCase()
  const title=lower.replace(/\p{L}[\p{L}\p{M}]*(?:['’][\p{L}\p{M}]+)*/gu,word=>word.replace(/^\p{L}/u,letter=>letter.toUpperCase()))
  const sentence=lower.replace(/(^|[.!?]+\s+)([^\p{L}]*)(\p{L})/gu,(_,start,prefix,letter)=>start+prefix+letter.toUpperCase())
  return {upper:String(text).toUpperCase(),lower,sentence,title,kebab:words.join('-'),camel:words.map((word,index)=>index?word[0].toUpperCase()+word.slice(1):word).join(''),snake:words.join('_'),constant:words.join('_').toUpperCase()}
}
export function matchingDimension(ratioWidth,ratioHeight,value,source='width'){
  const [w,h,n]=[ratioWidth,ratioHeight,value].map(Number)
  if(![w,h,n].every(number=>Number.isFinite(number)&&number>0&&number<=1e12))return ''
  const result=source==='width'?n*h/w:n*w/h
  return Number.isFinite(result)&&result>0?String(Number(result.toPrecision(12))):''
}
export function normalizeToolOrder(saved,ids){return [...new Set([...(Array.isArray(saved)?saved.filter(id=>ids.includes(id)):[]),...ids])]}
export function reorderTools(order,source,target){const result=[...order],from=result.indexOf(source),to=result.indexOf(target);if(from<0||to<0||from===to)return result;result.splice(from,1);result.splice(to,0,source);return result}

export function normalizeToolSlots(saved,ids,legacy=[]) {
  if(!Array.isArray(saved)) {
    const order=normalizeToolOrder(legacy,ids)
    return [...order,...Array((5-order.length%5)%5).fill(null)]
  }
  const seen=new Set()
  const slots=saved.slice(0,500).map(id=>{if(!ids.includes(id)||seen.has(id))return null;seen.add(id);return id})
  for(const id of ids)if(!seen.has(id))slots.push(id)
  return slots
}
export function moveToolToSlot(slots,id,target) {
  const from=slots.indexOf(id)
  if(from<0||!Number.isInteger(target)||target<0||target>=500||from===target)return [...slots]
  const result=[...slots]
  while(result.length<=target)result.push(null)
  ;[result[from],result[target]]=[result[target],result[from]]
  return result
}

// Explicit Enter submission also works for forms with multiple text fields and no submit button.
export function submitToolOnEnter(event){
  if(event.isComposing||event.repeat||event.target?.tagName!=='INPUT')return
  event.preventDefault()
  event.currentTarget.requestSubmit()
}

export function migrateServerToolSlots(saved){
  if(!Array.isArray(saved))return saved
  let found=saved.includes('server-access')
  return saved.map(id=>{
    if(!['theme-path','ssh-commands'].includes(id))return id
    if(found)return null
    found=true;return 'server-access'
  })
}
export function layoutToolSlots(slots,columns,wideId='server-access'){
  const result=Array(slots.length).fill(null),occupied=new Set()
  for(let desired=0;desired<slots.length;desired++){
    const id=slots[desired];if(!id)continue
    const span=id===wideId?Math.min(2,columns):1
    let index=desired
    while(index%columns+span>columns||Array.from({length:span},(_,offset)=>index+offset).some(cell=>occupied.has(cell)))index++
    while(result.length<=index+span-1)result.push(null)
    result[index]=id
    for(let offset=0;offset<span;offset++)occupied.add(index+offset)
  }
  return {slots:result,occupied}
}
