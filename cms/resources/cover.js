export function coverTools(form){
 const el=id=>document.getElementById(id)
 const button=el('generateCover')
 if(!button)return null
 const panel=el('coverReview'),canvas=panel.querySelector('canvas'),message=panel.querySelector('p')
 const use=el('useCover'),drop=el('dropCover'),apply=el('apply')
 const file=form.elements.namedItem('image'),alt=form.elements.namedItem('alt')
 let candidate=null,combined=false,busy=false,assigned=null,oldAlt=''
 function reset(){
  candidate=null;combined=false
  button.after(panel)
  canvas.hidden=use.hidden=drop.hidden=true
  message.textContent=''
 }
 function attach(){
  if(!candidate)return
  const dt=new DataTransfer()
  dt.items.add(candidate.file)
  file.files=dt.files
  if(!assigned)oldAlt=alt.value
  assigned=file.files[0]
  alt.value=('Imagem de capa sobre '+candidate.title).slice(0,240)
  candidate=null;combined=false
  button.after(panel)
  message.textContent='Capa selecionada. Ajuste o texto alternativo para descrever a imagem. Ela será enviada ao salvar.'
  use.hidden=true
  form.dispatchEvent(new Event('input'))
 }
 function pending(state){
  busy=state
  for(const id of ['apply','dismiss','full','optimize','import','generateCover','save'])if(el(id))el(id).disabled=state
 }
 async function generate(title,together=false){
  if(busy)return
  if(!title){message.textContent='Preencha o título do artigo primeiro.';return}
  reset();combined=together
  if(together)el('proposal').prepend(panel)
  pending(true)
  message.textContent='Gerando a capa… Mantenha esta página aberta.'
  try{
   const body=new URLSearchParams({op:'ai-cover',csrf:form.elements.namedItem('csrf').value,brief:title})
   const res=await fetch(location.pathname,{method:'POST',body})
   if(!res.ok||!res.headers.get('content-type')?.startsWith('image/jpeg')){
    const text=await res.text()
    throw Error(text.length<230&&!text.includes('<')?text:'Não foi possível gerar a imagem. Confira a sessão e as permissões da API.')
   }
   const bitmap=await createImageBitmap(await res.blob())
   const scale=Math.max(1600/bitmap.width,900/bitmap.height)
   const w=bitmap.width*scale,h=bitmap.height*scale
   canvas.getContext('2d').drawImage(bitmap,(1600-w)/2,(900-h)/2,w,h)
   bitmap.close()
   const blob=await new Promise(done=>canvas.toBlob(done,'image/jpeg',.91))
   if(!blob)throw Error('Falha ao preparar a capa.')
   candidate={title,file:new File([blob],'capa-1600x900.jpg',{type:'image/jpeg'})}
   canvas.hidden=drop.hidden=false;use.hidden=together
   message.textContent=together?'A capa será incluída ao aplicar o artigo. Você pode descartá-la e manter o texto.':'Confira o enquadramento e clique em Usar esta capa.'
  }catch(e){message.textContent=e.message+(together?' Você ainda pode aplicar o artigo e gerar a capa depois.':'')}
  finally{pending(false)}
 }
 button.onclick=()=>generate(form.elements.namedItem('title').value.trim())
 use.onclick=attach
 drop.onclick=()=>{
  if(!candidate&&assigned){file.value='';alt.value=oldAlt;assigned=null}
  reset()
 }
 file.addEventListener('change',()=>{assigned=null;reset()})
 form.addEventListener('submit',e=>{
  if(busy||candidate){e.preventDefault();panel.scrollIntoView({block:'center'});message.textContent=busy?'Aguarde a geração da capa.':'Aplique ou descarte a sugestão antes de salvar.'}
 })
 reset()
 return {generate,apply:()=>{if(combined){if(candidate)attach();else reset()}},cancel:()=>{if(combined)reset()}}
}
