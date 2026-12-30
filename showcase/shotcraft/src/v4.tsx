import React from 'react';
import {AbsoluteFill,Audio,Easing,Img,interpolate,Sequence,staticFile,useCurrentFrame} from 'remotion';
import {FONT_CSS,Outro,PageShot} from './video';

// The measured score has a 120 BPM grid and a kick phase near 0.05s.
// Frame quantization at 30 fps puts cut frames within 1.5 frames of the grid.
const beatF=(n:number)=>Math.round((0.05+n*0.5)*30);
const cuts=[0,beatF(12),beatF(20),beatF(34),beatF(46),beatF(54),beatF(62),beatF(72),beatF(80),beatF(90),beatF(100),beatF(112),1800];
const BG='#0f3234', INK='#10292b', MINT='#c3ebdc', SURFACE='#eaf0ed';
const clamp={extrapolateLeft:'clamp',extrapolateRight:'clamp'} as const;
const ease=Easing.bezier(0,0,.2,1);
const seg=(f:number,a:number,b:number)=>interpolate(f,[a,b],[0,1],{...clamp,easing:ease});
const lerp=(a:number,b:number,t:number)=>a+(b-a)*t;
const Caption:React.FC<{title:string;subtitle:string;light?:boolean}>=({title,subtitle,light=false})=><div style={{position:'absolute',zIndex:5,left:90,top:40,color:light?INK:'#f0fff7',fontFamily:'Bricolage, Arial',fontSize:64,fontWeight:700,letterSpacing:'-.035em'}}>{title}<div style={{fontFamily:'Instrument, Arial',fontSize:34,fontWeight:500,color:light?'#50736b':'#a6cec2',marginTop:5}}>{subtitle}</div></div>;
const Demo:React.FC=()=> <div style={{position:'absolute',right:34,top:28,zIndex:8,color:MINT,fontFamily:'Instrument, Arial',fontWeight:700,fontSize:32,padding:'11px 18px',borderRadius:99,background:'rgba(15,50,52,.85)',border:'1px solid rgba(195,235,220,.4)'}}>DEMO DATA · SYNTHETIC RECORDS</div>;

// Aurora bloom → dark flip. Geometry and normalized timing follow the card's
// four-layer rise and quick 0.57–0.64 flip, recolored as one Leadova teal set.
export const AuroraTurn:React.FC=()=>{
  const f=useCurrentFrame(),t=f/182,rise=seg(t,.04,.56),flip=interpolate(t,[.56,.62],[0,1],clamp);
  const rgb=(a:number,b:number)=>Math.round(lerp(a,b,flip));
  const first=['Scattered','signals.'],second=['One','clear','next step.'];
  const blob=(color:string,left:string,bottom:string,width:string,height:string)=>({position:'absolute' as const,left,bottom,width,height,borderRadius:'50%',background:`radial-gradient(ellipse,${color},transparent 68%)`,filter:'blur(60px)'});
  return <AbsoluteFill style={{background:`rgb(${rgb(234,9)},${rgb(240,27)},${rgb(237,29)})`,overflow:'hidden'}}>
    <div style={{position:'absolute',inset:'-10%',transform:`translateY(${lerp(32,-6,rise)}%) scale(${lerp(1,1.25,rise)*(1-.06*flip)})`,opacity:1-.6*flip}}>
      <div style={blob('rgba(21,115,103,.72)','8%','-45%','90%','85%')}/>
      <div style={blob('rgba(67,188,159,.70)','22%','-36%','60%','58%')}/>
      <div style={{...blob('rgba(173,246,214,.85)','32%','-18%','44%','46%'),transform:`translateX(${Math.sin(t*Math.PI*2.2)*8}%)`}}/>
      <div style={{...blob('rgba(255,255,255,.78)','-12%','-40%','64%','60%'),opacity:1-flip}}/>
    </div>
    <div style={{position:'absolute',inset:0,display:'grid',placeItems:'center',fontFamily:'Bricolage, Arial',fontSize:116,fontWeight:750,letterSpacing:'-.05em'}}>
      <div style={{position:'absolute',display:'flex',gap:22}}>{first.map((w,i)=>{const o=seg(t,.40+i*.04,.50+i*.04);return <span key={w} style={{color:INK,opacity:1-o,filter:`blur(${o*8}px)`,transform:`translateY(${-10*o}px)`}}>{w}</span>})}</div>
      <div style={{position:'absolute',display:'flex',gap:21}}>{second.map((w,i)=>{const a=seg(t,.70+i*.045,.81+i*.045);return <span key={w} style={{color:'#f0fff8',opacity:a,filter:`blur(${(1-a)*8}px)`,transform:`translateY(${12*(1-a)}px)`}}>{w}</span>})}</div>
    </div>
    <div style={{position:'absolute',left:90,bottom:55,fontFamily:'Instrument, Arial',fontSize:23,fontWeight:700,letterSpacing:5,color:flip?'#a4d7c7':'#34695d'}}>LEADOVA · PRODUCT DEMO</div>
    <Demo/>
  </AbsoluteFill>;
};

// Single-select gray press frame and five-frame reverse-black confirmation.
// This depicts the service lens in the real discovery UI, not a billing choice.
export const ServiceSelection:React.FC=()=>{
  const f=useCurrentFrame(),select=56,black=interpolate(f,[57,62],[0,1],clamp),fade=seg(f,57,66),rise=seg(f,101,119);
  const names=['Website','SEO','Business Profile','Google Ads','Meta Ads'];
  const positions=[{x:330,y:410,w:340},{x:790,y:410,w:340},{x:1250,y:410,w:340},{x:560,y:555,w:340},{x:1020,y:555,w:340}];
  return <AbsoluteFill style={{background:`rgb(${Math.round(lerp(234,12,black))},${Math.round(lerp(240,37,black))},${Math.round(lerp(237,37,black))})`,fontFamily:'Instrument, Arial',overflow:'hidden'}}>
    <Caption title="Choose the service lens" subtitle="Focus the search before reviewing opportunities" light={black<.5}/>
    {names.map((n,i)=>{const enter=seg(f,8+i*3,24+i*3),sel=i===0,dim=sel?1:1-.82*fade;const pulse=sel&&f>=57&&f<=66?1+.04*Math.sin(Math.PI*(f-57)/9):1;return <div key={n} style={{position:'absolute',left:positions[i].x,top:positions[i].y,width:positions[i].w,boxSizing:'border-box',padding:'27px 12px',textAlign:'center',borderRadius:60,background:sel&&black>0?`rgb(${Math.round(lerp(255,15,black))},${Math.round(lerp(255,61,black))},${Math.round(lerp(255,57,black))})`:'#fff',border:'1px solid #ccded7',boxShadow:'0 10px 25px rgba(11,47,42,.12)',color:sel&&black>.5?'#fff':INK,fontSize:31,fontWeight:700,opacity:enter*dim,transform:sel?`translateY(${-90*rise}px) scale(${pulse*(1-.08*rise)})`:`translateY(${25*(1-enter)}px)`,whiteSpace:'nowrap'}}>{n}{sel&&f===select&&<div style={{position:'absolute',inset:0,borderRadius:60,background:'rgba(120,128,146,.5)'}}/>}</div>})}
    {f>=24&&f<83&&<svg width="54" height="60" viewBox="0 0 49 56" style={{position:'absolute',left:lerp(1540,580,seg(f,26,54)),top:lerp(870,463,seg(f,26,54))-50*Math.sin(Math.PI*seg(f,26,54)),zIndex:6,transform:`scale(${f>=55&&f<62?.85:1})`,filter:'drop-shadow(0 6px 8px rgba(0,0,0,.35))'}}><path d="M4 3v39l11-10 8 19 9-4-8-18 15 1L4 3Z" fill="#fff" stroke="#103b38" strokeWidth="4" strokeLinejoin="round"/></svg>}
    {f>=112&&<div style={{position:'absolute',left:0,right:0,top:700,textAlign:'center',fontFamily:'Bricolage, Arial',fontSize:59,fontWeight:700,color:'#e8fff4',opacity:seg(f,112,119)}}>Website opportunities, in context.</div>}
    <Demo/>
  </AbsoluteFill>;
};

const bez=(a:number,b:number,c:number,t:number)=>(1-t)*(1-t)*a+2*(1-t)*t*b+t*t*c;
// Adapted panel-to-canvas: a real directory row flies from a list into a card
// that represents its linked opportunity. This is a narrative diagram, not UI.
export const CanvasMaterialization:React.FC=()=>{
  const f=useCurrentFrame(),rowIn=seg(f,0,25),fly=seg(f,58,111),shape=seg(f,63,114),landing=seg(f,112,135);
  const x=bez(420,960,1387,fly),y=bez(560,190,570,fly);
  return <AbsoluteFill style={{background:SURFACE,fontFamily:'Instrument, Arial',overflow:'hidden'}}>
    <Caption title="A business becomes a next step" subtitle="One record, linked to a service opportunity" light/>
    <div style={{position:'absolute',left:115,top:312,width:620,height:590,borderRadius:26,background:'#fff',border:'1px solid #d8e8e0',boxShadow:'0 24px 65px rgba(20,70,60,.12)',opacity:rowIn}}>
      <div style={{padding:'29px 34px',fontWeight:700,fontSize:28,color:INK}}>Business directory</div>
      {['Demo Bayleaf Bakehouse','Demo Northstar Fitness','Demo Southline Optics'].map((n,i)=><div key={n} style={{margin:'9px 24px',padding:'25px 22px',background:i===0&&f>=60?'#f1f5f3':'#fff',border:'1px solid #dfebe6',borderRadius:13,color:INK,fontSize:23,opacity:i===0&&f>=100?.28:1}}>{n}<span style={{float:'right',color:'#2c7b6c'}}>→</span></div>)}
    </div>
    <div style={{position:'absolute',left:1040,top:312,width:695,height:590,borderRadius:26,border:`2px ${landing>.92?'solid':'dashed'} #a2bfb2`,background:'rgba(255,255,255,.45)'}}>
      <div style={{padding:'29px 34px',fontWeight:700,fontSize:28,color:INK}}>Service opportunities</div>
      <div style={{margin:'55px 35px',fontSize:26,color:'#79948b'}}>Linked evidence and sales stage</div>
    </div>
    {f>=58&&<div style={{position:'absolute',left:x-lerp(270,185,shape),top:y-lerp(39,118,shape),width:lerp(540,370,shape),height:lerp(78,236,shape),borderRadius:lerp(12,24,shape),background:'#fff',border:'2px solid #74bba7',boxShadow:`0 ${lerp(50,8,landing)}px ${lerp(65,22,landing)}px rgba(10,50,44,.24)`,transform:`rotate(${lerp(-3,0,landing)}deg) scaleY(${1-.03*interpolate(f,[112,118,125],[0,1,0],clamp)})`,padding:'22px 28px',boxSizing:'border-box',overflow:'hidden',zIndex:3}}>
      <div style={{fontWeight:750,fontSize:28,color:INK}}>Demo Bayleaf Bakehouse</div>
      {shape>.45&&<div style={{opacity:seg(shape,.45,.8),marginTop:17,color:'#3f776a',fontWeight:650,fontSize:28}}>Website opportunity</div>}
      {shape>.7&&<div style={{opacity:seg(shape,.7,1),marginTop:16,fontSize:25,color:'#687e76'}}>New · Demo Admin</div>}
    </div>}
    <Demo/>
  </AbsoluteFill>;
};

// Four Leadova record dimensions converge on a shared workspace mark.
// Bezier motion and source-side erase follow the chosen gallery card grammar.
export const SourceConvergence:React.FC=()=>{
  const f=useCurrentFrame(),t=f/180,conv=seg(t,.34,.74),erase=seg(t,.78,.9),labels=['Business','Contact','Evidence','Activity'],ys=[300,455,610,765],end={x:1315,y:535};
  const point=(y:number,u:number)=>({x:lerp(440,end.x,u),y:(1-u)**3*y+3*(1-u)**2*u*y+3*(1-u)*u*u*end.y+u**3*end.y});
  return <AbsoluteFill style={{background:SURFACE,overflow:'hidden',fontFamily:'Instrument, Arial'}}>
    <Caption title="One connected workspace" subtitle="Business, contact, evidence and activity stay together" light/>
    <svg width="1920" height="1080" style={{position:'absolute',inset:0}}>{ys.map((y,i)=>{const draw=seg(t,.04+i*.045,.21+i*.045);return <path key={i} d={`M 280 ${y} L 440 ${y} C 760 ${y} 1010 ${end.y} ${end.x} ${end.y}`} fill="none" stroke="#398d7b" strokeWidth="5" strokeDasharray="1300" strokeDashoffset={erase>0?-1300*erase:1300*(1-draw)} opacity={draw*(1-erase)}/>})}</svg>
    {ys.map((y,i)=>{const p=point(y,conv),size=lerp(145,24,conv)*(1-seg(conv,.76,1));const show=seg(t,.08+i*.045,.22+i*.045);return <div key={i} style={{position:'absolute',left:p.x-size/2,top:p.y-size/2,width:size,height:size,borderRadius:'50%',background:'#fff',border:'2px solid #adcec2',boxShadow:'0 16px 36px rgba(31,90,75,.14)',display:'grid',placeItems:'center',fontWeight:700,color:INK,fontSize:32,opacity:show,overflow:'hidden'}}>{conv<.15?labels[i]:''}</div>})}
    <div style={{position:'absolute',left:170,right:170,top:928,display:'flex',justifyContent:'center',gap:24,opacity:1-seg(t,.72,.84)}}>{labels.map(n=><div key={n} style={{padding:'10px 24px',borderRadius:99,background:'#fff',border:'1px solid #bfd8cd',color:INK,fontSize:32,fontWeight:700}}>{n}</div>)}</div>
    {ys.map((y,i)=>{const u=(seg(t,.1,.74)*2+i*.13)%1,p=point(y,u);return <div key={i} style={{position:'absolute',left:p.x-7,top:p.y-7,width:14,height:14,borderRadius:'50%',background:'#40bda0',boxShadow:'0 0 18px #40bda0',opacity:t<.74?.9:0}}/>})}
    <div style={{position:'absolute',left:end.x-115-355*seg(t,.76,.93),top:end.y-115,width:230,height:230,borderRadius:'50%',background:'#fff',border:'2px solid #cae7db',boxShadow:'0 25px 58px rgba(13,67,55,.18)',display:'grid',placeItems:'center',transform:`scale(${.7+.3*seg(t,.16,.26)+.12*seg(t,.7,.78)-.12*seg(t,.78,.86)})`}}><Img src={staticFile('leadova-mark.png')} style={{width:155,height:155,objectFit:'contain'}}/></div>
    <div style={{position:'absolute',left:0,right:0,top:790,textAlign:'center',fontFamily:'Bricolage, Arial',fontSize:58,fontWeight:750,color:INK,opacity:seg(t,.78,.86)}}>From signal to next step.</div>
    <Demo/>
  </AbsoluteFill>;
};

const sections=[
  {key:'aurora',title:'Aurora',render:<AuroraTurn/>},
  {key:'dashboard',title:'Overview',render:<PageShot shot={{key:'dashboard',from:0,duration:120,title:'See the whole picture',subtitle:'Discovery, opportunities and follow-ups',image:'dashboard'}} mode="dashboard"/>},
  {key:'discovery',title:'Discovery',render:<PageShot shot={{key:'discovery',from:0,duration:210,title:'Search with intent',subtitle:'Choose the place and service lens',image:'discovery'}} mode="discovery"/>},
  {key:'businesses',title:'Businesses',render:<PageShot shot={{key:'businesses',from:0,duration:180,title:'Keep every business in context',subtitle:'One directory, linked to the next step',image:'businesses'}} mode="businesses"/>},
  {key:'selection',title:'Service selection',render:<ServiceSelection/>},
  {key:'opportunities',title:'Opportunities',render:<PageShot shot={{key:'opportunities',from:0,duration:120,title:'Prioritize the right work',subtitle:'Service needs and sales stage together',image:'opportunities'}}/>},
  {key:'canvas',title:'Canvas materialization',render:<CanvasMaterialization/>},
  {key:'reports',title:'Reports',render:<PageShot shot={{key:'reports',from:0,duration:120,title:'Explain the why',subtitle:'Review intelligence alongside each opportunity',image:'reports'}}/>},
  {key:'pipeline',title:'CRM',render:<PageShot shot={{key:'pipeline',from:0,duration:150,title:'From evidence to action',subtitle:'Move opportunities through the pipeline',image:'pipeline'}}/>},
  {key:'followups',title:'Follow-ups',render:<PageShot shot={{key:'followups',from:0,duration:150,title:'Keep the next step visible',subtitle:'Follow-ups stay connected to each business',image:'followups'}}/>},
  {key:'converge',title:'Convergence',render:<SourceConvergence/>},
  {key:'outro',title:'Leadova',render:<Outro/>},
] as const;

const uiSfx=[
  {at:106,file:'fs-336495.mp3',volume:.72,duration:12},
  {at:cuts[2]+44,file:'fs-825193.mp3',volume:.62,duration:16},
  {at:cuts[2]+59,file:'fs-813214.mp3',volume:1.55,duration:40},
  {at:cuts[3]+50,file:'fs-825193.mp3',volume:.57,duration:16},
  {at:cuts[3]+64,file:'fs-813214.mp3',volume:1.28,duration:13},
  {at:cuts[4]+48,file:'fs-825193.mp3',volume:.65,duration:16},
  {at:cuts[6]-6,file:'fs-449996.mp3',volume:.78,duration:50},
  {at:cuts[10]+120,file:'fs-336495.mp3',volume:.62,duration:12},
] as const;

export const V4_CUTS=cuts;
export const V4_SCENES=sections;
export const V4_SECTIONS=sections.map((s,i)=>({id:s.key,label:s.title,from:cuts[i],duration:cuts[i+1]-cuts[i]}));
export const V4_SFX=uiSfx;
export const LeadovaPromoV4:React.FC<{bgm:boolean}>=({bgm})=>{
  const f=useCurrentFrame(),duck=Math.max(interpolate(f,[cuts[2]+55,cuts[2]+62,cuts[2]+94,cuts[2]+104],[0,.27,.27,0],clamp),interpolate(f,[cuts[3]+60,cuts[3]+68,cuts[3]+85,cuts[3]+94],[0,.25,.25,0],clamp));
  return <AbsoluteFill style={{background:BG,overflow:'hidden'}}><style>{FONT_CSS}</style>
    {sections.map((s,i)=><Sequence key={s.key} from={cuts[i]} durationInFrames={cuts[i+1]-cuts[i]}>{s.render}</Sequence>)}
    {bgm&&<Audio src={staticFile('score-v4.wav')} volume={interpolate(f,[0,35,1710,1799],[0,.75,.75,0],clamp)*(1-duck)}/>}
    {uiSfx.map((cue,i)=><Sequence key={i} from={cue.at} durationInFrames={cue.duration}><Audio src={staticFile(`audio/sfx/${cue.file}`)} volume={cue.volume}/></Sequence>)}
  </AbsoluteFill>;
};
