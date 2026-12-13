import { createApp, h } from 'vue'
import App from './App.vue'
import SettingsSync from './SettingsSync.vue'
import { initializeSettings } from './settings-storage.js'
import './style.css'
import './ink-theme.css'
async function start() {
  const root=document.querySelector('#app')
  root.replaceChildren()
  const message=document.createElement('p')
  message.className='settings-startup';message.textContent='Loading shared settings…';root.append(message)
  try {
    await initializeSettings()
    createApp({render:()=>[h(App),h(SettingsSync)]}).mount(root)
  } catch {
    message.textContent='Shared settings couldn’t load. Start MySQL and check your connection, then retry.'
    const retry=document.createElement('button');retry.textContent='Retry';retry.onclick=start;message.append(' ',retry)
  }
}
void start()
