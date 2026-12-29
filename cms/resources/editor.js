import {workspace} from './workspace.js'
import {assistant} from './assistant.js'
import {Editor} from '@tiptap/core'
import StarterKit from '@tiptap/starter-kit'
import Image from '@tiptap/extension-image'
import {TableKit} from '@tiptap/extension-table'
import Link from '@tiptap/extension-link'
const input=document.querySelector('textarea[name=body]')
if(input){
 const form=input.form, seo=form.querySelector('.seo')
 const get=k=>form.elements.namedItem(k).value.trim()
 const bar=document.createElement('div'),area=document.createElement('div')
 bar.className='tools'
 input.before(bar,area)
 const CustomLink=Link.extend({addAttributes(){return {...this.parent?.(),title:{default:null}}}})
 const editor=new Editor({element:area,extensions:[StarterKit.configure({heading:{levels:[2,3]},link:false,underline:false,horizontalRule:false}),CustomLink.configure({openOnClick:false,autolink:false,HTMLAttributes:{target:null,rel:null}}),Image,TableKit],content:input.value,onUpdate:({editor})=>{input.value=editor.getHTML();analyze()}})
 input.hidden=true
 assistant(editor,form)
 workspace(editor,form)
 function button(label,action){
  const b=document.createElement('button')
  b.type='button';b.textContent=label;b.onclick=action;bar.append(b)
 }
 const chain=()=>editor.chain().focus()
 const manual=document.querySelector('#manualBanner')
 if(manual){
  const kind=form.elements.namedItem('kind')
  const show=()=>manual.parentElement.hidden=kind.value!=='artigo'
  kind.addEventListener('change',show);show()
  manual.onchange=()=>{
   if(!manual.value)return
   if(editor.state.selection.$from.depth!==1){alert('Posicione o cursor em um parágrafo fora de listas e tabelas.');manual.value='';return}
   chain().insertContentAt(editor.state.selection.$from.after(1),{type:'paragraph',content:[{type:'text',text:'[banner:'+manual.value+']'}]}).run()
   manual.value=''
  }
 }
 for(const [label,command] of Object.entries({'Negrito':'toggleBold','Itálico':'toggleItalic','H2':'toggleHeading','H3':'toggleHeading','Lista':'toggleBulletList','Citação':'toggleBlockquote','Tabela':'insertTable','+ Linha':'addRowAfter','+ Coluna':'addColumnAfter','Remover tabela':'deleteTable','Desfazer':'undo'})){
  button(label,()=>chain()[command]({level:label==='H3'?3:2,rows:3,cols:2}).run())
 }
 for(const label of ['Link','CTA'])button(label,()=>{
  const href=prompt('Destino HTTPS ou caminho iniciado por /',editor.getAttributes('link').href||'')
  if(!href)return
  if(!/^(https:\/\/|\/(?!\/))[^\\\s]+$/.test(href))return alert('Confira o endereço.')
  const attrs={href,title:label==='CTA'?'CTA':null}
  if(editor.state.selection.empty){
   const text=prompt('Texto do link')
   if(text)chain().insertContent({type:'text',text,marks:[{type:'link',attrs}]}).run()
  }else chain().setLink(attrs).run()
 })
 button('Remover link',()=>chain().extendMarkRange('link').unsetLink().run())
 button('Imagem',()=>{
  const picker=document.createElement('input')
  picker.type='file';picker.accept='image/png,image/jpeg,image/webp'
  picker.onchange=async()=>{
   const alt=prompt('Descreva a imagem')?.trim()
   if(!alt)return
   const data=new FormData()
   data.set('csrf',get('csrf'));data.set('op','inline');data.set('image',picker.files[0]);data.set('alt',alt)
   try{
    const res=await fetch(location.pathname,{method:'POST',body:data})
    if(!res.ok)throw Error()
    chain().setImage({src:(await res.json()).src,alt}).run()
   }catch{alert('Não foi possível enviar a imagem. Confira formato, tamanho e sessão.')}
  }
  picker.click()
 })
 document.querySelector('#more').onclick=()=>{
  const faq=document.querySelector('#faq')
  for(const label of [...faq.children].slice(0,2)){
   const copy=label.cloneNode(true);copy.querySelector('input').value='';faq.append(copy)
  }
 }
 const words=t=>t.toLowerCase().match(/[\p{L}\p{N}]+/gu)||[]
 function analyze(){
  const title=get('seoTitle')||(get('title')||'Título do artigo')+' · '+seo.dataset.name
  const desc=get('description')||get('summary')
  const preview=document.querySelector('#preview').children
  preview[0].textContent=seo.dataset.base+'/p/'+get('slug')
  preview[1].textContent=title;preview[2].textContent=desc||'Escreva um resumo ou uma meta description.'
  document.querySelector('#counts').textContent=title.length+' caracteres no título · '+desc.length+' na descrição'
  const root=editor.view.dom,text=editor.getText(),tokens=words(text),key=words(get('focus')).join(' ')
  const hits=key?(' '+tokens.join(' ')+' ').split(' '+key+' ').length-1:0
  const avg=Math.round(tokens.length/Math.max(1,text.split(/[.!?\n]+/).filter(t=>t.trim()).length))
  const heads=[...root.querySelectorAll('h2,h3')]
  const links=[...root.querySelectorAll('a')]
  const tips=[]
  const check=(ok,msg)=>{if(!ok)tips.push(msg)}
  check(get('title')&&title.length<=65,'Revise o H1 e procure manter o título SEO em até 65 caracteres.')
  check(desc.length>=70&&desc.length<=165,'Experimente uma descrição entre 70 e 165 caracteres.')
  check(key&&words(title).join(' ').includes(key),'Inclua o termo principal no título quando fizer sentido.')
  check(hits,'Use a expressão principal no texto.')
  check(heads[0]?.tagName==='H2','Comece as seções com H2 antes de usar H3.')
  check(tokens.length&&avg<=25,'Prefira frases mais curtas para facilitar a leitura.')
  check(links.some(a=>a.origin===location.origin),'Considere um link interno relevante.')
  check(links.some(a=>a.origin!==location.origin),'Considere citar uma fonte externa.')
  check(!root.querySelector('img:not([alt]),img[alt=""]')&&(!form.elements.image.files.length||get('alt')),'Descreva todas as imagens.')
  check(get('slug')&&get('summary'),'Preencha o endereço e o resumo.')
  const missing=get('secondary').split(',').map(s=>s.trim().toLowerCase()).filter(s=>s&&!text.toLowerCase().includes(s))
  document.querySelector('#score').textContent=(100-tips.length*10)+' / 100'
  document.querySelector('#metrics').textContent=tokens.length+' palavras · '+avg+' por frase · '+(100*hits/(tokens.length||1)).toFixed(1)+'% de densidade · '+(get('title')?1:0)+' H1 · '+root.querySelectorAll('h2').length+' H2 · '+root.querySelectorAll('h3').length+' H3'
  if(missing.length)tips.push('Termos secundários ausentes: '+missing.join(', '))
  document.querySelector('#tips').replaceChildren(...tips.map(t=>{const li=document.createElement('li');li.textContent=t;return li}))
 }
 form.addEventListener('input',analyze);analyze()
}
