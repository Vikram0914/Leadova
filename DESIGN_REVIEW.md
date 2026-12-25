# Leadova design review

Direction: calm, exact, grounded. The interface takes its cues from local research notes, maps, and measured evidence. The discovery chart and linked business evidence carry the visual emphasis; navigation and controls stay quiet.

## Changes

- **Spacing and layout:** Tightened the workspace header and navigation rows. Kept the dashboard wide and its chart larger than secondary data blocks.
- **Color and icons:** Retained Leadova's teal while moving neutral surfaces toward grey. Replaced the sparkle logo and boxed letter navigation icons with a flat initial and consistent Lucide route icons.
- **Copy and type:** Replaced the generic login headline with a description of the evidence to sales workflow. Kept Inter and reduced heavy emphasis in the dashboard.
- **Details and visuals:** Removed decorative login geometry and KPI icons. Added a preview using an existing business, finding, score, and source date. The sample content is marked as prototype data.
- **Motion:** Kept only short control feedback; no decorative looping motion was added.

The interface preserves the existing product features, routes, sample data, and interactions. No image generation was needed because the login preview uses actual product content.

## Dashboard refinement

The dashboard now reads as a daily work surface: a compact two by two summary on phones (one row on desktop), one prominent seven day discovery chart, then service mix, pipeline, industry and location breakdowns, followed by recent businesses and follow-ups. Teal is concentrated in the discovery trend and leading values; secondary bars are neutral. The figures and links still come from the shared mock services and sales state.

Dashboard totals count up over 750ms, charts animate once, and bars reveal over the same short interval. Buttons give a subtle press response. These effects are disabled when the system requests reduced motion.

Secondary dashboard panels reveal once as they enter the viewport. Panels already on screen stay visible, keyboard focus reveals a pending panel, and reduced-motion settings show every panel immediately.

Design pass adapted from **Unslop** by Damir Sokolovsky ([@heydamir](https://x.com/heydamir)), CC BY 4.0.
