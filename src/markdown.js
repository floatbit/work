import MarkdownIt from 'markdown-it'

// User text never becomes executable HTML. Images remain text; attachments use the existing uploader.
const markdown = new MarkdownIt({html:false,linkify:true,breaks:true,typographer:false})
markdown.renderer.rules.link_open=(tokens,index,options,env,renderer)=>{
  tokens[index].attrSet('target','_blank')
  tokens[index].attrSet('rel','noopener noreferrer')
  return renderer.renderToken(tokens,index,options)
}
markdown.renderer.rules.image=(tokens,index)=>markdown.utils.escapeHtml(tokens[index].content)
export function renderMarkdown(text='',options={}){return markdown.render(String(text),{taskDisabled:!!options.disabled,shortLinks:!!options.shortLinks})}

const taskMarker=/^((?:[\t ]*>[\t ]?)*[\t ]*(?:(?:[-+*]|\d+[.)])[\t ]+)?\[)([ xX]?)(\])/
export function setMarkdownTask(text,line,checked){
  const lines=String(text).split('\n')
  if(!Number.isInteger(line)||!lines[line]||!taskMarker.test(lines[line]))throw Error('This checkbox changed. Refresh the card and try again.')
  lines[line]=lines[line].replace(taskMarker,(_,prefix,state,end)=>prefix+(checked?'x':' ')+end)
  return lines.join('\n')
}
// Accept bare checkbox lines as well as standard Markdown task-list syntax.
// A separate block parse limits normalization to prose, never fenced/indented code.
const sourceParser=new MarkdownIt({html:false})
markdown.core.ruler.before('block','bare_task_lines',state=>{
  const lines=state.src.split('\n'),prose=new Set()
  for(const token of sourceParser.parse(state.src,{})){
    if(token.type==='inline'&&token.map)for(let line=token.map[0];line<token.map[1];line++)prose.add(line)
  }
  for(const line of prose){
    lines[line]=lines[line].replace(/^((?:[\t ]*>[\t ]?)*[\t ]*)\[([ xX]?)\][\t ]*(.*)$/,(_,prefix,mark,text)=>`${prefix}- [${mark||' '}] ${text}`)
  }
  state.src=lines.join('\n')
})
markdown.core.ruler.after('inline','task_checkboxes',state=>{
  const lines=state.src.split('\n')
  for(let i=0;i<state.tokens.length;i++){
    if(state.tokens[i].type!=='list_item_open')continue
    const inline=state.tokens[i+2]
    if(state.tokens[i+1]?.type!=='paragraph_open'||inline?.type!=='inline'||!inline.map||inline.children?.[0]?.type!=='text')continue
    const line=inline.map[0],marker=lines[line]?.match(taskMarker),text=inline.children[0].content.match(/^\[([ xX])\](?:[\t ]+|$)/)
    if(!marker||!text)continue
    const checked=marker[2].toLowerCase()==='x',disabled=state.env.taskDisabled?' disabled':''
    const label=markdown.utils.escapeHtml(inline.content.replace(/^\[[ xX]\]\s*/,''))
    inline.children[0].content=inline.children[0].content.slice(text[0].length)
    const input=new state.Token('html_inline','',0)
    input.content=`<input type="checkbox" class="markdown-task-checkbox" data-task-line="${line}" aria-label="${label}"${checked?' checked':''}${disabled}><span class="markdown-task-text${checked?' is-checked':''}">`
    const end=new state.Token('html_inline','',0);end.content='</span>'
    inline.children.unshift(input);inline.children.push(end)
    state.tokens[i].attrJoin('class','markdown-task-item')
  }
})

// Carry a section-level strike across paragraphs and lists. Keep valid block HTML
// by applying the strike to each block's inline content, not around <p>/<ul> tags.
function escapedMarker(text,index){let slashes=0;while(index>0&&text[--index]==='\\')slashes++;return slashes%2===1}
markdown.core.ruler.after('block','cross_block_strike',state=>{
  let opening=-1
  for(let i=0;i<state.tokens.length;i++){
    const token=state.tokens[i]
    if(token.type!=='inline')continue
    const content=token.content,end=content.trimEnd().length-2
    const begins=content.startsWith('~~')
    const alreadyInline=begins&&sourceParser.renderInline(content).startsWith('<s>')
    if(opening<0){if(begins&&!alreadyInline)opening=i;continue}
    if(end<0||content.slice(end,end+2)!=='~~'||escapedMarker(content,end)||alreadyInline)continue
    state.tokens[opening].content=state.tokens[opening].content.slice(2)
    token.content=content.slice(0,end)+content.slice(end+2)
    for(let j=opening;j<=i;j++)if(state.tokens[j].type==='inline')state.tokens[j].meta={...state.tokens[j].meta,sectionStrike:true}
    opening=-1
  }
})
markdown.core.ruler.after('task_checkboxes','render_cross_block_strike',state=>{
  for(const token of state.tokens){
    if(token.type!=='inline'||!token.meta?.sectionStrike)continue
    const open=new state.Token('s_open','s',1),close=new state.Token('s_close','s',-1)
    token.children.unshift(open);token.children.push(close)
  }
})

// Shorten visible URL labels in cards while retaining their full destinations.
markdown.core.ruler.after('linkify','short_card_urls',state=>{
  if(!state.env.shortLinks)return
  for(const block of state.tokens){
    if(block.type!=='inline')continue
    const tokens=block.children||[]
    for(let i=0;i<tokens.length-2;i++){
      const open=tokens[i],text=tokens[i+1],close=tokens[i+2]
      if(open.type!=='link_open'||text.type!=='text'||close.type!=='link_close'||text.content.length<=60||!/^(?:https?:\/\/|www\.)\S+$/i.test(text.content))continue
      try{
        const url=new URL(/^www\./i.test(text.content)?'https://'+text.content:text.content)
        if(!['http:','https:'].includes(url.protocol))continue
        if(!open.attrGet('title'))open.attrSet('title',open.attrGet('href'))
        text.content=url.origin+'/..../'+text.content.slice(-8)
      }catch{}
    }
  }
})
