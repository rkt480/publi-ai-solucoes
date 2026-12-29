import {createIcons,Globe,Image,FileText,SquarePen,CalendarDays,Eye,LayoutDashboard,ClipboardCheck,Target,ChartNoAxesCombined,Database,Search,Users,Settings,LogOut,History,Sparkles,Menu,UserRound,ArrowUpRight,ChevronRight,NotebookPen} from 'lucide'
createIcons({icons:{Globe,Image,FileText,SquarePen,CalendarDays,Eye,LayoutDashboard,ClipboardCheck,Target,ChartNoAxesCombined,Database,Search,Users,Settings,LogOut,History,Sparkles,Menu,UserRound,ArrowUpRight,ChevronRight,NotebookPen}})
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

const place=document.querySelector('#place')
if(place){
 const scope=document.querySelector('#scope')
 function render(){
  document.querySelector('#targets').hidden=scope.value==='all'
  document.querySelector('#interval').hidden=place.value!=='every'
  document.querySelector('#placementHelp').textContent=({
   manual:'Salve o banner. No editor do artigo, posicione o cursor no parágrafo anterior e escolha o banner na seção Texto.',
   faq:'Aparece somente em artigos com perguntas frequentes.',
   third:'Aparece em artigos com pelo menos três parágrafos.'
  })[place.value]||''
 }
 place.onchange=scope.onchange=render
 render()
}
const ideas=document.querySelector('#ideas')
if(ideas){
 const request=ideas.previousElementSibling
 request.onsubmit=async event=>{
  event.preventDefault()
  const button=request.querySelector('button')
  button.disabled=true;ideas.textContent='Preparando pautas…'
  try{
   const res=await fetch(location.pathname,{method:'POST',body:new FormData(request)})
   const raw=await res.text()
   if(!res.ok)throw Error(raw.length<220?raw:'Confira o acesso à API.')
   const data=JSON.parse(raw)
   ideas.textContent=''
   for(const text of data.ideas){
    const row=document.createElement('section'),link=document.createElement('a')
    row.className='entry';row.textContent=text
    link.className='btn';link.textContent='Usar pauta'
    link.href='?new&pauta='+encodeURIComponent(text)
    row.append(link);ideas.append(row)
   }
  }catch(e){ideas.textContent=e.message}
  finally{button.disabled=false}
 }
}
