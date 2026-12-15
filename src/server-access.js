import {themePathCommand} from './theme-paths.js'
export function serverEntryTitle(entry){return entry.app_name?`${entry.app_name} / ${entry.theme_name||entry.app_name}`:entry.ssh_command}
export function serverEntryCommand(entry,part='both'){
 const ssh=entry.ssh_command||'',cd=entry.app_name?themePathCommand(entry.app_name,entry.theme_name):''
 if(part==='ssh')return ssh
 if(part==='cd')return cd
 if(!ssh||!cd)return ssh||cd
 const login=ssh.trim()
 if(!/^(?:ssh|\/[^\s]*\/ssh)(?=\s)/.test(login))throw Error('Combined copy needs an SSH login command starting with ssh.')
 const interactive=login.replace(/^((?:ssh|\/[^\s]*\/ssh))(?=\s)/,'$1 -t')
 const remote=`${cd} && exec "\${SHELL:-/bin/sh}" -i`
 const quoted="'"+remote.replaceAll("'","'\\''")+"'"
 return `${interactive} ${quoted}`
}
export function sortServerEntries(entries){return [...entries].sort((a,b)=>serverEntryTitle(a).localeCompare(serverEntryTitle(b),'en',{sensitivity:'base'})||Number(a.id)-Number(b.id))}
