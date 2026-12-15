export function themePathCommand(app,theme){
  const appName=String(app).trim()
  const names=[appName,String(theme??'').trim()||appName]
  if(names.some(value=>!value||value==='.'||value==='..'||[...value].length>191||/[\x00-\x1f\x7f/\\]/.test(value)))throw Error('Enter app and theme folder names without slashes or line breaks.')
  const path=`apps/${names[0]}/public/wp-content/themes/${names[1]}`
  return `cd ~/${/^[a-zA-Z0-9_./-]+$/.test(path)?path:"'"+path.replaceAll("'","'\\''")+"'"}`
}
export const themePathTitle=preset=>`${preset.app_name} / ${preset.theme_name}`
export function sortThemePaths(presets){return [...presets].sort((a,b)=>a.app_name.localeCompare(b.app_name,'en',{sensitivity:'base'})||a.theme_name.localeCompare(b.theme_name,'en',{sensitivity:'base'})||Number(a.id)-Number(b.id))}
