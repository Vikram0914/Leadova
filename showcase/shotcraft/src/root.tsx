import React from 'react';
import {Composition} from 'remotion';
import {LeadovaPromo} from './video';
import {LeadovaPromoV4} from './v4';

export const Root:React.FC=()=> <><Composition id="LeadovaPromo" component={LeadovaPromo} fps={30} width={1920} height={1080} durationInFrames={1800} defaultProps={{bgm:true}} /><Composition id="LeadovaPromoV4" component={LeadovaPromoV4} fps={30} width={1920} height={1080} durationInFrames={1800} defaultProps={{bgm:true}} /></>;
