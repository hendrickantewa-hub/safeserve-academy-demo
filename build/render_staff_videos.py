
import json, subprocess, os, re
S='/workspace/applications/meno-foods-safe-trade/wp-demo-test-logs/v4/staffrec'
O='/workspace/applications/meno-foods-safe-trade/wp-demo/media/staff'
os.makedirs(O, exist_ok=True)
titles={'staff-01-enrol-learners':'Enrol learners','staff-02-update-a-lesson':'Add or update a lesson','staff-03-set-up-a-quiz':'Set up a quiz','staff-04-review-assignments':'Review assignments','staff-05-export-progress-report':'Export the progress report'}
def ts(t,sep='.'):
    h=int(t//3600); m=int(t%3600//60); s=t%60
    return '%02d:%02d:%06.3f'%(h,m,s) if sep=='.' else '%d:%02d:%05.2f'%(h,m,s)
bad=re.compile(r'[\u2010-\u2015\-]')
for i,(slug,title) in enumerate(titles.items(),1):
    cues=json.load(open(S+'/'+slug+'.cues.json'))
    for c in cues: assert not bad.search(c['text']), c['text']
    vtt=['WEBVTT','', '1', ts(0.2)+' --> '+ts(3.7), 'Staff training video %d of 5: %s'%(i,title),'']
    for k,c in enumerate(cues,2):
        vtt += [str(k), ts(c['start'])+' --> '+ts(c['end']), c['text'], '']
    open(O+'/'+slug+'.vtt','w').write('\n'.join(vtt))
    ass='''[Script Info]
ScriptType: v4.00+
PlayResX: 1280
PlayResY: 720
WrapStyle: 0

[V4+ Styles]
Format: Name, Fontname, Fontsize, PrimaryColour, SecondaryColour, OutlineColour, BackColour, Bold, Italic, Underline, StrikeOut, ScaleX, ScaleY, Spacing, Angle, BorderStyle, Outline, Shadow, Alignment, MarginL, MarginR, MarginV, Encoding
Style: Cap,Poppins,30,&H00FFFFFF,&H00FFFFFF,&H1A365C1F,&H1A365C1F,0,0,0,0,100,100,0,0,3,14,0,2,120,120,34,1

[Events]
Format: Layer, Start, End, Style, Name, MarginL, MarginR, MarginV, Effect, Text
'''
    for c in cues:
        ass += 'Dialogue: 0,%s,%s,Cap,,0,0,0,,%s\n'%(ts(c['start'],','),ts(c['end'],','),c['text'].replace('\n',' '))
    open(S+'/'+slug+'.ass','w').write(ass)
    fd='/usr/share/fonts/truetype/sand-box/google/Poppins'
    subprocess.run(['ffmpeg','-y','-loglevel','error','-i',S+'/'+slug+'.webm','-vf','fps=15,subtitles=%s:fontsdir=%s'%(S+'/'+slug+'.ass',fd),
      '-c:v','libx264','-preset','slow','-crf','30','-tune','stillimage','-maxrate','700k','-bufsize','1400k','-pix_fmt','yuv420p','-an','-movflags','+faststart',O+'/'+slug+'.mp4'],check=True)
    subprocess.run(['ffmpeg','-y','-loglevel','error','-ss','1.5','-i',O+'/'+slug+'.mp4','-frames:v','1','-vf','scale=854:480','-q:v','5',O+'/'+slug+'-poster.jpg'],check=True)
    d=subprocess.run(['ffprobe','-v','error','-show_entries','format=duration:stream=width,height','-of','csv=p=0',O+'/'+slug+'.mp4'],capture_output=True,text=True).stdout.split()
    print(slug, d, os.path.getsize(O+'/'+slug+'.mp4'))
