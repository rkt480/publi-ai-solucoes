const id=document.currentScript.dataset.id
const key='analytics:'+id
const panel=document.createElement('details')
panel.innerHTML='<summary>Preferências de privacidade</summary><p>Permitir que o Google Analytics meça visitas a este blog?</p><button>Aceitar</button> <button>Recusar</button>'
document.body.append(panel)
panel.open=!localStorage.getItem(key)
panel.querySelectorAll('button').forEach((b,i)=>b.onclick=()=>{
 localStorage.setItem(key,i?'no':'yes')
 location.reload()
})
if(localStorage.getItem(key)==='yes'){
 window.dataLayer=window.dataLayer||[]
 function gtag(){window.dataLayer.push(arguments)}
 gtag('js',new Date())
 gtag('config',id)
 const script=document.createElement('script')
 script.src='https://www.googletagmanager.com/gtag/js?id='+encodeURIComponent(id)
 document.head.append(script)
}
