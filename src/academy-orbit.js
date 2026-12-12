// Project nested loops of a twisted torus. Motion ends after the intro.
export function orbit(canvas){
  const ctx=canvas.getContext('2d'),size=Math.min(1450,Math.round(canvas.clientWidth*Math.min(2,devicePixelRatio)));
  if(!ctx||!size)return;
  canvas.width=canvas.height=size;
  ctx.scale(size/600,size/600);
  ctx.translate(300,300);
  const pi=Math.PI,s=Math.sin,c=Math.cos, start=performance.now();
  function draw(time){
    if(!canvas.isConnected)return;
    const t=matchMedia('(prefers-reduced-motion: reduce)').matches?1:Math.min(1,(time-start)/2400);
    const phase=.55*(1-t)**3;
    ctx.clearRect(-300,-300,600,600);
    const threads=[];
    for(let i=0;i<176;i++){
      const u=i*pi/88, r=168+14*s(3*u+phase),angle=1.5*u+.38+phase;
      const path=new Path2D();
      for(let j=0;j<=96;j++){
        const v=pi*j/48,x=95*c(v),y=51*s(v);
        const radial=r+x*c(angle)-y*s(angle), z=51*s(3*u+.6)+x*s(angle)+y*c(angle);
        const a=radial*c(u), b=radial*s(u)*.86-z*.51;
        const X=a*.915+b*.404, Y=b*.915-a*.404;
        if(!j)path.moveTo(X,Y);else path.lineTo(X,Y);
      }
      threads.push({path,z:s(u)*.52+s(3*u+.6)*.3,u});
    }
    threads.sort((a,b)=>a.z-b.z);
    for(const {path,z,u} of threads){
      ctx.fillStyle='rgba(255,244,251,.08)';ctx.fill(path);
      ctx.strokeStyle='hsla('+(324+15*s(u*2))+',88%,'+(42+12*s(2*u+.3)-9*z)+'%,'+(.55+.35*z)+')';
      ctx.lineWidth=1.15;ctx.stroke(path);
    }
    if(t<1)requestAnimationFrame(draw);
  }
  draw(start);
}
