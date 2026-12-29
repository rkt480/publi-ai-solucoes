;(()=>{
 const id=document.currentScript.dataset.id
 if(!/^(G|GTM)-[A-Z0-9]+$/.test(id))return
 if(window.__publiAnalytics)return
 let choice
 try{choice=localStorage.getItem('analytics:'+id)}catch{}
 if(choice==='no')return
 window.__publiAnalytics=true
 const layer=window.dataLayer=window.dataLayer||[]
 function gtag(){layer.push(arguments)}
 gtag('consent','default',{
  analytics_storage:choice==='yes'?'granted':'denied',
  ad_storage:'denied',ad_user_data:'denied',ad_personalization:'denied'
 })
 const script=document.createElement('script')
 script.async=true
 if(id.startsWith('GTM-')){
  layer.push({'gtm.start':Date.now(),event:'gtm.js'})
  script.src='https://www.googletagmanager.com/gtm.js?id='+id
 }else{
  gtag('js',new Date())
  gtag('config',id)
  script.src='https://www.googletagmanager.com/gtag/js?id='+id
 }
 document.head.append(script)
})()
