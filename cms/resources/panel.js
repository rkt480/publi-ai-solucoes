import {createIcons,Mail,Lock,Globe,Image,FileText,SquarePen,CalendarDays,Trash2,Pause,Play,RotateCcw,Eye,LayoutDashboard,ClipboardCheck,Target,ChartNoAxesCombined,Database,Search,Users,Settings,LogOut,History,Sparkles,Menu,UserRound,ArrowUpRight,ChevronRight,NotebookPen} from 'lucide'
createIcons({icons:{Mail,Lock,Globe,Image,FileText,SquarePen,CalendarDays,Trash2,Pause,Play,RotateCcw,Eye,LayoutDashboard,ClipboardCheck,Target,ChartNoAxesCombined,Database,Search,Users,Settings,LogOut,History,Sparkles,Menu,UserRound,ArrowUpRight,ChevronRight,NotebookPen}})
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
document.addEventListener('submit',async event=>{
 const button=event.submitter
 if(button?.name!=='action'||button.value!=='generate')return
 event.preventDefault()
 if(!confirm('Gerar três pautas com a OpenAI? Esta ação pode gerar custos. Serão enviados o termo e suas métricas, o perfil do negócio, títulos publicados, temas salvos, abordagens anteriores e a orientação opcional.'))return
 const form=event.target,body=new FormData(form)
 body.set('action','generate')
 body.set('confirmed','1')
 const message=form.querySelector('[role=status]')||document.createElement('p')
 message.setAttribute('role','status')
 form.append(message)
 message.textContent='Preparando três alternativas de pauta…'
 const buttons=form.querySelectorAll('button')
 buttons.forEach(b=>b.disabled=true)
 try{
  const response=await fetch(location.pathname,{method:'POST',body})
  const text=await response.text()
  if(!response.ok&&text.length<240){message.textContent=text;return}
  const {url}=JSON.parse(text)
  if(!url)throw Error()
  location.assign(url)
 }catch{message.textContent='Não foi possível confirmar a geração. Consulte o banco de pautas antes de tentar novamente.'}
 finally{buttons.forEach(b=>b.disabled=false)}
})
const research=document.querySelector('#research form')
if(research){
 const {seed,limit,confirmDfs}=research.elements
 const total=document.querySelector('#dfsTotal'),submit=research.querySelector('button')
 function estimate(){
  const words=[...new FormData(research).getAll('topics[]'),...seed.value.split(/[,;\r\n]+/)].map(w=>w.trim()).filter(Boolean)
  const unique=new Map(words.map(w=>[w.replace(/[A-Z]/g,c=>c.toLowerCase()),w]))
  const count=unique.size
  research.elements.seedCount.value=count
  document.querySelector('#dfsPreview').replaceChildren(...Array.from(unique.values()).slice(0,12).map(word=>{
   const li=document.createElement('li')
   li.textContent=word
   return li
  }))
  const cost=count*Number(limit.selectedOptions[0].dataset.price)/100000
  const warning=count>12?'Escolha até 12 temas.':words.some(w=>new TextEncoder().encode(w).length>200)?'Encurte os temas para até 200 bytes.':''
  total.textContent=warning||count+' '+(count===1?'tema':'temas')+' · Total estimado US$ '+cost.toFixed(5).replace('.',',')
  if(submit)submit.disabled=!count||!!warning
 }
 research.addEventListener('input',e=>{
  if(confirmDfs&&e.target!==confirmDfs)confirmDfs.checked=false
  estimate()
 })
 research.addEventListener('submit',()=>{submit.disabled=true;submit.textContent='Pesquisando…'})
 window.addEventListener('pageshow',()=>{if(confirmDfs)confirmDfs.checked=false;estimate()})
 estimate()
}

document.addEventListener('submit',event=>{
 const button=event.submitter
 if(button?.name!=='change')return
 const title=button.closest('.entry').querySelector('strong').textContent
 if(!confirm(button.title+' “'+title+'”?'))event.preventDefault()
})
if(place){
 const banner=place.form
 const err=document.createElement('p')
 err.setAttribute('role','alert')
 err.style.color='#a22525'
 const submit=banner.querySelector('button')
 banner.elements.desktop.required=!Number(banner.elements.campaign.value)
 banner.addEventListener('submit',async e=>{
  e.preventDefault()
  if(submit.disabled)return
  err.remove()
  submit.disabled=true
  try{
   const res=await fetch(location.pathname,{method:'POST',headers:{'X-Banner-Form':'1'},body:new FormData(banner)})
   const raw=await res.text()
   const result=res.headers.get('content-type')?.includes('application/json')?JSON.parse(raw):{}
   if(res.ok&&result.saved){location.assign('?page=banners');return}
   const field=result.field&&banner.elements.namedItem(result.field)
   err.textContent=result.message||(!res.ok&&raw.length<210&&raw?raw:'Não foi possível confirmar o salvamento. Confira a lista de banners antes de repetir.')
   if(field){field.closest('label').after(err);field.focus()}
   else submit.before(err)
   err.scrollIntoView({block:'center'})
  }catch{
   err.textContent='Falha de comunicação. Confira a lista de banners antes de repetir.'
   submit.before(err)
  }finally{submit.disabled=false}
 })
}

const showPass=document.querySelector('#showPass')
if(showPass)showPass.onclick=()=>{
 const input=document.getElementById('password')
 input.type=input.type==='password'?'text':'password'
 showPass.textContent=input.type==='password'?'Mostrar':'Ocultar'
}
