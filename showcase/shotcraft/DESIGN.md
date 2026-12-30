# Leadova · autonomous promo direction

## Product brief and execution decisions

Leadova is an evidence-backed lead discovery and human-led sales workspace. The audience is prospective employers and collaborators viewing a portfolio. The film should make the complete workflow understandable in about 60 seconds: scope a search, review found businesses, connect evidence to service opportunities, then move work through the CRM and follow-ups. The product is a private Admin/Staff workspace; no live provider claim is made.

| Requirement | Production decision |
| --- | --- |
| Genuine product UI | Capture the running Next.js frontend, authenticated against local Laravel/MySQL, at 1920×1080 and 2× device scale. |
| Records | Use only the synthetic local demo workspace. Persistent `DEMO DATA` label on every page shot. No real contacts, keys, or passwords. |
| Visual system | Reuse Leadova's Bricolage Grotesque headings, Instrument Sans body, deep teal `#0f3234`, ink `#10292b`, mint `#c3ebdc`, pale canvas `#eaf0ed`, white surfaces, 12–22px radii. |
| Format | English captions, 1920×1080 16:9, 30 fps, ~60 seconds, H.264/AAC. A no-music version with sparse sound effects is also delivered. |
| Audio | Reuse the original instrumental score created for the preceding approved Leadova demo. It is a soft electronic bed rather than a hard drum-cut piece, so edit to information timing and use restrained transition accents. |
| Privacy | The demo login credential lives only in an ignored local file. The film never displays the password or real provider credentials. |

## Direction

Selected: **The signal becomes a next step.** The camera moves from one real UI module to the next, using mint traces and measured 2.5D camera pushes. Professional, focused, and warm. Motion preset: 21–28 frame ease-out entrances, no bounce for page moves, 0.5–1.0 second holds at information peaks. Intro and outro have at least 1 second of settled brand lockup.

Considered: a paper-and-ink editorial film (too far from the dark teal product shell); a high-energy data tunnel (would make simulated numbers feel like live performance). The selected direction keeps the page as the hero and uses abstract motion only to connect real screens. The existing exact prototype and current design tokens act as the brand reference, so a separate styleframe is skipped.

## Shot mapping

Gallery names and style keys were verified in `gallery/api/library.json`. Source cards and their exact reference TSX files were read before adaptation.

| Feature | Motion grammar | Source |
| --- | --- | --- |
| Brand | Crosshair → letterpress → typed subline → 1s hold | `brand-ink-open` / `demos/typography/brand-ink-open/BrandInkOpen.tsx` |
| Dashboard | One core panel is lifted in a slow push, returning to the real page | Custom page camera; the very theatrical `spotlight-hero-card` was rejected because its near-black treatment would hide dashboard context. |
| Discovery | Form scope receives a cursor/focus trace | Custom based on captured field positions; no claim that a run is executed in this shot. |
| Business directory | Page rows enter a shared plane | `row-embed` / `demos/ui-entrance/row-embed/RowEmbed.tsx`, adapted for directory rows. |
| Opportunity and report | Framed detail moves between separate real pages | Custom two-page camera move; keeps finding text readable. |
| CRM and follow-ups | A paced board-to-calendar camera hand-off | Custom, because the real seven-stage board requires a wide legible view. |
| Brand close | Previously seen UI fragments assemble around the logo, then recede | `outro-group-photo-launch` / `demos/outro/outro-group-photo-launch/OutroGroupPhotoLaunch.tsx`, simplified to six captured fragments and Leadova's calmer motion. |

## Storyboard and frame timeline

| # | Frames | Screen/state | Key action, copy and sound |
| --- | --- | --- | --- |
| 1 | 0–119 | Logo and teal canvas | Crosshair draws, Leadova settles. “A clearer case for the next conversation.” Music fades in. |
| 2 | 120–299 | Dashboard | Camera finds the overview and opportunity mix. “See the whole picture.” One soft rise. |
| 3 | 300–509 | Discover Leads | Scope form moves into view. “Search with intent.” Cursor/focus accent. |
| 4 | 510–719 | Businesses | Directory rows land into the true layout. “Keep every business in context.” Soft row settle. |
| 5 | 720–929 | Opportunities | The service list becomes the point of focus. “Prioritize the right work.” |
| 6 | 930–1139 | Intelligence Reports | Camera slows on dated reports and evidence. “Explain the why.” |
| 7 | 1140–1379 | CRM Pipeline | Wide seven-stage board, slow lateral move. “From evidence to action.” |
| 8 | 1380–1589 | Follow-ups and team | Follow-ups first, then team access. “Keep the next step visible.” |
| 9 | 1590–1799 | Logo + fragments | Six real UI fragments assemble and retreat; brand sign-off holds ≥30f. “Leadova.” Music fades. |

Each shot gives one new piece of the workflow. Product shots use real 2× Playwright textures and local element cutouts; no fabricated UI is drawn over the page. Frame checks: 30/90, 155/255, 340/470, 555/680, 765/895, 975/1090, 1190/1330, 1430/1530, 1620/1740.


## Motion revision

The second cut adds a visible cursor path and click pulses over the real captured UI, typing in the discovery and directory search fields, a brief preparation progress card, tighter camera pushes, row and card reveals, and animated shot headlines. These are demonstration overlays on synthetic records; they do not depict a live provider response. All motion is derived from frame numbers for repeatable renders.

## UI sound revision

The third cut places physical mouse-click recordings at the cursor pulses and a short mechanical-keyboard recording over the two visible typing actions. All new sounds are CC0 Freesound previews with exact source, license, hash and audio measurements in `public/audio/sfx/audio-manifest.json`. The source click's energy peak occurs about 0.225 seconds after file start. Starting each click eight frames before its visual pulse aligned the peaks in the rendered SFX-only export within 3 ms. The music dips briefly under each typing cue. No alert or synthetic notification tone is used.

