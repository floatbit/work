export const columnKeys=['info','todo','note','link','time']
export const minimumColumnWidth=220
export function fitColumnWidths(widths,budget){
  const available=Math.max(columnKeys.length*minimumColumnWidth,Math.floor(budget))
  const extras=columnKeys.map(key=>Math.max(0,Math.round(widths[key])-minimumColumnWidth))
  const total=extras.reduce((sum,value)=>sum+value,0)
  const spare=available-columnKeys.length*minimumColumnWidth
  const result=Object.fromEntries(columnKeys.map((key,index)=>[key,minimumColumnWidth+(total?Math.floor(spare*extras[index]/total):Math.floor(spare/columnKeys.length))]))
  result.note+=available-Object.values(result).reduce((sum,value)=>sum+value,0)
  return result
}
export function resizeColumnPair(widths,key,requested){
  const next=columnKeys[columnKeys.indexOf(key)+1]
  if(!next)return widths
  const pairWidth=widths[key]+widths[next]
  const width=Math.max(minimumColumnWidth,Math.min(pairWidth-minimumColumnWidth,Math.round(requested)))
  return {...widths,[key]:width,[next]:pairWidth-width}
}
