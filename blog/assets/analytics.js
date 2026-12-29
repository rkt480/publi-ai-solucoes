;(()=>{
 const id=document.currentScript.dataset.id
 if(!/^(G|GTM)-[A-Z0-9]+$/.test(id))return
 const key='analytics:'+id
 const panel=document.createElement('details')
 panel.className='analytics-choice'
 panel.innerHTML='<summary>Preferências de privacidade</summary><p>Permitir que o Google Analytics meça visitas a este blog?</p><button>Aceitar</button> <button>Recusar</button>'
 document.body.append(panel)
 let choice
 try{choice=localStorage.getItem(key)}catch{}
 panel.open=!choice
 panel.classList.toggle('pending',!choice)
 panel.querySelectorAll('button').forEach((button,index)=>button.onclick=()=>{
  try{localStorage.setItem(key,index?'no':'yes')}
  catch{panel.querySelector('p').textContent='O navegador bloqueou o salvamento da preferência.';return}
  panel.open=false
  panel.classList.remove('pending')
  if(index&&choice==='yes')location.reload()
  if(!index)start()
  choice=index?'no':'yes'
 })
 let started=false
 if(choice==='yes')start()
 function start(){
 if(started)return
 started=true
 const layer=window.dataLayer=window.dataLayer||[]
 const script=document.createElement('script')
 script.async=true
 if(id.startsWith('GTM-')){
  layer.push({'gtm.start':Date.now(),event:'gtm.js'})
  script.src='https://www.googletagmanager.com/gtm.js?id='+id
 }else{
  function gtag(){layer.push(arguments)}
  gtag('js',new Date())
  gtag('config',id)
  script.src='https://www.googletagmanager.com/gtag/js?id='+id
 }
 document.head.append(script)
 }
})()
