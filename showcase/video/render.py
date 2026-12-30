"""Render a 90-second product demo from Playwright captures and original audio."""
from pathlib import Path
from PIL import Image, ImageDraw, ImageFont, ImageFilter
import subprocess

ROOT = Path(__file__).resolve().parents[1]
GRAPHICS = ROOT / 'graphics'
FINAL = ROOT / 'final'
GRAPHICS.mkdir(exist_ok=True)
FINAL.mkdir(exist_ok=True)
FFMPEG = Path('C:/ffmpeg/bin/ffmpeg.exe')
FONT = Path('C:/Windows/Fonts/arial.ttf')
BOLD = Path('C:/Windows/Fonts/arialbd.ttf')
font = lambda path, size: ImageFont.truetype(str(path), size)

SCENES = [
    ('00', None, 'LEADOVA', 'Business intelligence, in one clear workspace.'),
    ('01', '01-login.png', 'PRIVATE WORKSPACE', 'Bring your team into a focused sales workflow.'),
    ('02', '02-dashboard.png', 'SEE THE WHOLE PICTURE', 'Businesses, opportunities and follow-ups at a glance.'),
    ('03', '03-discovery.png', 'DISCOVER WITH INTENT', 'Define location, category and service focus.'),
    ('04', '04-history.png', 'TRACK EVERY RUN', 'Review discovery progress and source-backed results.'),
    ('05', '05-businesses.png', 'ONE SHARED DIRECTORY', 'Keep contacts and business context together.'),
    ('06', '06-opportunities.png', 'PRIORITIZE THE WORK', 'Review service opportunities and their status.'),
    ('07', '07-reports.png', 'EXPLAIN THE WHY', 'Findings and evidence stay close to the opportunity.'),
    ('08', '08-pipeline.png', 'MOVE DEALS FORWARD', 'A clear seven-stage CRM pipeline.'),
    ('09', '09-follow-ups.png', 'NEVER LOSE THE NEXT STEP', 'Keep ownership and follow-ups visible.'),
    ('10', '11-team.png', 'BUILT FOR THE TEAM', 'Admin controls and staff access in one workspace.'),
    ('11', None, 'LEADOVA', 'From discovery to the next conversation.'),
]

logo_path = ROOT.parent / 'frontend/public/leadova-mark.png'
logo = Image.open(logo_path).convert('RGBA') if logo_path.exists() else None

for num, screenshot, title, subtitle in SCENES:
    canvas = Image.new('RGB', (1920, 1080), '#0c2d2c')
    d = ImageDraw.Draw(canvas)
    d.rounded_rectangle((34, 28, 1886, 1052), radius=38, outline='#2b6059', width=2)
    d.ellipse((1560, -400, 2450, 500), fill='#103c38')
    d.ellipse((-440, 700, 500, 1540), fill='#12443d')
    if screenshot:
        d.rounded_rectangle((210, 138, 1850, 1050), radius=30, fill='#071f1e')
        image = Image.open(ROOT / 'recordings' / screenshot).convert('RGB').resize((1600, 900), Image.Resampling.LANCZOS)
        mask = Image.new('L', image.size, 0)
        ImageDraw.Draw(mask).rounded_rectangle((0, 0, 1599, 899), radius=22, fill=255)
        canvas.paste(image, (230, 148), mask)
        d = ImageDraw.Draw(canvas)
        d.text((230, 63), title, font=font(BOLD, 42), fill='#e7fff4')
        d.text((231, 110), subtitle, font=font(FONT, 22), fill='#a9d3c8')
        d.rounded_rectangle((28, 178, 169, 222), radius=12, fill='#b8eee0')
        d.text((45, 188), 'DEMO DATA', font=font(BOLD, 17), fill='#0c2d2c')
        d.text((40, 1010), 'SYNTHETIC RECORDS', font=font(BOLD, 15), fill='#a9d3c8')
    else:
        if logo:
            l = logo.resize((150,150), Image.Resampling.LANCZOS)
            canvas.paste(l, (885, 220), l)
        d = ImageDraw.Draw(canvas)
        box = d.textbbox((0,0), title, font=font(BOLD, 112))
        d.text(((1920-(box[2]-box[0]))/2, 425), title, font=font(BOLD, 112), fill='#e4fff4')
        box = d.textbbox((0,0), subtitle, font=font(FONT, 34))
        d.text(((1920-(box[2]-box[0]))/2, 580), subtitle, font=font(FONT, 34), fill='#b7e2d5')
        d.rounded_rectangle((773, 715, 1147, 766), radius=24, fill='#b8eee0')
        d.text((808, 729), 'PRODUCT DEMO  •  SYNTHETIC DATA', font=font(BOLD, 17), fill='#0c2d2c')
    canvas.save(GRAPHICS / f'scene-{num}.png')

parts = []
for num, *_ in SCENES:
    part = GRAPHICS / f'part-{num}.mp4'
    cmd = [str(FFMPEG), '-y', '-loglevel', 'error', '-loop', '1', '-framerate', '30', '-i', str(GRAPHICS/f'scene-{num}.png'),
           '-vf', "zoompan=z='min(zoom+0.00010,1.023)':d=225:s=1920x1080:fps=30,format=yuv420p", '-frames:v', '225',
           '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '22', '-pix_fmt', 'yuv420p', str(part)]
    print('Rendering scene', num, flush=True)
    subprocess.run(cmd, check=True)
    parts.append(part)

concat = GRAPHICS / 'concat.txt'
concat.write_text(''.join(f"file '{p.as_posix()}'\n" for p in parts), encoding='utf-8')
output = FINAL / 'leadova-product-demo-1080p.mp4'
subprocess.run([str(FFMPEG), '-y', '-loglevel', 'error', '-f', 'concat', '-safe', '0', '-i', str(concat),
                '-i', str(ROOT/'audio/original-score.wav'), '-map', '0:v:0', '-map', '1:a:0',
                '-c:v', 'copy', '-c:a', 'aac', '-b:a', '192k', '-af', 'afade=t=in:st=0:d=1.2,afade=t=out:st=87:d=3',
                '-t', '90', '-movflags', '+faststart', str(output)], check=True)
print(output)
