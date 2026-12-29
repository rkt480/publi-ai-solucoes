export function workspace(editor,form){
 const el=id=>document.getElementById(id),field=k=>form.elements.namedItem(k)
 const note=el('draftInfo'),resume=el('resumeDraft')
 let hold=!!resume,timer,busy=false,again=false,saving=false
 const idea=new URLSearchParams(location.search).get('pauta')
 if(idea)el('brief').value=idea
 async function post(op,extra={}){
  const body=new URLSearchParams({op,csrf:field('csrf').value,id:field('id').value,plan:field('plan')?.value||'',...extra})
  const res=await fetch(location.pathname,{method:'POST',body})
  if(!res.ok)throw Error()
  return res.json()
 }
 function schedule(){
  if(hold||saving)return
  clearTimeout(timer);timer=setTimeout(store,2400)
  note.textContent='Alterações pendentes…'
 }
 async function store(){
  if(saving||hold)return
  if(busy){again=true;return}
  busy=true
  const fields=[...new FormData(form)].filter(([k,v])=>typeof v==='string'&&!['csrf','id','op','plan','restore'].includes(k))
  try{
   await post('draft',{fields:JSON.stringify(fields)})
   note.textContent='Cópia privada salva às '+new Date().toLocaleTimeString('pt-BR')+' · arquivos de capa não incluídos.'
  }catch{note.textContent='Não foi possível salvar a cópia. Salve manualmente antes de sair.'}
  finally{busy=false;if(again){again=false;schedule()}}
 }
 form.addEventListener('submit',e=>{if(!e.defaultPrevented){saving=true;clearTimeout(timer)}})
 form.addEventListener('input',schedule)
 form.addEventListener('change',schedule)
 editor.on('update',schedule)
 function unlock(){hold=false;resume.closest('details').remove();schedule()}
 if(resume){
  el('forgetDraft').onclick=async()=>{
   try{await post('forget');hold=false;resume.closest('details').remove();note.textContent='Cópia descartada.'}catch{note.textContent='Não foi possível descartar a cópia.'}
  }
  resume.onclick=()=>{
   const data=JSON.parse(resume.dataset.draft)
   const faq=el('faq')
   while(faq.children.length>2)faq.lastElementChild.remove()
   const n=data.filter(([k])=>k==='question[]').length
   for(let i=1;i<n;i++)el('more').click()
   const indexes={}
   for(const key of ['toc','noindex'])field(key).checked=false
   for(const [k,v] of data){
    if(['csrf','op','id','plan','restore','status','image'].includes(k))continue
    if(k==='body'){editor.commands.setContent(v);field('body').value=editor.getHTML();continue}
    const controls=Array.from(form.elements).filter(x=>x.name===k)
    const i=indexes[k]||0;indexes[k]=i+1
    const control=controls[i]
    if(!control)continue
    if(control.type==='checkbox')control.checked=true
    else control.value=v
   }
   if(!Number(field('id').value))field('status').value='rascunho'
   unlock();form.dispatchEvent(new Event('input'))
  }
 }
 el('reviewLocal').onclick=async()=>{
  const result=el('localResult')
  result.textContent='Comparando…'
  try{
   const data=await post('review',{heading:field('title').value,focus:field('focus').value,text:editor.getHTML()})
   result.textContent=data.tips.join(' · ')||'Nenhum conflito detectado na comparação interna.'
   for(const link of data.links){
    const b=document.createElement('button')
    b.type='button';b.textContent='Inserir link · '+link.title
    b.onclick=()=>{
     const chain=editor.chain().focus()
     if(editor.state.selection.empty)chain.insertContent({type:'text',text:link.title,marks:[{type:'link',attrs:{href:link.url}}]}).run()
     else chain.setLink({href:link.url}).run()
     b.disabled=true;b.textContent='Link inserido'
    }
    result.append(document.createElement('br'),b)
   }
   if(!data.links.length)result.append(' Sem novos links relacionados para sugerir.')
  }catch{result.textContent='Não foi possível comparar agora. Confira sua sessão.'}
 }
}
