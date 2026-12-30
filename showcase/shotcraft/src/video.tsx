import React from 'react';
import {AbsoluteFill, Audio, Easing, Img, interpolate, Sequence, staticFile, useCurrentFrame} from 'remotion';
import layout from './layout.json';

type Shot={key:string;from:number;duration:number;title:string;subtitle:string;image?:string};
export const SHOTS:Shot[]=[
  {key:'brand',from:0,duration:120,title:'Leadova',subtitle:'A clearer case for the next conversation'},
  {key:'dashboard',from:120,duration:180,title:'See the whole picture',subtitle:'Discovery, opportunities and follow-ups in one view',image:'dashboard'},
  {key:'discovery',from:300,duration:210,title:'Search with intent',subtitle:'Choose the place, category and service lens',image:'discovery'},
  {key:'businesses',from:510,duration:210,title:'Keep every business in context',subtitle:'One directory, connected to the next step',image:'businesses'},
  {key:'opportunities',from:720,duration:210,title:'Prioritize the right work',subtitle:'Service needs are separate from the sales stage',image:'opportunities'},
  {key:'reports',from:930,duration:210,title:'Explain the why',subtitle:'Review intelligence alongside each opportunity',image:'reports'},
  {key:'pipeline',from:1140,duration:240,title:'From evidence to action',subtitle:'Move opportunities from first contact toward a close',image:'pipeline'},
  {key:'followups',from:1380,duration:210,title:'Keep the next step visible',subtitle:'Follow-ups and team ownership',image:'followups'},
  {key:'outro',from:1590,duration:210,title:'Leadova',subtitle:'From discovery to the next conversation'},
];
// Source previews are CC0, checked and recorded in public/audio/sfx/audio-manifest.json.
// Cue positions are relative to the shot table; the whoosh attack peaks ~6f after start.
export const SFX=[
  {shot:'brand',offset:64,file:'fs-336495.mp3',volume:.78,duration:12},
  {shot:'dashboard',offset:-6,file:'fs-449996.mp3',volume:1.10,duration:54},
  // The mouse recording peaks about 7 frames after its start. Starting it 8
  // frames before the visual press aligned rendered peaks within 3 ms in QA.
  {shot:'discovery',offset:44,file:'fs-825193.mp3',volume:.72,duration:16},
  {shot:'discovery',offset:59,file:'fs-813214.mp3',volume:1.8,duration:40},
  {shot:'businesses',offset:50,file:'fs-825193.mp3',volume:.60,duration:16},
  {shot:'businesses',offset:64,file:'fs-813214.mp3',volume:1.4,duration:13},
  {shot:'businesses',offset:-6,file:'fs-449996.mp3',volume:.86,duration:54},
  {shot:'businesses',offset:78,file:'fs-336495.mp3',volume:.52,duration:12},
  {shot:'businesses',offset:154,file:'fs-825193.mp3',volume:.66,duration:16},
  {shot:'opportunities',offset:142,file:'fs-825193.mp3',volume:.58,duration:16},
  {shot:'reports',offset:92,file:'fs-825193.mp3',volume:.54,duration:16},
  {shot:'pipeline',offset:92,file:'fs-825193.mp3',volume:.58,duration:16},
  {shot:'followups',offset:92,file:'fs-825193.mp3',volume:.54,duration:16},
  {shot:'outro',offset:-6,file:'fs-449996.mp3',volume:1.05,duration:54},
  {shot:'outro',offset:54,file:'fs-336495.mp3',volume:.86,duration:12},
] as const;

const CLAMP={extrapolateLeft:'clamp',extrapolateRight:'clamp'} as const;
const ease=Easing.bezier(0,0,0.2,1);
const titleFont='Bricolage, Arial, sans-serif';
const bodyFont='Instrument, Arial, sans-serif';
const CSS=`@font-face{font-family:Bricolage;src:url(${staticFile('fonts/bricolage.woff2')}) format('woff2');font-weight:200 800;font-display:block}@font-face{font-family:Instrument;src:url(${staticFile('fonts/instrument.woff2')}) format('woff2');font-weight:400 700;font-display:block}`;
export const FONT_CSS=CSS;
const BG='#0f3234', MINT='#c3ebdc', INK='#10292b';
const fade=(f:number,d:number)=>interpolate(f,[0,12,d-14,d],[0,1,1,0],CLAMP);
const fadeIn=(f:number,start:number,len:number)=>interpolate(f,[start,start+len],[0,1],CLAMP);

const DemoBadge:React.FC=()=> <div style={{position:'absolute',right:38,top:28,padding:'11px 18px',borderRadius:999,background:'rgba(195,235,220,.14)',border:'1px solid rgba(195,235,220,.3)',fontFamily:bodyFont,color:MINT,fontSize:32,fontWeight:700,letterSpacing:.5}}>DEMO DATA · SYNTHETIC RECORDS</div>;

// Adapted from the exact brand-ink-open demo: crosshair draw, glyph letterpress,
// decorative typed subline, a complete-title hold, then a shorter lift-out.
export const BrandOpen:React.FC=()=>{
  const f=useCurrentFrame();const out=0;
  const letters='Leadova'.split('');const sub='EVIDENCE BEFORE OUTREACH';
  return <AbsoluteFill style={{background:BG,justifyContent:'center',alignItems:'center',color:'#f2fff9',fontFamily:titleFont,opacity:1-out}}>
    <div style={{position:'absolute',width:1100,height:900,borderRadius:'50%',background:'radial-gradient(circle,rgba(95,167,155,.20),transparent 68%)',filter:'blur(12px)'}}/>
    <div style={{textAlign:'center',transform:`translateY(${-40*out}px) scale(${1-.12*out})`}}>
      <svg width="72" height="72" viewBox="0 0 72 72" style={{display:'block',margin:'0 auto 25px',opacity:interpolate(f,[24,35],[1,0],CLAMP)}}>
        <line x1="36" y1="2" x2="36" y2="70" stroke={MINT} strokeWidth="5" pathLength="100" strokeDasharray="100" strokeDashoffset={interpolate(f,[0,9],[100,0],CLAMP)}/>
        <line x1="2" y1="36" x2="70" y2="36" stroke={MINT} strokeWidth="5" pathLength="100" strokeDasharray="100" strokeDashoffset={interpolate(f,[8,18],[100,0],CLAMP)}/>
      </svg>
      <div style={{display:'flex',justifyContent:'center',alignItems:'center',fontSize:154,fontWeight:700,letterSpacing:'-.055em',lineHeight:1.12}}>
        <Img src={staticFile('leadova-mark.png')} style={{width:126,height:126,objectFit:'contain',marginRight:24,opacity:fadeIn(f,15,15),transform:`scale(${1.25-.25*fadeIn(f,15,15)})`}}/>
        {letters.map((ch,i)=>{const t=interpolate(f,[10+i*3,22+i*3],[0,1],{...CLAMP,easing:ease});return <span key={i} style={{display:'inline-block',opacity:t,transform:`scale(${1.6-.6*t})`,filter:`blur(${6*(1-t)}px)`}}>{ch}</span>})}
      </div>
      <div style={{height:6,width:220,margin:'26px auto 30px',borderRadius:4,background:MINT,transform:`scaleX(${interpolate(f,[35,52],[0,1],CLAMP)})`}}/>
      <div style={{fontFamily:bodyFont,fontSize:34,fontWeight:600,letterSpacing:5,color:MINT,minHeight:45}}>{sub.slice(0,Math.max(0,Math.floor((f-28)/.7)))}</div>
    </div>
    <div style={{position:'absolute',bottom:58,fontFamily:bodyFont,fontSize:20,color:'#8fb9af',letterSpacing:2}}>PRODUCT DEMO</div>
  </AbsoluteFill>;
};

const Screen:React.FC<{name:string;frame:number;duration:number;children?:React.ReactNode;shift?:number}>=({name,frame,duration,children,shift=0})=>{
  const intro=interpolate(frame,[0,26],[0,1],{...CLAMP,easing:ease});
  const detail=['reports','pipeline','followups'].includes(name);
  const active=['discovery','businesses','opportunities'].includes(name);
  const focus=active?interpolate(frame,[22,65,duration-44,duration-12],[0,1,1,0],{...CLAMP,easing:ease}):0;
  const zoom=detail?1.16+0.025*intro:active?0.87+0.33*focus:0.87+0.025*intro+0.012*interpolate(frame,[28,duration],[0,1],CLAMP);
  const pan=active?440*focus:0;
  const tilt=-3*(1-intro);
  return <div style={{position:'absolute',left:(detail?-350:93)+shift-pan,top:136,width:1920,height:1080,transformOrigin:'top left',transform:`perspective(1500px) rotateY(${tilt}deg) translateY(${35*(1-intro)}px) scale(${zoom})`,boxShadow:'0 36px 88px rgba(0,15,14,.55)',borderRadius:22,overflow:'hidden',border:'2px solid rgba(218,255,243,.4)'}}>
    <Img src={staticFile(`textures/${name}.png`)} style={{width:1920,height:1080,display:'block'}}/>{children}
  </div>;
};

type CursorPoint={frame:number;x:number;y:number};
const Cursor:React.FC<{frame:number;points:CursorPoint[];clicks?:number[]}>=({frame,points,clicks=[]})=>{
  if(frame<points[0].frame||frame>points[points.length-1].frame)return null;
  const x=interpolate(frame,points.map(p=>p.frame),points.map(p=>p.x),{...CLAMP,easing:ease});
  const y=interpolate(frame,points.map(p=>p.frame),points.map(p=>p.y),{...CLAMP,easing:ease});
  const click=clicks.reduce((v,c)=>Math.max(v,interpolate(frame,[c-2,c,c+3,c+9],[0,1,1,0],CLAMP)),0);
  const ring=clicks.reduce((v,c)=>Math.max(v,interpolate(frame,[c,c+4,c+13],[0,1,0],CLAMP)),0);
  return <div style={{position:'absolute',left:x,top:y,zIndex:10,pointerEvents:'none',transform:`scale(${1-.18*click})`,filter:'drop-shadow(0 5px 7px rgba(0,0,0,.4))'}}>
    <div style={{position:'absolute',left:-20,top:-20,width:54,height:54,borderRadius:'50%',border:`3px solid rgba(12,73,68,${ring})`,transform:`scale(${.6+1.3*ring})`}}/>
    <svg width="49" height="56" viewBox="0 0 49 56" fill="none"><path d="M4 3v39l11-10 8 19 9-4-8-18 15 1L4 3Z" fill="#fff" stroke="#103b38" strokeWidth="4" strokeLinejoin="round"/></svg>
  </div>;
};

const TypedField:React.FC<{frame:number;start:number;text:string;x:number;y:number;width:number;height:number}>=({frame,start,text,x,y,width,height})=>{
  if(frame<start)return null;
  const chars=Math.min(text.length,Math.max(0,Math.floor((frame-start)/2.1)));
  return <div style={{position:'absolute',zIndex:3,left:x,top:y,width,height,display:'flex',alignItems:'center',padding:'0 17px',boxSizing:'border-box',background:'#edf2ef',border:'2px solid #53aa96',borderRadius:13,color:INK,fontFamily:bodyFont,fontSize:22,boxShadow:'0 0 0 5px rgba(91,185,157,.16)'}}>
    {text.slice(0,chars)}<span style={{width:2,height:24,marginLeft:2,background:'#236d62',opacity:frame%16<10?1:0}}/>
  </div>;
};

const DiscoveryInteraction:React.FC<{frame:number}>=({frame})=>{
  const progress=interpolate(frame,[165,205],[0,1],CLAMP);
  return <>
    <TypedField frame={frame} start={57} text="Chennai prospects" x={526} y={372} width={363} height={50}/>
    {frame>=151&&frame<178&&<div style={{position:'absolute',left:1350,top:503,width:244,height:53,borderRadius:15,background:'rgba(19,92,80,.20)',border:'3px solid #80ddc2',zIndex:4}}/>}
    {frame>=167&&<div style={{position:'absolute',left:1320,top:402,width:310,height:94,zIndex:5,background:'#f3faf6',border:'1px solid #b6dbce',borderRadius:17,boxShadow:'0 18px 45px rgba(0,32,28,.23)',padding:'17px 20px',boxSizing:'border-box',fontFamily:bodyFont,color:INK}}>
      <div style={{fontWeight:700,fontSize:22}}>Loading demo directory</div><div style={{fontSize:17,color:'#628078',marginTop:4}}>Illustrative transition</div>
      <div style={{height:5,background:'#dcece5',borderRadius:10,marginTop:12,overflow:'hidden'}}><div style={{height:'100%',width:`${Math.max(8,progress*100)}%`,background:'#1b7768',borderRadius:10}}/></div>
    </div>}
    <Cursor frame={frame} points={[{frame:20,x:1110,y:660},{frame:50,x:655,y:407},{frame:96,x:655,y:407},{frame:137,x:1470,y:533},{frame:170,x:1470,y:533},{frame:195,x:1550,y:675}]} clicks={[52]}/>
  </>;
};

const BusinessInteraction:React.FC<{frame:number}>=({frame})=> <>
  <TypedField frame={frame} start={62} text="Demo" x={520} y={318} width={310} height={48}/>
  {frame>=105&&<div style={{position:'absolute',left:506,top:478,width:1178,height:65,zIndex:3,border:'3px solid #72c8b0',borderRadius:10,boxSizing:'border-box',boxShadow:'0 0 0 5px rgba(114,200,176,.18)'}}/>}
  <Cursor frame={frame} points={[{frame:24,x:1150,y:660},{frame:55,x:650,y:343},{frame:100,x:650,y:343},{frame:140,x:1645,y:510},{frame:165,x:1645,y:510},{frame:199,x:1740,y:600}]} clicks={[58,162]}/>
</>;

const OpportunityInteraction:React.FC<{frame:number}>=({frame})=> <>
  {frame>=70&&<div style={{position:'absolute',left:513,top:465,width:1168,height:118,zIndex:3,border:'3px solid #72c8b0',borderRadius:12,boxSizing:'border-box',boxShadow:'0 0 0 6px rgba(114,200,176,.16)',opacity:interpolate(frame,[70,87],[0,1],CLAMP)}}/>}
  <Cursor frame={frame} points={[{frame:32,x:1090,y:735},{frame:81,x:1460,y:535},{frame:133,x:1648,y:533},{frame:155,x:1648,y:533},{frame:194,x:1760,y:640}]} clicks={[150]}/>
</>;

const ReviewInteraction:React.FC<{frame:number;name:string}>=({frame,name})=>{
  const target=name==='reports'?{x:790,y:525}:name==='pipeline'?{x:530,y:515}:{x:1260,y:520};
  const start=interpolate(frame,[38,74],[0,1],{...CLAMP,easing:ease});
  return <>
    {frame>=56&&frame<170&&<div style={{position:'absolute',left:target.x-136,top:target.y-76,width:272,height:152,borderRadius:18,border:'3px solid #78cdb5',zIndex:3,boxShadow:'0 0 0 6px rgba(120,205,181,.12)',opacity:interpolate(frame,[56,75,150,170],[0,1,1,0],CLAMP)}}/>}
    <Cursor frame={frame} points={[{frame:25,x:target.x+320,y:target.y+180},{frame:79,x:target.x,y:target.y},{frame:122,x:target.x,y:target.y},{frame:164,x:target.x+260,y:target.y+90}]} clicks={[100]}/>
    {name==='pipeline'&&frame>=108&&frame<=160&&<div style={{position:'absolute',left:720,top:575,zIndex:4,padding:'10px 17px',borderRadius:999,background:'#113f3a',color:'#c3ebdc',fontFamily:bodyFont,fontSize:19,fontWeight:700,opacity:start}}>Track every stage change</div>}
  </>;
};

const Highlight:React.FC<{box:{x:number;y:number;width:number;height:number};frame:number;start:number}>=({box,frame,start})=>{
  const t=interpolate(frame,[start,start+23],[0,1],{...CLAMP,easing:ease});
  const disappear=interpolate(frame,[start+95,start+114],[1,0],CLAMP);
  return <div style={{position:'absolute',left:box.x-8,top:box.y-8,width:box.width+16,height:box.height+16,borderRadius:22,border:`${3*t}px solid ${MINT}`,boxShadow:`0 0 ${26*t}px rgba(195,235,220,.45)`,opacity:t*disappear,pointerEvents:'none'}}/>;
};

const DashboardLift:React.FC<{frame:number}>=({frame})=>{
  const r=layout.dashboard.boxes.cards[0];const t=interpolate(frame,[22,52],[0,1],{...CLAMP,easing:Easing.bezier(.2,1.18,.3,1)});const air=1-t;
  return <>
    <div style={{position:'absolute',left:r.x-2,top:r.y-2,width:r.width+4,height:r.height+4,borderRadius:22,background:'#eaf0ed',opacity:interpolate(frame,[18,22,64,70],[0,1,1,0],CLAMP)}}/>
    {frame>=18&&frame<=74&&<Img src={staticFile('textures/dashboard-card-0.png')} style={{position:'absolute',left:r.x,top:r.y,width:r.width,height:r.height,borderRadius:22,transform:`perspective(900px) translateY(${-80*air}px) rotateX(${9*air}deg) scale(${1+.025*air})`,boxShadow:`0 ${20+22*air}px ${32+38*air}px rgba(7,35,34,.28)`,opacity:interpolate(frame,[18,23,68,74],[0,1,1,0],CLAMP)}}/>}
  </>;
};

// Adapted from the exact row-embed demo: real row texture, empty layout slot,
// accelerating perspective drop, then a single bottom-edge mint seam.
const DirectoryRows:React.FC<{frame:number}>=({frame})=>{
  const rows=layout.businesses.boxes.rows.slice(0,5);const cues=[30,42,53,63,72];
  return <>{rows.map((r,i)=>{const cue=cues[i],land=cue+14;const width=Math.min(r.width,1180);const t=interpolate(frame,[cue,land],[0,1],{...CLAMP,easing:Easing.bezier(.5,0,.8,.75)});const air=1-t;const patch=interpolate(frame,[land,land+2],[1,0],CLAMP);const seam=interpolate(frame,[land,land+3,land+9],[0,1,0],CLAMP);
    return <React.Fragment key={i}>
      {frame<land+2&&<div style={{position:'absolute',left:r.x,top:r.y,width,height:r.height,background:'#fff',opacity:patch,zIndex:1,border:'1px dashed rgba(35,105,108,.16)'}}/>}
      {frame>=cue&&frame<land+5&&<div style={{position:'absolute',left:r.x,top:r.y,width,height:r.height,background:`url(${staticFile('textures/businesses.png')}) -${r.x}px -${r.y}px / 1920px 1080px no-repeat`,transform:`perspective(900px) translateY(${-120*air}px) rotateX(${16*air}deg) scale(${1.06-.065*t})`,opacity:interpolate(frame,[cue,cue+3],[0,1],CLAMP),zIndex:2,boxShadow:`0 ${34*air}px ${64*air}px rgba(15,50,52,${.22*air})`}}/>}
      {seam>0&&<div style={{position:'absolute',left:r.x+width*(1-seam)/2,top:r.y+r.height-2,width:width*seam,height:2,background:`linear-gradient(90deg,transparent,${MINT},transparent)`,boxShadow:`0 0 7px ${MINT}`,zIndex:3}}/>}
    </React.Fragment>})}</>;
};

export const PageShot:React.FC<{shot:Shot;mode?:'dashboard'|'discovery'|'businesses'}>=({shot,mode})=>{
  const f=useCurrentFrame();return <AbsoluteFill style={{background:BG,fontFamily:bodyFont}}>
    <div style={{position:'absolute',left:100,top:18,zIndex:5,opacity:fadeIn(f,0,16),transform:`translateY(${22*(1-fadeIn(f,0,20))}px)`}}><div style={{fontFamily:titleFont,color:'#f1fff9',fontSize:62,fontWeight:700,lineHeight:1.05}}>{shot.title}</div><div style={{color:'#a6cec2',fontSize:32,marginTop:3}}>{shot.subtitle}</div></div>
    <DemoBadge/>
    <Screen name={shot.image!} frame={f} duration={shot.duration}>
      {mode==='dashboard'&&<DashboardLift frame={f}/>}
      {mode==='discovery'&&<DiscoveryInteraction frame={f}/>}
      {mode==='businesses'&&<DirectoryRows frame={f}/>}
      {mode==='businesses'&&<BusinessInteraction frame={f}/>}
      {shot.image==='opportunities'&&<OpportunityInteraction frame={f}/>}
      {shot.image&&['reports','pipeline','followups'].includes(shot.image)&&<ReviewInteraction frame={f} name={shot.image}/>}
    </Screen>
  </AbsoluteFill>;
};

// Adapted from outro-group-photo-launch's deterministic multi-fragment fly-in,
// light crane and mark hold. Six real UI textures replace its template content.
export const Outro:React.FC=()=>{
  const f=useCurrentFrame();const items=[
    ['dashboard-card-1.png',150,225,0,390,-250,-5],['discovery-card-0.png',1440,205,4,470,-270,5],
    ['businesses-card-0.png',180,750,8,-480,260,4],['opportunities-card-0.png',1490,700,12,500,240,-4],
    ['followups-card-1.png',440,930,16,-220,320,3],['dashboard-card-2.png',1480,955,20,300,320,-3]
  ] as const;
  const crane=interpolate(f,[0,42],[0,1],{...CLAMP,easing:Easing.bezier(.3,0,.2,1)});
  const word=interpolate(f,[52,85],[0,1],{...CLAMP,easing:ease});
  return <AbsoluteFill style={{background:BG,overflow:'hidden',fontFamily:titleFont,color:'#f3fff9'}}>
    <AbsoluteFill style={{transform:`perspective(1400px) rotateX(${4*(1-crane)}deg) scale(${1.06-.06*crane})`}}>
      <Img src={staticFile('textures/dashboard.png')} style={{position:'absolute',width:1920,height:1080,opacity:.11,filter:'blur(9px)'}}/>
      {items.map(([file,x,y,cue,dx,dy,rot])=>{const t=interpolate(f,[cue+8,cue+24],[0,1],{...CLAMP,easing:Easing.bezier(.34,1.4,.44,1)});const fadeBack=interpolate(f,[50,70],[1,.65],CLAMP);return <Img key={file} src={staticFile(`textures/${file}`)} style={{position:'absolute',left:x,top:y,width:file.includes('discovery-card')?360:320,height:'auto',maxHeight:190,objectFit:'cover',borderRadius:18,boxShadow:'0 22px 60px rgba(0,0,0,.38)',border:'2px solid rgba(195,235,220,.5)',opacity:fadeIn(f,cue+8,5)*fadeBack,transform:`translate(${dx*(1-t)}px,${dy*(1-t)}px) rotate(${rot*(2-t)}deg) scale(${1.12-.12*t})`}}/>})}
    </AbsoluteFill>
    <div style={{position:'absolute',left:390,right:390,top:320,height:410,background:'radial-gradient(ellipse,rgba(15,50,52,.97) 25%,rgba(15,50,52,.78) 58%,transparent 76%)'}}/>
    <div style={{position:'absolute',top:360,width:'100%',display:'flex',alignItems:'center',justifyContent:'center',opacity:word}}>
      <Img src={staticFile('leadova-mark.png')} style={{width:120,height:120,marginRight:28,transform:`scale(${1.25-.25*word})`}}/>
      <div style={{fontSize:154,fontWeight:700,letterSpacing:'-.055em',transform:`translateY(${26*(1-word)}px)`}}>Leadova</div>
    </div>
    <div style={{position:'absolute',top:560,left:780,width:360,height:5,borderRadius:3,background:MINT,transform:`scaleX(${interpolate(f,[80,103],[0,1],CLAMP)})`}}/>
    <div style={{position:'absolute',top:605,width:'100%',textAlign:'center',fontFamily:bodyFont,fontSize:42,color:MINT,opacity:fadeIn(f,98,14)}}>Evidence before outreach.</div>
    <div style={{position:'absolute',bottom:48,width:'100%',textAlign:'center',fontFamily:bodyFont,fontSize:30,color:'#a7cfc4',opacity:fadeIn(f,110,12)}}>PRODUCT DEMO  ·  SYNTHETIC DATA</div>
  </AbsoluteFill>;
};

export const FollowupsTeam:React.FC=()=>{const s=SHOTS.find(x=>x.key==='followups')!;return <>
  <Sequence from={0} durationInFrames={105}><PageShot shot={{...s,duration:105,image:'followups',title:'Keep the next step visible',subtitle:'Follow-ups stay connected to each business'}}/></Sequence>
  <Sequence from={105} durationInFrames={105}><PageShot shot={{...s,duration:105,image:'team',title:'Work as one team',subtitle:'Admin and staff access with clear ownership'}}/></Sequence>
</>};

export const LeadovaPromo:React.FC<{bgm:boolean}>=({bgm})=>{
  const f=useCurrentFrame();
  const typingDuck=Math.max(
    interpolate(f,[356,364,395,405],[0,.28,.28,0],CLAMP),
    interpolate(f,[568,575,586,595],[0,.28,.28,0],CLAMP),
  );
  return <AbsoluteFill style={{background:BG,overflow:'hidden'}}><style>{CSS}</style>
    {SHOTS.map(s=><Sequence key={s.key} from={s.from} durationInFrames={s.duration}>
      {s.key==='brand'?<BrandOpen/>:s.key==='outro'?<Outro/>:s.key==='followups'?<FollowupsTeam/>:<PageShot shot={s} mode={s.key==='dashboard'||s.key==='discovery'||s.key==='businesses'?s.key:undefined}/>}
    </Sequence>)}
    {bgm&&<Audio src={staticFile('score.wav')} volume={interpolate(f,[0,35,1690,1799],[0,.37,.37,0],CLAMP)*(1-typingDuck)}/>}
    {SFX.map((cue,i)=>{const shot=SHOTS.find(s=>s.key===cue.shot)!;return <Sequence key={i} from={shot.from+cue.offset} durationInFrames={cue.duration}><Audio src={staticFile(`audio/sfx/${cue.file}`)} volume={cue.volume}/></Sequence>})}
  </AbsoluteFill>;
};
