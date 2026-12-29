import {onCLS,onLCP,onINP,onTTFB} from 'web-vitals'
const {url,post}=document.currentScript.dataset
function report({name,value}){
 if(document.visibilityState==='prerender'||!Number.isFinite(value))return
 navigator.sendBeacon?.(url,new URLSearchParams({post,name,value}))
}
for(const metric of [onCLS,onLCP,onINP,onTTFB])metric(report)
