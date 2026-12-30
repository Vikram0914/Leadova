# Leadova promo render review

- Format: 1920×1080, 30 fps, 60 seconds, H.264 video and AAC audio.
- Source: screenshots captured from the local Leadova application using a synthetic demonstration workspace. Every product shot carries a visible demo-data label.
- Story: dashboard → discovery → businesses → opportunities → intelligence reports → CRM → follow-ups → brand close.
- Audio: original instrumental score and two CC0 transition sounds. The companion export omits the score and keeps only the sound effects.
- Visual review: inspected the 10s and 17s cut boundaries; product screens remain visible without blank gaps. The report, pipeline, and follow-up screens use closer crops for legibility.
- Content review: report and pipeline captions describe only what the rendered screens show. The promo does not claim that a live provider search was executed in the recording.
- Technical review: TypeScript checks and the Remotion bundle passed. Both final exports were probed for duration, frame size, frame rate, and codecs.

The editable Remotion project is in this directory. The browser workbench uses the same source components and passed a sampled-frame parity check against the Remotion timeline.

## Second cut

The revised timeline adds cursor, typing, loading, zoom, and reveal motion over genuine product screenshots. The simulated interaction is labeled as synthetic demo footage and should not be read as proof of a live discovery run.

Final export check: both revised files are 60.053 seconds, 1920×1080 at 30 fps with H.264 video and AAC audio. TypeScript validation passed. Rendered frames at 13.9, 16.2 and 20.7 seconds confirm clean page framing, the labeled demo loading transition and the directory row reveal. An independent reviewer found no remaining blocking visual or audio defect after the framing correction.

Workbench parity: sampled frames 90, 416, 620 and 1250 matched the Remotion source with zero differing pixels. The editable workbench was reopened at `http://localhost:5198/?import=project`.

## UI sound pass

The new mouse and keyboard assets are listed in `public/audio/sfx/audio-manifest.json` and `FREESOUND-CREDITS.md`. They were downloaded as CC0 high-quality MP3 previews. The two typing sections briefly duck the music. In the SFX-only render, measured click peaks at 11.736, 18.936, 22.402, 29.002, 34.336, 41.336 and 49.336 seconds, within 3 ms of the matching visible click frames. The music export peaks at −6.1 dBFS and the no-music export at −6.9 dBFS, with no clipping. Both exports remain 60.053 seconds, 1920×1080, 30 fps, H.264/AAC.

An independent review confirmed the new cue positions, audibility by measured levels, asset records and headroom. Subjective listening could not be verified in this environment. The two exports use the same visual source and are visually close, though their separately encoded video streams are not byte or pixel identical.

