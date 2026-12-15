import assert from 'node:assert/strict'
import {themePathCommand,sortThemePaths,themePathTitle} from '../src/theme-paths.js'
assert.equal(themePathCommand('dbp','theme'),'cd ~/apps/dbp/public/wp-content/themes/theme')
assert.equal(themePathCommand(' my app ','my theme'),"cd ~/'apps/my app/public/wp-content/themes/my theme'")
assert.equal(themePathCommand("app'quoted",'theme'),"cd ~/'apps/app'\\''quoted/public/wp-content/themes/theme'")
assert.equal(themePathCommand('$(whoami)','theme'),"cd ~/'apps/$(whoami)/public/wp-content/themes/theme'")
assert.equal(themePathCommand('dietrich',''),'cd ~/apps/dietrich/public/wp-content/themes/dietrich')
for(const name of ['', '..', '../app','a/b','a\\b','bad\nname'])assert.throws(()=>themePathCommand(name,'theme'))
const rows=[{id:3,app_name:'Zoo',theme_name:'main'},{id:2,app_name:'aap',theme_name:'Zulu'},{id:1,app_name:'AAP',theme_name:'alpha'}]
assert.deepEqual(sortThemePaths(rows).map(x=>x.id),[1,2,3])
assert.equal(themePathTitle(rows[0]),'Zoo / main')
console.log('PASS: generated command, shell quoting, folder validation, preset titles and A–Z ordering')
