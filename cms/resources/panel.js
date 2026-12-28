import {createIcons,Globe,FileText,SquarePen,CalendarDays,ChartColumn,Search,Users,Settings,LogOut,History,Sparkles,Menu,UserRound,ArrowUpRight,ChevronRight,NotebookPen} from 'lucide'
createIcons({icons:{Globe,FileText,SquarePen,CalendarDays,ChartColumn,Search,Users,Settings,LogOut,History,Sparkles,Menu,UserRound,ArrowUpRight,ChevronRight,NotebookPen}})
const toggle=document.querySelector('#toggle')
function drawer(open){
 document.body.classList.toggle('opened',open)
 toggle.setAttribute('aria-expanded',String(open))
}
if(toggle){
 toggle.onclick=()=>drawer(!document.body.classList.contains('opened'))
 document.querySelector('#shade').onclick=()=>drawer(false)
 document.addEventListener('keydown',e=>{if(e.key==='Escape'){drawer(false);toggle.focus()}})
}
const filter=document.querySelector('#filter')
if(filter){
 const normalize=s=>s.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase()
 const rows=[...document.querySelectorAll('[data-post]')]
 const status=document.querySelector('#status')
 function update(){
  let count=0
  for(const row of rows){
   row.hidden=!normalize(row.dataset.post).includes(normalize(filter.value.trim()))||(status&&status.value&&status.value!==row.dataset.state)
   if(!row.hidden)count++
  }
  document.querySelector('#empty').hidden=count>0
 }
 filter.oninput=update
 if(status)status.onchange=update
 update()
}
const form=document.querySelector('#writing')
if(form){
 const state=form.elements.namedItem('status')
 const update=()=>document.querySelector('#save').textContent=({publicado:'Salvar e publicar',rascunho:'Salvar rascunho',agendado:'Agendar publicação',encerrado:'Encerrar publicação'})[state.value]
 form.addEventListener('input',update)
 state.onchange=update
 update()
 let dirty=false
 form.addEventListener('input',()=>dirty=true)
 form.addEventListener('submit',()=>dirty=false)
 window.addEventListener('beforeunload',e=>{if(dirty){e.preventDefault();e.returnValue=true}})
}
