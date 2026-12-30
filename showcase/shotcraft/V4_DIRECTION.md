# Fourth cut: music-led narrative

## Source and rights

The new soundtrack is an original instrumental generated for this Leadova promo with Sound. Its 60-second WAV and matching continuation file are saved locally in `audio-source/`; the render uses `public/score-v4.wav`. Both folders are ignored by Git because the public repository does not need the media source or full-size rendered asset. The earlier Freesound CC0 click, typing, whoosh, and impact files remain documented in `public/audio/sfx/audio-manifest.json`.

## Beat map

`analyze_score.py` reads the saved WAV and writes `analysis/beat_data.json`. A low-band transient grid scan selected **120 BPM**, **0.5 seconds per beat**, phase near **0.05 seconds**. The sound starts quietly; the clear groove begins near six seconds. Cut frames are `round((0.05 + beat × 0.5) × 30)` for beats 12, 20, 34, 46, 54, 62, 72, 80, 90, 100, and 112. Frame zero and final frame 1800 are endpoints. Quantization is within half a frame of the chosen grid; the intro beat is intentionally quiet.

The aurora's quick dark turn is centered near the early pulse at 3.55 seconds. The dashboard enters as the full groove arrives near six seconds. `analysis/render_cut_sync.json` measures the nearest low-band hits from the exported MP4; all eleven major cuts fall within 1.9 frames.

## Requested shot adaptations

The four selected gallery cards and their exact demo sources were checked before implementation:

| Section | Leadova interpretation | Reference implementation |
| --- | --- | --- |
| Aurora rises and turns black | Mint and teal bloom rises on the pale product canvas, then turns deep teal at the groove entrance; scattered signals become one next step. | `aurora-bloom-bg-flip` → `demos/effects/aurora-bloom-bg-flip/AuroraBloomBgFlip.tsx` |
| Gray flashing single selection reverse black | Five actual Leadova service lenses appear in a 3+2 arrangement; a single gray press frame and five-frame dark confirmation select Website. | `chip-grid-single-select-blackout` → `demos/interaction/chip-grid-single-select-blackout/ChipGridSingleSelectBlackout.tsx` |
| Canvas materialization | A synthetic demonstration business row moves into a linked service-opportunity card. The canvas is an explanatory visual, not a claimed Leadova page. | `canvas-materialize-moves` / panel-to-canvas → `demos/interaction/canvas-materialize-moves/PanelToCanvasMaterialize.tsx` |
| Curve confluence and absorption | Business, contact, evidence, and activity dimensions travel on four curves into one workspace mark. These are stored record dimensions, not a claim about four independent data providers. | `bezier-source-converge-merge` → `demos/ui-entrance/bezier-source-converge-merge/BezierSourceConvergeMerge.tsx` |

The prior real local UI captures still show Overview, Discover Leads, Businesses, Opportunities, Intelligence Reports, CRM and Follow-ups. The abstract shots only connect these actual screens. All scenes use the existing Leadova Bricolage/Instrument type, pale canvas, deep teal and mint tokens. All demo frames carry a synthetic-data label.

## Timeline

| Time | Section |
| --- | --- |
| 0–6s | Aurora rise and dark turn |
| 6–10s | Overview |
| 10–17s | Discovery with typing and cursor |
| 17–23s | Businesses and rows |
| 23–27s | Service selection |
| 27–31s | Opportunities |
| 31–36s | Business row to opportunity card |
| 36–40s | Intelligence reports |
| 40–45s | CRM |
| 45–50s | Follow-ups |
| 50–56s | Four-way record convergence |
| 56–60s | Brand close |

The audio first determines scene starts and major motions. Major screen cuts land on the measured 120 BPM grid. UI sounds remain tied to their visual actions. The score is ducked briefly under the two typing sections.
