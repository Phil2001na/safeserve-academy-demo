"""Turn the recordings of record.mjs into the staff training videos: captions burned in, a .vtt track and a poster.

    python3 build/render_staff_videos.py /tmp/staffrec
Phone recordings get the captions in a band under the screen, so they never cover a button. Needs ffmpeg.
"""
import glob, json, os, subprocess, sys

S = sys.argv[1] if len(sys.argv) > 1 else '/tmp/staffrec'
O = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'media', 'staff')


def ts(t, ass=False):
    h, m, s = int(t // 3600), int(t % 3600 // 60), t % 60
    return '%d:%02d:%05.2f' % (h, m, s) if ass else '%02d:%02d:%06.3f' % (h, m, s)


for f in sorted(glob.glob(S + '/*.cues.json')):
    slug = os.path.basename(f)[:-10]
    d = json.load(open(f))
    phone, cues = d['phone'], d['cues']
    vtt = ['WEBVTT', '', '1', ts(0.2) + ' --> ' + ts(3.4), 'Staff training video %d of 5: %s' % (d['n'], d['title']), '']
    for k, c in enumerate(cues, 2):
        vtt += [str(k), ts(c['start']) + ' --> ' + ts(c['end']), c['text'], '']
    open(O + '/' + slug + '.vtt', 'w').write('\n'.join(vtt))
    w, h, band = (540, 960, 170) if phone else (1280, 720, 0)
    style = 'Cap,Inter,%d,&H00FFFFFF,&H00FFFFFF,&H1A365C1F,&H1A365C1F,0,0,0,0,100,100,0,0,%d,%d,0,%d,24,24,%d,1' % (
        (28, 1, 0, 5, 0) if phone else (30, 3, 14, 2, 34))
    ass = '[Script Info]\nScriptType: v4.00+\nPlayResX: %d\nPlayResY: %d\nWrapStyle: 0\n\n[V4+ Styles]\nFormat: Name, Fontname, Fontsize, PrimaryColour, SecondaryColour, OutlineColour, BackColour, Bold, Italic, Underline, StrikeOut, ScaleX, ScaleY, Spacing, Angle, BorderStyle, Outline, Shadow, Alignment, MarginL, MarginR, MarginV, Encoding\nStyle: %s\n\n[Events]\nFormat: Layer, Start, End, Style, Name, MarginL, MarginR, MarginV, Effect, Text\n' % (w, h + band, style)
    pos = '{\\pos(%d,%d)}' % (w / 2, h + band / 2) if phone else ''
    for c in cues:
        ass += 'Dialogue: 0,%s,%s,Cap,,0,0,0,,%s%s\n' % (ts(c['start'], True), ts(c['end'], True), pos, c['text'])
    open(S + '/' + slug + '.ass', 'w').write(ass)
    vf = ('scale=%d:%d,pad=%d:%d:0:0:0x174a2b,' % (w, h, w, h + band) if phone else '') + 'fps=15,subtitles=' + S + '/' + slug + '.ass'
    out = O + '/' + slug
    subprocess.run(['ffmpeg', '-y', '-loglevel', 'error', '-i', S + '/' + slug + '.webm', '-vf', vf, '-c:v', 'libx264', '-preset', 'slow', '-crf', '30', '-tune', 'stillimage', '-maxrate', '700k', '-bufsize', '1400k', '-pix_fmt', 'yuv420p', '-an', '-movflags', '+faststart', out + '.mp4'], check=True)
    subprocess.run(['ffmpeg', '-y', '-loglevel', 'error', '-ss', '1.5', '-i', out + '.mp4', '-frames:v', '1', '-vf', 'scale=%s' % ('360:-2' if phone else '854:480'), '-q:v', '6', out + '-poster.jpg'], check=True)
    print(slug, round(os.path.getsize(out + '.mp4') / 1e6, 2), 'MB')
