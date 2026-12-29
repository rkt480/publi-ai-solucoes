import {createIcons,MessageCircle,Plus,History,Maximize2,X,Mic,ArrowUp,Copy,Minimize2} from 'lucide'
const root=document.getElementById('guide')
const shadow=root.attachShadow({mode:'open'})
const {base,user,screen,admin,greeting,smart,profile}=root.dataset
shadow.innerHTML=`<link rel="stylesheet" href="${base}/assets/guide.css?v=2">
<button id="launch" title="Abrir assistente" aria-label="Abrir assistente" aria-expanded="false"><i data-lucide="message-circle"></i></button>
<section hidden role="dialog" aria-label="Assistente do blog">
<header><img src="${base}/assets/guide.svg" alt=""><div><b>Sua assistente</b><small>Blog · Somente leitura</small></div>
<button id="new" title="Nova conversa" aria-label="Nova conversa"><i data-lucide="plus"></i></button>
<button id="history" title="Histórico" aria-label="Histórico"><i data-lucide="history"></i></button>
<button id="expand" title="Expandir ou reduzir" aria-label="Expandir ou reduzir"><i data-lucide="maximize-2"></i></button>
<button id="close" title="Fechar" aria-label="Fechar"><i data-lucide="x"></i></button></header>
<label id="switch" hidden><input type="checkbox" id="smart"> Usar OpenAI · consumo de API</label>
<main aria-live="polite"></main><small id="info" role="status"></small>
<form><textarea rows="1" maxlength="450" placeholder="Pergunte sobre o blog…" aria-label="Pergunta"></textarea><button type="button" id="mic" title="Ditar pergunta" aria-label="Ditar pergunta"><i data-lucide="mic"></i></button><button id="send" title="Enviar" aria-label="Enviar"><i data-lucide="arrow-up"></i></button></form></section>`
const $=q=>shadow.querySelector(q)
const icons=()=>createIcons({root:shadow,icons:{MessageCircle,Plus,History,Maximize2,X,Mic,ArrowUp,Copy,Minimize2}})
icons()
const box=$('section'),main=$('main'),input=$('textarea'),info=$('#info')
const key='publi.guide.'+user+'.'+profile
const ai=$('#smart')
$('#switch').hidden=smart!=='1'
ai.checked=smart==='1'&&sessionStorage.getItem(key+'.mode')!=='local'
ai.onchange=()=>{sessionStorage.setItem(key+'.mode',ai.checked?'ai':'local');messages=[];draw()}
function context(){
 if(!ai.checked)return '[]'
 const recent=[]
 for(const m of [...messages].reverse()){
  if(!m.smart)break
  recent.unshift({q:m.question,a:m.text.slice(0,1500)})
  if(recent.length===5)break
 }
 return JSON.stringify(recent)
}
let currentField=''
document.addEventListener('focusin',event=>{
 const target=event.target
 if(!target.matches('input,textarea,select,[contenteditable=true]'))return
 currentField=target.isContentEditable?'body':target.name||target.id||''
})
let sessions=[],busy=false,voice=null,recording=false
try{sessions=JSON.parse(sessionStorage.getItem(key)||'[]')}catch{}
let messages=sessions[0]||[]
function persist(){
 sessions=[messages,...sessions.filter(s=>s!==messages)].slice(0,8)
 try{sessionStorage.setItem(key,JSON.stringify(sessions))}catch{}
}
function make(tag,text,parent=main,cls=''){
 const n=document.createElement(tag);n.textContent=text;n.className=cls;parent.append(n);return n
}
function suggestions(items){
 const area=make('div','',main,'tips')
 for(const text of items)make('button',text,area).onclick=()=>ask(text)
}
function draw(){
 main.replaceChildren();info.textContent=''
 if(!messages.length){
  make('h2',greeting+'!')
  make('p','Posso consultar os dados do blog e mostrar como usar cada tela.',main)
  make('p',ai.checked?'A OpenAI recebe sua pergunta, até cinco trocas recentes e um resumo autorizado do painel. Não envie dados sensíveis. Desmarque para usar apenas respostas locais.':'Modo local por palavras-chave. Não envie senhas ou chaves.',main,'intro')
  suggestions([admin==='1'?'Resuma os números dos últimos 30 dias':'Quantos artigos temos?', 'Quais são os artigos mais lidos?','O que está agendado?','Como usar esta tela?'])
 }else{
  for(const m of messages){
   make('div',m.question,main,'question')
   make('small',[m.mode,m.warning].filter(Boolean).join(' · '))
   const a=make('div',m.text,main,'answer')
   const actions=make('div','',a,'actions')
   if(m.url&&/^\?(new|page=[a-z]+(&days=\d+)?)$/.test(m.url)){
    const link=make('a','Abrir tela ↗',actions);link.href=m.url
   }
   const copy=make('button','Copiar',actions)
   copy.onclick=async()=>{try{await navigator.clipboard.writeText(m.text+(m.url?'\n'+new URL(m.url,location.href):''));copy.textContent='Copiado'}catch{info.textContent='Selecione o texto para copiar.'}}
  }
  suggestions(messages.at(-1).suggest||[])
  main.scrollTop=main.querySelectorAll('.question')[messages.length-1].offsetTop-main.offsetTop-10
 }
}
async function ask(text){
 if(busy||!text.trim())return
 if(/sk-[a-z0-9_-]{12,}/i.test(text)){info.textContent='Remova a chave antes de enviar.';return}
 const last=messages.at(-1)
 busy=true;ai.disabled=true;input.value='';info.textContent=ai.checked?'Analisando com a OpenAI…':'Consultando o painel…'
 make('div',text,main,'question');main.scrollTop=main.scrollHeight
 try{
  const body=new URLSearchParams({csrf:document.querySelector('#sidebar input[name=csrf]').value,op:'guide',field:currentField,smart:ai.checked?'1':'0',context:context(),post:document.querySelector('#writing input[name=id]')?.value||'0',question:text,screen,previous:last?.intent||'',days:last?.days||30})
  const res=await fetch(location.pathname,{method:'POST',body})
  if(!res.ok)throw Error()
  const reply=await res.json()
  messages.push({...reply,smart:reply.mode==='OpenAI',question:text})
  if(messages.length>20)messages.shift()
  persist();draw()
 }catch{draw();input.value=text;info.textContent='Não consegui consultar agora. Confira a conexão e a sessão.'}
 finally{busy=false;ai.disabled=false;input.focus()}
}
function toggle(open){
 if(!open&&recording)voice.abort()
 box.hidden=!open;$('#launch').hidden=open
 $('#launch').setAttribute('aria-expanded',String(open))
 if(open){draw();input.focus()}else $('#launch').focus()
}
$('#launch').onclick=()=>toggle(true)
$('#close').onclick=()=>toggle(false)
$('#expand').onclick=()=>box.classList.toggle('wide')
$('#new').onclick=()=>{if(!busy){messages=[];input.value='';draw();input.focus()}}
$('#history').onclick=()=>{
 if(busy)return
 main.replaceChildren();make('h2','Histórico desta sessão')
 if(!sessions.length)make('p','Nenhuma conversa nesta aba.')
 for(const s of sessions)make('button',s[0].question,main,'session').onclick=()=>{messages=s;draw()}
 make('button','Voltar',main,'session').onclick=draw
 if(sessions.length)make('button','Limpar histórico',main,'session').onclick=()=>{sessions=[];messages=[];sessionStorage.removeItem(key);draw()}
}
$('form').onsubmit=e=>{e.preventDefault();ask(input.value.trim())}
shadow.addEventListener('keydown',e=>{
 if(e.key==='Escape')toggle(false)
 if(e.target===input&&e.key==='Enter'&&!e.shiftKey&&!e.isComposing){e.preventDefault();ask(input.value.trim())}
})
const Speech=window.SpeechRecognition||window.webkitSpeechRecognition
$('#mic').onclick=()=>{
 if(!Speech){info.textContent='Ditado indisponível neste navegador. Use o microfone do teclado.';return}
 if(recording){voice.stop();return}
 try{
  voice=new Speech();voice.lang='pt-BR'
  voice.onresult=e=>{input.value=(input.value+' '+e.results[0][0].transcript).trim().slice(0,450);info.textContent='Revise e envie sua pergunta.';input.focus()}
  voice.onerror=()=>info.textContent='Não consegui ouvir. Confira a permissão do microfone.'
  voice.onend=()=>{recording=false;$('#mic').classList.remove('active');if(info.textContent.startsWith('Ouvindo'))info.textContent=''}
  voice.start();recording=true;$('#mic').classList.add('active');info.textContent='Ouvindo… Clique no microfone para parar.'
 }catch{info.textContent='Ditado indisponível. Digite sua pergunta.'}
}
document.querySelector('#sidebar footer form').addEventListener('submit',()=>sessionStorage.removeItem(key))
