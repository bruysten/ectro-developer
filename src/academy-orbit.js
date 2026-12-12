// Project nested loops of a twisted torus.
export function orbit(canvas){
  const ctx=canvas.getContext('2d'),size=Math.min(1450,Math.round(canvas.clientWidth*Math.min(2,devicePixelRatio)));
  if(!ctx||!size)return;
  canvas.width=canvas.height=size;
  ctx.scale(size/600,size/600);
  ctx.translate(300,300);
  const pi=Math.PI,s=Math.sin,c=Math.cos;
  const motion=matchMedia('(prefers-reduced-motion: reduce)');
  const threads=Array.from({length:176},(_,i)=>{
    const u=i*pi/88, z=s(u)*.52+s(3*u+.6)*.3;
    const color='hsla('+(324+15*s(u*2))+',88%,'+(42+12*s(2*u+.3)-9*z)+'%,'+(.55+.35*z)+')';
    return {u,z,color,cos:c(u),sin:s(u),height:51*s(3*u+.6)};
  }).sort((a,b)=>a.z-b.z);
  const ring=Array.from({length:97},(_,j)=>{
    const v=pi*j/48;
    return {x:95*c(v),y:51*s(v)};
  });
  ctx.fillStyle='rgba(255,244,251,.08)';
  ctx.lineWidth=1.15;
  function draw(phase){
    ctx.clearRect(-300,-300,600,600);
    for(const {u,color,cos,sin,height} of threads){
      const r=168+14*s(3*u+phase),angle=1.5*u+.38+phase,ca=c(angle),sa=s(angle);
      ctx.beginPath();
      for(const {x,y} of ring){
        const radial=r+x*ca-y*sa, z=height+x*sa+y*ca;
        const a=radial*cos, b=radial*sin*.86-z*.51;
        ctx.lineTo(a*.915+b*.404,b*.915-a*.404);
      }
      ctx.fill();
      ctx.strokeStyle=color;
      ctx.stroke();
    }
  }

  // One continuous turn every 18 seconds of visible time.
  let frame,lastTime,phase=.55;
  function tick(time){
    if(!canvas.isConnected){stop();observer.disconnect();return;}
    if(lastTime!==undefined)phase-=(time-lastTime)*2*pi/18000;
    lastTime=time;
    draw(phase);
    frame=requestAnimationFrame(tick);
  }
  function stop(){
    cancelAnimationFrame(frame);
    lastTime=undefined;
    motion.removeEventListener('change',play);
  }
  function play(){
    cancelAnimationFrame(frame);
    lastTime=undefined;
    if(motion.matches)draw(0);
    else frame=requestAnimationFrame(tick);
  }
  const observer=new IntersectionObserver(entries=>{
    stop();
    if(!canvas.isConnected){observer.disconnect();return;}
    if(entries.at(-1).isIntersecting){
      motion.addEventListener('change',play);
      play();
    }
  });
  observer.observe(canvas);
}
