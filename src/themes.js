export const themes = [
  {id:'light',label:'Paper'},
  {id:'dark',label:'Dark'},
  {id:'ink-periwinkle',label:'Ink & Periwinkle'}
]
export function resolveTheme(saved,prefersDark=false) {
  return themes.some(theme=>theme.id===saved)?saved:prefersDark?'dark':'light'
}
export function applyTheme(theme) {
  // Ink uses the established dark-mode rules as a base, with its own palette overrides.
  document.documentElement.dataset.theme=theme==='ink-periwinkle'?'dark':theme
  document.documentElement.dataset.palette=theme
  document.querySelector('meta[name="theme-color"]')?.setAttribute('content',theme==='ink-periwinkle'?'#0d1220':theme==='dark'?'#111413':'#eee9df')
}
