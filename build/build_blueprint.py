
import base64, json, io, os, sys, hashlib
from PIL import Image
B = '/workspace/applications/meno-foods-safe-trade/_build_final'
D = '/workspace/applications/meno-foods-safe-trade/wp-demo'
def php_sq(s): return s.replace('\\', '\\\\').replace("'", "\\'")
def png_b64(path, w):
    im = Image.open(path); im = im.resize((w, round(w * im.height / im.width)), Image.LANCZOS)
    im = im.quantize(colors=48, method=Image.Quantize.FASTOCTREE)
    buf = io.BytesIO(); im.save(buf, 'PNG', optimize=True); return base64.b64encode(buf.getvalue()).decode()
head = open(B + '/setup_head.php.part').read(); helpers = open(B + '/helpers.php.part').read(); body = open(B + '/setup_body.php.part').read()
scripts = json.dumps(json.load(open(B + '/video_scripts.json')), ensure_ascii=False)
body = body.replace('__LOGO_GREEN_B64__', png_b64(B + '/assets/meno-logo-green.png', 360)).replace('__LOGO_WHITE_B64__', png_b64(B + '/assets/meno-logo-white.png', 360))
body = body.replace('__VIDEO_SCRIPTS_JSON__', php_sq(scripts)).replace('__SITE_CSS__', php_sq(open(B + '/site.css').read())).replace('__STAFF_CSS__', php_sq(open(B + '/staff.css').read()))
body = body.replace("$ss_astra['body-font-family']               = \"'Poppins', sans-serif\";\n", '')
tutor_colors = "\n$ss_topt = (array) get_option( 'tutor_option', array() );\n$ss_topt['color_preset_type'] = 'custom';\n$ss_topt['tutor_primary_color'] = '#1f5c36';\n$ss_topt['tutor_primary_hover_color'] = '#174a2b';\nupdate_option( 'tutor_option', $ss_topt );\n"
body = body.replace("wp_update_custom_css_post( $ss_css );", "wp_update_custom_css_post( $ss_css );" + tutor_colors)
setup = head + '/* -------------------------------------------------------------------------\n * 1. Helpers\n * ---------------------------------------------------------------------- */\n\n' + helpers + body
open(D + '/setup.php', 'w').write(setup)
mu = open(D + '/mu-plugin/safe-trade-tools.php').read()
media = sorted(os.listdir(D + '/media'))
def blueprint(base):
    steps = [
        {'step': 'login', 'username': 'admin', 'password': 'password'},
        {'step': 'installTheme', 'themeData': {'resource': 'wordpress.org/themes', 'slug': 'astra'}, 'options': {'activate': True}, 'progress': {'caption': 'Installing the Astra theme'}},
        {'step': 'installPlugin', 'pluginData': {'resource': 'wordpress.org/plugins', 'slug': 'tutor'}, 'options': {'activate': True}, 'progress': {'caption': 'Installing Tutor LMS'}},
        {'step': 'mkdir', 'path': '/wordpress/wp-content/mu-plugins'},
        {'step': 'mkdir', 'path': '/wordpress/wp-content/uploads/safe-trade-media/staff'},
        {'step': 'writeFile', 'path': '/wordpress/wp-content/mu-plugins/safe-trade-tools.php', 'data': mu},
    ]
    for f in media:
        if os.path.isdir(D + '/media/' + f):
            for g in sorted(os.listdir(D + '/media/' + f)):
                steps.append({'step': 'writeFile', 'path': '/wordpress/wp-content/uploads/safe-trade-media/%s/%s' % (f, g), 'data': {'resource': 'url', 'url': '%s/%s/%s' % (base, f, g)}})
        else:
            steps.append({'step': 'writeFile', 'path': '/wordpress/wp-content/uploads/safe-trade-media/' + f, 'data': {'resource': 'url', 'url': '%s/%s' % (base, f)}})
    steps[-1].setdefault('progress', {'caption': 'Downloading lesson videos'})
    steps += [
        {'step': 'writeFile', 'path': '/tmp/safe-trade-setup.php', 'data': setup},
        {'step': 'runPHP', 'code': "<?php\nrequire_once '/wordpress/wp-load.php';\nrequire '/tmp/safe-trade-setup.php';\n", 'progress': {'caption': 'Building the SAFE TRADE demo'}},
    ]
    return {'$schema': 'https://playground.wordpress.net/blueprint-schema.json',
            'meta': {'title': 'SAFE TRADE learning platform concept demo', 'description': "Concept demo prepared by Cantex Digital Marketing Solutions for Meno's SAFE TRADE application. WordPress, free Tutor LMS and the free Astra theme.", 'author': 'Cantex Digital Marketing Solutions', 'categories': ['LMS', 'Education', 'Demo']},
            'landingPage': '/', 'preferredVersions': {'php': '8.3', 'wp': 'latest'}, 'features': {'networking': True}, 'steps': steps}
mode = sys.argv[1] if len(sys.argv) > 1 else 'local'
if mode == 'local':
    json.dump(blueprint('http://127.0.0.1:8099/media'), open(D + '/blueprint.local.json', 'w'), ensure_ascii=False, indent=1)
repo_base = 'https://raw.githubusercontent.com/hendrickantewa-hub/safeserve-academy-demo/main/media'
json.dump(blueprint(repo_base), open(D + '/blueprint.json', 'w'), ensure_ascii=False, indent=1)
print('setup.php', len(setup), 'blueprint.json', os.path.getsize(D + '/blueprint.json'), 'media files', media)
