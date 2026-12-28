function draw(c){
let id=+c.dataset.i,w=c.width=id===0?1500:800,h=c.height=id===0?1000:600,x=c.getContext('2d'),PI=Math.PI
x.scale(w/800,h/600)
const bg=x.createRadialGradient(510,210,0,440,300,530)
bg.addColorStop(0,['#0959ce','#0c7669','#3045bc','#1565af','#4548aa','#216097','#076570','#234498','#18539b','#154bbd'][id]);bg.addColorStop(1,id===9?'#052867':'#03091a')
x.fillStyle=bg;x.fillRect(0,0,800,600)
if(!id||id===4||id===8||id===9){
x.translate(id===9?750:430,id===0?244:290);x.rotate(-.38)
x.globalCompositeOperation='screen'
for(let i=0;i<190;i++){
 let t=i/190*2*PI
 x.beginPath()
 for(let j=0;j<=380;j++){
 let a=j/380*PI*2,r=208+84*Math.cos(t+3*a)+32*Math.sin(3*a),b=120*Math.sin(t+3*a)
 let X=r*Math.cos(a)*1.24,Y=r*Math.sin(a)*.66+b*.66+52*Math.cos(2*a)
 x.lineTo(X,Y)
 }
 x.strokeStyle='hsla('+(id===4?254:208+14*Math.sin(t))+',100%,'+(46+22*Math.cos(t))+'%,'+(.22+.15*Math.sin(t))+')';x.lineWidth=i%15===0?1.8:.65;x.stroke()
}
for(let i=0;i<2400;i++){x.fillStyle='rgba(105,194,255,'+Math.random()*.65+')';x.fillRect(Math.random()*1000-500,Math.random()*760-380,1.4,1.4)}
}else if(id===1||id===5){
x.translate(400,285);x.rotate(-.18)
for(let i=0;i<3;i++){
x.save();x.translate(i*55-80,i*88-80);x.shadowColor='#001125';x.shadowBlur=45;x.shadowOffsetY=18
let g=x.createLinearGradient(-205,0,200,170);g.addColorStop(0,i===2?'#dafff8':'#4af4cd');g.addColorStop(1,i===2?'#59e4cf':'#007d87');x.fillStyle=g;x.beginPath();x.roundRect(-195,-85,390,170,54);x.fill();x.shadowBlur=x.shadowOffsetY=0
if(i===2){x.beginPath();x.moveTo(-140,75);x.lineTo(-140,139);x.lineTo(-60,75);x.fill()}
for(let n=-1;n<=1;n++){x.beginPath();x.arc(n*69,0,16,0,2*PI);x.fillStyle='#084552';x.fill()}x.restore()
}
}else if(id===2||id===6){
x.translate(375,320);x.rotate(-.4);x.scale(.88,1)
for(let n=8;n>0;n--){x.beginPath();x.arc(0,0,n*31,0,PI*2);x.fillStyle=n%2?'#c4e2ff':'#2654f1';x.shadowColor='#001843';x.shadowBlur=24;x.fill()}
x.beginPath();x.moveTo(0,0);x.lineTo(287,-124);x.lineTo(205,-56);x.lineTo(250,40);x.closePath();x.fillStyle='#061537';x.strokeStyle='white';x.lineWidth=7;x.fill();x.stroke()
}else{
x.translate(400,300);x.rotate(-.25)
for(let i=0;i<7;i++){
let y=(i-3)*53,g=x.createLinearGradient(-240,y,235,y);g.addColorStop(0,'#007aff');g.addColorStop(.55,'#60daff');g.addColorStop(1,'#1342fd')
x.beginPath();x.moveTo(-254,y);x.lineTo(0,y-110);x.lineTo(254,y);x.lineTo(0,y+110);x.closePath();x.shadowBlur=30;x.shadowColor='#061134';x.fillStyle=g;x.fill();x.strokeStyle='#b3edff';x.lineWidth=3;x.stroke()
}
}
}

const illustrations=document.querySelectorAll('canvas[data-i]')
if('IntersectionObserver' in window){
 const observer=new IntersectionObserver(entries=>{
  for(const e of entries)if(e.isIntersecting){observer.unobserve(e.target);draw(e.target)}
 },{rootMargin:'150px'})
 illustrations.forEach(c=>observer.observe(c))
}else illustrations.forEach(draw)
