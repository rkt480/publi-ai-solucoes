import {Editor} from '@tiptap/core'
import StarterKit from '@tiptap/starter-kit'
const input=document.querySelector('textarea')
if(input){
 const bar=document.createElement('div'),area=document.createElement('div')
 input.before(bar,area)
 const editor=new Editor({element:area,extensions:[StarterKit.configure({heading:{levels:[2,3]},link:false,underline:false,horizontalRule:false})],content:input.value,onUpdate:({editor})=>input.value=editor.getHTML()})
 input.hidden=true
 for(const [label,command] of Object.entries({'Negrito':'toggleBold','Itálico':'toggleItalic','Título':'toggleHeading','Lista':'toggleBulletList','Citação':'toggleBlockquote','Desfazer':'undo'})){
 const b=document.createElement('button')
 b.type='button';b.textContent=label;b.onclick=()=>editor.chain().focus()[command]({level:2}).run();bar.append(b)
 }
}
