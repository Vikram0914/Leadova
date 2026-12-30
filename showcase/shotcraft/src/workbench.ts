import React from 'react';
import {AbsoluteFill} from 'remotion';
import {FONT_CSS} from './video';
import {LeadovaPromoV4,V4_SCENES,V4_SECTIONS,V4_SFX} from './v4';

const WithFonts:React.FC<{children:React.ReactNode}>=({children})=>React.createElement(AbsoluteFill,{style:{background:'#0f3234'}},React.createElement('style',{},FONT_CSS),children);
const Original:React.FC=()=>React.createElement(LeadovaPromoV4,{bgm:true});
const unit=(element:React.ReactElement):React.FC=>()=>React.createElement(WithFonts,{children:element});

export const WORKBENCH={
  name:'Leadova · From signal to next step',fps:30,width:1920,height:1080,total:1800,background:'#0f3234',
  shots:V4_SECTIONS.map((s,i)=>({id:s.id,label:s.label,from:s.from,duration:s.duration,component:unit(V4_SCENES[i].render),cardId:s.id})),
  transitions:[],captions:[],overlays:[],
  sfx:V4_SFX.map(c=>({from:c.at,duration:c.duration,src:`audio/sfx/${c.file}`,volume:c.volume})),
  bgm:[{from:0,duration:1800,src:'score-v4.wav',volume:.75}],
  order:['transitions','captions','overlays'],original:Original,
};
