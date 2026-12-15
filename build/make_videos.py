
import json, math, os, subprocess, sys, wave, random
import numpy as np
from PIL import Image, ImageDraw, ImageFont, ImageFilter
BASE = '/workspace/applications/meno-foods-safe-trade/_build_final'
OUT = BASE + '/videos'
os.makedirs(OUT, exist_ok=True); os.makedirs(BASE + '/tts_cache', exist_ok=True)
W, H, FPS = 854, 480, 20
SR = 22050
G = '/usr/share/fonts/truetype/sand-box/google/'
F_HEAD = G + 'DM Serif Display/DMSerifDisplay-Regular.ttf'
F_MED = G + 'Poppins/Poppins-Medium.ttf'
F_SEMI = G + 'Poppins/Poppins-SemiBold.ttf'
F_BOLD = G + 'Poppins/Poppins-Bold.ttf'
EMOJI = subprocess.run(['fc-match', '-f', '%{file}', 'Noto Color Emoji'], capture_output=True, text=True).stdout
DEEP = (23, 74, 43); MID = (34, 83, 51); LEAF = (95, 158, 74); MINT = (227, 239, 220); PAPER = (245, 247, 239); INK = (16, 48, 27); CLAY = (196, 98, 62); WHITE = (255, 255, 255)
VOICE = BASE + '/voices/en_GB-alba-medium.onnx'
PIPER = BASE + '/tts/bin/piper'
font_cache = {}
def F(path, size):
    k = (path, size)
    if k not in font_cache: font_cache[k] = ImageFont.truetype(path, size)
    return font_cache[k]
ef = ImageFont.truetype(EMOJI, 109)
emoji_cache = {}
def emoji(ch):
    if ch not in emoji_cache:
        im = Image.new('RGBA', (160, 160), (0, 0, 0, 0)); d = ImageDraw.Draw(im)
        d.text((80, 80), ch, font=ef, embedded_color=True, anchor='mm')
        bb = im.getbbox(); emoji_cache[ch] = im.crop(bb) if bb else im
    return emoji_cache[ch]
def ease_out_back(t):
    t = max(0.0, min(1.0, t)); c1 = 1.70158; c3 = c1 + 1
    return 1 + c3 * (t - 1) ** 3 + c1 * (t - 1) ** 2
def ease_out(t):
    t = max(0.0, min(1.0, t)); return 1 - (1 - t) ** 3
def sticker(ch, size, ring=LEAF):
    s = size * 3
    im = Image.new('RGBA', (s + 30, s + 30), (0, 0, 0, 0)); d = ImageDraw.Draw(im)
    sh = Image.new('RGBA', im.size, (0, 0, 0, 0)); ImageDraw.Draw(sh).ellipse((18, 24, s + 18, s + 24), fill=(16, 48, 27, 70))
    sh = sh.filter(ImageFilter.GaussianBlur(10)); im.alpha_composite(sh)
    d.ellipse((6, 6, s + 6, s + 6), fill=WHITE + (255,), outline=ring + (255,), width=max(6, s // 28))
    e = emoji(ch); es = int(s * 0.58); e = e.resize((es, int(es * e.height / e.width)), Image.LANCZOS)
    im.alpha_composite(e, (6 + (s - e.width) // 2, 6 + (s - e.height) // 2))
    return im.resize((im.width // 3, im.height // 3), Image.LANCZOS)
def paper():
    rng = np.random.default_rng(7)
    base = np.zeros((H, W, 3), np.float32); base[:] = PAPER
    n = rng.normal(0, 4.0, (H, W, 1)).astype(np.float32)
    im = Image.fromarray(np.clip(base + n, 0, 255).astype('uint8'), 'RGB').convert('RGBA')
    return im
PAPER_IM = paper()
def blob(r, col, a):
    s = 3; im = Image.new('RGBA', ((r * 2 + 40) * s, (r * 2 + 40) * s), (0, 0, 0, 0)); d = ImageDraw.Draw(im)
    pts = []
    for i in range(90):
        ang = i / 90 * 2 * math.pi; rr = r * (0.88 + 0.08 * math.sin(ang * 3 + 0.5) + 0.04 * math.cos(ang * 5))
        pts.append(((r + 20 + rr * math.cos(ang)) * s, (r + 20 + rr * math.sin(ang)) * s))
    d.polygon(pts, fill=col + (a,)); return im.resize((r * 2 + 40, r * 2 + 40), Image.LANCZOS)
BLOB_A = blob(170, MINT, 255); BLOB_B = blob(110, (210, 230, 200), 200)
LOGO_G = Image.open(BASE + '/assets/meno-logo-green.png'); LOGO_W = Image.open(BASE + '/assets/meno-logo-white.png')
def logo(img, w): return img.resize((w, int(w * img.height / img.width)), Image.LANCZOS)
LOGO_SMALL = logo(LOGO_G, 104)
def zigzag(w, h, col, a=255):
    im = Image.new('RGBA', (w, h), (0, 0, 0, 0)); d = ImageDraw.Draw(im); step = h * 2
    for x in range(-step, w + step, step):
        d.polygon([(x, h), (x + step / 2, 0), (x + step, h)], outline=col + (a,), width=3)
    return im
def text_sprite(text, font, col, pad=0):
    bb = font.getbbox(text); w = bb[2] - bb[0] + pad * 2; h = bb[3] + pad * 2 + 6
    im = Image.new('RGBA', (max(1, w), max(1, h)), (0, 0, 0, 0)); ImageDraw.Draw(im).text((pad - bb[0], pad), text, font=font, fill=col)
    return im
def wrap(text, font, maxw):
    words = text.split(); lines = []; cur = ''
    for w_ in words:
        t = (cur + ' ' + w_).strip()
        if font.getlength(t) <= maxw or not cur: cur = t
        else: lines.append(cur); cur = w_
    if cur: lines.append(cur)
    return lines
def chip(text, bg=MINT, fg=INK, tick=True):
    f = F(F_SEMI, 17); tw = int(f.getlength(text)); h = 38; w = tw + (58 if tick else 28)
    im = Image.new('RGBA', (w * 2, h * 2), (0, 0, 0, 0)); d = ImageDraw.Draw(im)
    d.rounded_rectangle((0, 0, w * 2 - 1, h * 2 - 1), radius=h, fill=bg + (255,))
    if tick:
        d.ellipse((12, 12, 64, 64), fill=LEAF + (255,)); d.line([(25, 39), (35, 50), (52, 28)], fill=WHITE, width=6, joint='curve')
    im = im.resize((w, h), Image.LANCZOS); d = ImageDraw.Draw(im)
    d.text(((44 if tick else 14), h // 2), text, font=f, fill=fg, anchor='lm')
    return im
def caption_sprite(text):
    f = F(F_MED, 20); lines = wrap(text, f, 700)
    lh = 28; w = int(max(f.getlength(l) for l in lines)) + 40; h = lh * len(lines) + 18
    im = Image.new('RGBA', (w, h), (0, 0, 0, 0)); d = ImageDraw.Draw(im)
    d.rounded_rectangle((0, 0, w - 1, h - 1), radius=12, fill=(16, 48, 27, 225))
    for i, l in enumerate(lines): d.text((w // 2, 9 + i * lh + lh // 2), l, font=f, fill=WHITE, anchor='mm')
    return im
# ---------- audio ----------
def tts(sentence, key):
    p = BASE + '/tts_cache/' + key + '.wav'
    if not os.path.exists(p):
        subprocess.run([PIPER, '-m', VOICE, '-f', p, '--length-scale', '1.05', '--sentence-silence', '0.1'], input=sentence.encode(), check=True, capture_output=True)
    with wave.open(p) as w_:
        a = np.frombuffer(w_.readframes(w_.getnframes()), np.int16).astype(np.float32) / 32768
        assert w_.getframerate() == SR
    return a
def pad(n): return np.zeros(int(n * SR), np.float32)
def music(total):
    t = np.arange(int(total * SR)) / SR; out = np.zeros_like(t)
    chords = [[261.63, 329.63, 392.0, 493.88], [220.0, 261.63, 329.63, 392.0], [174.61, 220.0, 261.63, 329.63], [196.0, 246.94, 293.66, 392.0]]
    seg = 4.0
    for i in range(int(total / seg) + 1):
        ch = chords[i % 4]; s = int(i * seg * SR); e = min(len(t), int((i + 1) * seg * SR + SR))
        if s >= len(t): break
        tt = t[s:e] - i * seg; env = np.minimum(1, tt / 1.2) * np.exp(-np.maximum(0, tt - seg) * 3)
        for fq in ch:
            out[s:e] += (np.sin(2 * math.pi * fq / 2 * tt) * 0.6 + np.sin(2 * math.pi * fq * tt) * 0.25) * env
    # soft pluck on beats
    for k in range(int(total / 1.0)):
        s = int(k * SR); e = min(len(t), s + int(0.6 * SR)); tt = t[s:e] - k
        fq = [523.25, 659.25, 783.99, 659.25][k % 4]
        out[s:e] += np.sin(2 * math.pi * fq * tt) * np.exp(-tt * 7) * 0.35
    out = out / (np.abs(out).max() + 1e-9) * 0.05
    fade = np.minimum(1, np.minimum(t / 1.5, (total - t) / 2.0)); return (out * np.clip(fade, 0, 1)).astype(np.float32)
# ---------- build timeline ----------
def split_cue(sentence):
    s = sentence.strip()
    if len(s) <= 80: return [s]
    best = None; mid = len(s) / 2
    for i, ch in enumerate(s):
        if ch in ',:;.' and i + 1 < len(s) and s[i + 1] == ' ' and 22 <= i <= len(s) - 18:
            if best is None or abs(i - mid) < abs(best - mid): best = i
    if best is None or abs(best - mid) > len(s) * 0.3:
        words = s.split(); acc = 0; cut = 0
        for j, w_ in enumerate(words):
            acc += len(w_) + 1
            if acc >= mid: cut = j + 1; break
        a, b = ' '.join(words[:cut]), ' '.join(words[cut:])
    else:
        a, b = s[:best + 1], s[best + 2:]
    return split_cue(a) + split_cue(b)
def vtt_time(s):
    h = int(s // 3600); m = int(s % 3600 // 60); sec = s % 60
    return '%02d:%02d:%06.3f' % (h, m, sec)
def build(mod):
    n = mod['n']; voice = []; cues = []; scenes = []; tcur = 0.0
    for si, sc in enumerate(mod['scenes']):
        start = tcur; lead = 0.9 if sc.get('kind') == 'title' else 0.55
        voice.append(pad(lead)); tcur += lead
        for k, sen in enumerate(sc['say']):
            a = tts(sen, 'm%d_s%d_%d' % (n, si, k)); dur = len(a) / SR
            chunks = split_cue(sen); total_chars = sum(len(c) for c in chunks); t0 = tcur
            for c in chunks:
                d_ = dur * len(c) / total_chars; cues.append((t0, t0 + d_, c)); t0 += d_
            voice.append(a); tcur += dur
            voice.append(pad(0.35)); tcur += 0.35
        voice.append(pad(0.4)); tcur += 0.4
        scenes.append((start, tcur, sc))
    end_start = tcur; tcur += 3.2; voice.append(pad(3.2))
    scenes.append((end_start, tcur, {'kind': 'end'}))
    v = np.concatenate(voice); total = len(v) / SR
    mix = v * 0.95 + music(total); mix = np.clip(mix, -1, 1)
    wav = OUT + '/%s_audio.wav' % mod['slug']
    with wave.open(wav, 'wb') as w_:
        w_.setnchannels(1); w_.setsampwidth(2); w_.setframerate(SR); w_.writeframes((mix * 32767).astype(np.int16).tobytes())
    with open(OUT + '/safe-trade-%s.vtt' % mod['slug'], 'w') as f:
        f.write('WEBVTT\n\n')
        for i, (a, b, c) in enumerate(cues):
            f.write('%d\n%s --> %s\n%s\n\n' % (i + 1, vtt_time(a), vtt_time(b), '\n'.join(wrap(c, F(F_MED, 20), 700))))
    return scenes, cues, total, wav
# ---------- scene renderers ----------
class Scene:
    def __init__(self, mod, sc, start, end):
        self.mod, self.sc, self.start, self.end = mod, sc, start, end; k = sc.get('kind', 'content')
        self.kind = k
        if k == 'content':
            self.stk = [sticker(sc['stickers'][0], 168), sticker(sc['stickers'][1], 96, CLAY), sticker(sc['stickers'][2], 84, MID)]
            hf = F(F_HEAD, 44); self.head_lines = [[text_sprite(w_, hf, INK) for w_ in l.split()] for l in wrap(sc['head'], hf, 370)]
            self.space = int(hf.getlength(' '))
            self.kick = chip(sc['kicker'], bg=(246, 226, 214), fg=CLAY, tick=False)
            self.chips = [chip(c) for c in sc['chips']]
        elif k == 'title':
            self.logo = logo(LOGO_W, 230)
            self.k = text_sprite('MODULE %d' % mod['n'], F(F_BOLD, 18), (190, 225, 175))
            hf = F(F_HEAD, 54); self.lines = [text_sprite(l, hf, WHITE) for l in wrap(mod['title'], hf, 700)]
            self.sub = text_sprite(mod['sub'], F(F_MED, 18), (215, 235, 208))
            self.tag = text_sprite('SAFE TRADE learning platform', F(F_SEMI, 15), (190, 225, 175))
            self.zz = zigzag(W, 18, (95, 158, 74), 200)
        elif k == 'recap':
            hf = F(F_HEAD, 42); self.head = text_sprite(sc['head'], hf, WHITE)
            self.chips = [chip(c, bg=WHITE) for c in sc['chips']]
        else:
            self.logo = logo(LOGO_G, 250)
            self.l1 = text_sprite('SAFE TRADE learning platform', F(F_HEAD, 34), INK)
            nxt = 'Next: take the Module %d quiz' % self.mod['n']
            self.l2 = chip(nxt)
            f = F(F_MED, 15)
            self.l3 = [text_sprite(l, f, (70, 95, 78)) for l in wrap("Concept demo prepared by Cantex Digital Marketing Solutions for Meno's SAFE TRADE application.", f, 640)]
            self.l4 = text_sprite('Guidance based on the WHO Five Keys to Safer Food. Always follow your local authority.', f, (70, 95, 78))
    def draw(self, fr, t):
        lt = t - self.start
        if self.kind == 'content': self.content(fr, lt)
        elif self.kind == 'title': self.title(fr, lt)
        elif self.kind == 'recap': self.recap(fr, lt)
        else: self.endc(fr, lt)
    def content(self, fr, lt):
        fr.alpha_composite(BLOB_A, (int(40 + 12 * math.sin(lt * 0.6)), int(40 + 10 * math.cos(lt * 0.5))))
        fr.alpha_composite(BLOB_B, (int(560 + 10 * math.cos(lt * 0.7)), int(250 + 8 * math.sin(lt * 0.4))))
        pos = [(225, 218), (342, 128), (128, 330)]
        for i, sp in enumerate(self.stk):
            p = ease_out_back((lt - 0.15 - i * 0.35) / 0.55)
            if p <= 0.01: continue
            bob = math.sin(lt * 1.6 + i * 1.7) * 5
            s = max(1, int(sp.width * p)); im = sp.resize((s, s), Image.BILINEAR)
            rot = math.sin(lt * 0.9 + i) * 4 + (i - 1) * 6
            im = im.rotate(rot, resample=Image.BICUBIC, expand=True)
            fr.alpha_composite(im, (int(pos[i][0] - im.width / 2), int(pos[i][1] - im.height / 2 + bob)))
        x0 = 440
        p = ease_out((lt - 0.1) / 0.4)
        if p > 0:
            k = self.kick.copy(); k.putalpha(Image.eval(k.getchannel('A'), lambda a: int(a * p)))
            fr.alpha_composite(k, (x0 + int((1 - p) * 30), 96))
        y = 146; wi = 0
        for line in self.head_lines:
            x = x0
            for sp in line:
                p = ease_out((lt - 0.3 - wi * 0.09) / 0.45); wi += 1
                if p > 0:
                    s = sp.copy(); s.putalpha(Image.eval(s.getchannel('A'), lambda a: int(a * p)))
                    fr.alpha_composite(s, (x, y + int((1 - p) * 22)))
                x += sp.width + self.space
            y += 52
        y += 14
        for i, c in enumerate(self.chips):
            p = ease_out_back((lt - 1.0 - i * 0.45) / 0.5)
            if p > 0.02:
                im = c.resize((max(1, int(c.width * p)), max(1, int(c.height * p))), Image.BILINEAR)
                fr.alpha_composite(im, (x0, y + (c.height - im.height) // 2))
            y += c.height + 10
    def title(self, fr, lt):
        d = ImageDraw.Draw(fr); d.rectangle((0, 0, W, H), fill=DEEP)
        r = int(ease_out(lt / 0.9) * 340)
        d.ellipse((W - 170 - r, -120 - r // 2, W - 170 + r, -120 + r * 1.3), fill=MID)
        fr.alpha_composite(self.zz, (int(-(lt * 18) % 36) - 36, H - 70))
        p = ease_out(lt / 0.6); a = self.logo.copy(); a.putalpha(Image.eval(a.getchannel('A'), lambda v: int(v * p)))
        fr.alpha_composite(a, (56, 40 + int((1 - p) * 14)))
        y = 180
        for i, sp in enumerate([self.k] + self.lines + [self.sub]):
            p = ease_out((lt - 0.35 - i * 0.18) / 0.5)
            if p > 0:
                s = sp.copy(); s.putalpha(Image.eval(s.getchannel('A'), lambda v: int(v * p)))
                fr.alpha_composite(s, (56 + int((1 - p) * 40), y))
            y += sp.height + (14 if i == 0 else 6)
        fr.alpha_composite(self.tag, (W - self.tag.width - 30, 30))
    def recap(self, fr, lt):
        d = ImageDraw.Draw(fr); w = int(ease_out(lt / 0.5) * W)
        d.rectangle((0, 0, w, H), fill=MID)
        fr.alpha_composite(self.head, (60, 92))
        for i, c in enumerate(self.chips):
            p = ease_out_back((lt - 0.6 - i * 0.5) / 0.5)
            if p > 0.02:
                im = c.resize((max(1, int(c.width * p * 1.25)), max(1, int(c.height * p * 1.25))), Image.BILINEAR)
                fr.alpha_composite(im, (60, 170 + i * 62))
        for i in range(3):
            st = sticker(['✅', '🌿', '⭐'][i], 70, LEAF) if not hasattr(self, 'st') else None
        if not hasattr(self, 'st'): self.st = sticker('🥇' if False else '🌿', 150, LEAF)
        p = ease_out_back((lt - 0.4) / 0.6)
        if p > 0.02:
            im = self.st.resize((max(1, int(self.st.width * p)),) * 2, Image.BILINEAR)
            fr.alpha_composite(im, (650 - im.width // 2, 200 - im.height // 2 + int(math.sin(lt * 1.5) * 5)))
    def endc(self, fr, lt):
        fr.alpha_composite(BLOB_A, (-60, 220)); fr.alpha_composite(BLOB_B, (660, -40))
        p = ease_out(lt / 0.6)
        def put(sp, y, delay):
            q = ease_out((lt - delay) / 0.5)
            if q > 0:
                s = sp.copy(); s.putalpha(Image.eval(s.getchannel('A'), lambda v: int(v * q))); fr.alpha_composite(s, ((W - s.width) // 2, y + int((1 - q) * 12)))
        put(self.logo, 50, 0); put(self.l1, 170, 0.3); put(self.l2, 232, 0.6)
        y = 330
        for l in self.l3: put(l, y, 0.9); y += 20
        put(self.l4, y + 8, 1.1)
def render(mod):
    scenes_t, cues, total, wav = build(mod)
    scenes = [Scene(mod, sc, a, b) for (a, b, sc) in scenes_t]
    cue_sprites = [(a, b, caption_sprite(c)) for (a, b, c) in cues]
    chipr = text_sprite('SAFE TRADE  |  Module %d' % mod['n'], F(F_SEMI, 13), DEEP)
    out = OUT + '/safe-trade-%s.mp4' % mod['slug']
    cmd = ['ffmpeg', '-y', '-loglevel', 'error', '-f', 'rawvideo', '-pix_fmt', 'rgb24', '-s', '%dx%d' % (W, H), '-r', str(FPS), '-i', '-', '-i', wav,
           '-c:v', 'libx264', '-preset', 'slow', '-tune', 'animation', '-crf', '30', '-maxrate', '320k', '-bufsize', '640k', '-g', '80', '-pix_fmt', 'yuv420p', '-profile:v', 'main',
           '-c:a', 'aac', '-b:a', '40k', '-ac', '1', '-ar', '22050', '-shortest', '-movflags', '+faststart', out]
    pr = subprocess.Popen(cmd, stdin=subprocess.PIPE)
    nf = int(total * FPS); poster = None
    for fi in range(nf):
        t = fi / FPS
        fr = PAPER_IM.copy()
        sc = next((s for s in scenes if s.start <= t < s.end), scenes[-1])
        sc.draw(fr, t)
        # wipe transition at scene start
        lt = t - sc.start
        if lt < 0.45 and sc.kind != 'title' and sc.start > 0:
            q = lt / 0.45; x = int(-W * 0.3 + q * W * 1.6)
            ImageDraw.Draw(fr).polygon([(x - 260, 0), (x, 0), (x - 160, H), (x - 420, H)], fill=LEAF)
        if sc.kind not in ('title', 'end'):
            fr.alpha_composite(LOGO_SMALL if sc.kind != 'recap' else logo(LOGO_W, 104), (22, 16))
            fr.alpha_composite(chipr if sc.kind != 'recap' else text_sprite('SAFE TRADE  |  Module %d' % mod['n'], F(F_SEMI, 13), WHITE), (W - chipr.width - 24, 26))
        if poster is None and t >= 2.6: poster = fr.convert('RGB')
        for (a, b, sp) in cue_sprites:
            if a <= t < b:
                fr.alpha_composite(sp, ((W - sp.width) // 2, H - sp.height - 16)); break
        ImageDraw.Draw(fr).rectangle((0, H - 4, int(W * t / total), H), fill=LEAF)
        rgb = fr.convert('RGB')
        pr.stdin.write(rgb.tobytes())
    pr.stdin.close(); pr.wait()
    poster.save(OUT + '/safe-trade-%s-poster.jpg' % mod['slug'], quality=72, optimize=True)
    print(mod['slug'], 'duration %.1fs' % total, 'size', os.path.getsize(out), 'cues', len(cues), flush=True)
mods = json.load(open(BASE + '/video_scripts.json'))['modules']
only = sys.argv[1:] 
for m in mods:
    if only and m['slug'] not in only: continue
    render(m)
