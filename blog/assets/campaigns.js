const endpoint=document.currentScript.dataset.endpoint
document.querySelectorAll('[data-campaign]').forEach(link=>{
 const image=link.querySelector('img')
 const send=event=>{
  const body=new URLSearchParams({id:link.dataset.campaign,event})
  if(!navigator.sendBeacon?.(endpoint,body))fetch(endpoint,{method:'POST',body,keepalive:true}).catch(()=>{})
 }
 let seen=false
 function view(){if(!seen){seen=true;send('view')}}
 const observe=()=>{
  if(!window.IntersectionObserver)return
  const observer=new IntersectionObserver(entries=>{
   if(entries.some(entry=>entry.intersectionRatio>=0.5)){view();observer.disconnect()}
  },{threshold:.5})
  observer.observe(image)
 }
 if(image.complete&&image.naturalWidth)observe()
 else image.addEventListener('load',observe,{once:true})
 function click(){view();send('click')}
 link.addEventListener('click',click)
 link.addEventListener('auxclick',e=>{if(e.button===1)click()})
})
