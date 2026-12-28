import {coverTools} from './cover.js'
export function assistant(editor,form){
 const el=id=>document.getElementById(id)
 const field=k=>form.elements.namedItem(k)
 const notice=t=>el('notice').textContent=t
 const titles={title:'Título',slug:'Endereço',summary:'Resumo',seoTitle:'Título SEO',description:'Descrição',focus:'Termo principal',secondary:'Termos secundários',socialTitle:'Título social',socialText:'Texto social',entities:'Assuntos',answer:'Resposta curta',cta:'Botão'}
 const isEdit=Number(field('id').value)>0
 const source=()=>[field('title').value,editor.getText()].join('\n').trim()
 const cover=coverTools(form)
 let pending
 function preview(data,full){
  if(!data||Object.keys(titles).some(k=>typeof data[k]!=='string')||!data.title.trim()||!Array.isArray(data.faq)||data.faq.length>20||data.faq.some(x=>!x||typeof x.question!=='string'||typeof x.reply!=='string'||!x.question.trim()||!x.reply.trim()))throw Error('Confira o JSON. Use o formato gerado pelo prompt do painel.')
  if(full&&(!Array.isArray(data.blocks)||!data.blocks.length||data.blocks.some(b=>!b||!['paragraph','h2','h3'].includes(b.type)||typeof b.text!=='string'||!b.text.trim())))throw Error('O artigo precisa conter parágrafos ou subtítulos válidos.')
  data.slug=data.slug.normalize('NFD').toLowerCase().replace(/[\u0300-\u036f]/g,'').replace(/[^a-z0-9]+/g,'-').slice(0,180).replace(/^-+|-+$/g,'')
  if(!data.slug)throw Error('Confira o endereço sugerido.')
  const lines=Object.entries(titles).map(([k,label])=>label+' · '+data[k])
  if(full)lines.push(...data.blocks.map(b=>b.text))
  lines.push(...data.faq.map(x=>x.question+'\n'+x.reply))
  el('proposal').querySelector('pre').textContent=lines.join('\n\n')
  pending={data,full}
  el('proposal').hidden=false
  notice((full?'Ao aplicar, o corpo do artigo e os campos editoriais serão substituídos. ':'O corpo e o título existente serão mantidos. ')+(isEdit?'O endereço atual será preservado. ':'')+'Revise o SEO e as perguntas antes de salvar.')
 }
 function close(){cover?.cancel();el('proposal').hidden=true;pending=null;notice('')}
 el('dismiss').onclick=close
 el('apply').onclick=()=>{
  const {data,full}=pending
  if(full){
   editor.commands.setContent({type:'doc',content:data.blocks.map(b=>({
    type:b.type==='paragraph'?'paragraph':'heading',attrs:{level:b.type==='h3'?3:2},content:[{type:'text',text:b.text}]
   }))})
   field('body').value=editor.getHTML()
  }
  for(const k of Object.keys(titles)){
   if(k==='slug'&&(isEdit||(!full&&field(k).value)))continue
   if(!full&&k==='title'&&field(k).value)continue
   if(k==='cta'&&field(k).value)continue
   field(k).value=data[k]
  }
  const faq=el('faq')
  while(faq.children.length>2)faq.lastElementChild.remove()
  const pairs=data.faq.length?data.faq:[{question:'',reply:''}]
  pairs.forEach(({question,reply},i)=>{
   if(i)el('more').click()
   faq.children[i*2].querySelector('input').value=question
   faq.children[i*2+1].querySelector('input').value=reply
  })
  if(!isEdit){
   field('status').value='rascunho'
   if(field('kind').value==='artigo'){field('schema').value='BlogPosting';field('toc').checked=true}
  }
  form.dispatchEvent(new Event('input'))
  cover?.apply()
  close()
  notice('Sugestão aplicada. Revise as informações, os links e a imagem. Nada foi salvo ainda.')
  field('title').focus()
 }
 for(const full of [true,false]){
  el(full?'copyPrompt':'copySeo').onclick=async()=>{
   const prompt=el('templates').children[full?0:1].textContent+'\nPedido: '+el('brief').value+(full?'':'\nTexto: '+source())
   try{await navigator.clipboard.writeText(prompt);notice('Prompt copiado. Cole em um chat e traga a resposta JSON para este painel.')}
   catch{el('imported').value=prompt;el('imported').select();notice('Copie o texto selecionado e depois substitua pela resposta.')}
  }
  const button=el(full?'full':'optimize')
  if(!button)continue
  button.onclick=async()=>{
   const brief=el('brief').value.trim()
   if(full?!brief:!editor.getText().trim())return notice(full?'Descreva o artigo desejado.':'Cole o texto no editor antes de gerar o SEO.')
   close()
   el('full').disabled=el('optimize').disabled=true
   notice('Preparando uma sugestão para revisão…')
   try{
    const body=new URLSearchParams({csrf:field('csrf').value,op:'ai-generate',mode:full?'full':'seo',brief,source:full?'':source()})
    const res=await fetch(location.pathname,{method:'POST',body})
    const raw=await res.text()
    if(!res.ok)throw Error(raw.length<200?raw:'Falha ao consultar a API. Confira a sessão e a configuração.')
    const result=JSON.parse(raw)
    preview(result,full)
    if(full&&el('withCover')?.checked)await cover?.generate(result.title,true)
   }catch(e){notice(e instanceof SyntaxError?'Resposta inválida. Confira sua sessão.':e.message)}
   finally{el('full').disabled=el('optimize').disabled=false}
  }
 }
 el('import').onclick=()=>{
  close()
  try{
   const data=JSON.parse(el('imported').value.trim().replace(/^```(?:json)?\s*/i,'').replace(/\s*```$/,''))
   preview(data,Array.isArray(data.blocks))
  }catch(e){notice(e instanceof SyntaxError?'Cole o JSON completo, sem comentários adicionais.':e.message)}
 }
}
