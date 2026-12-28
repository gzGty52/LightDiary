"""Build the install ZIP from the tracked distribution files in a clean checkout."""
import hashlib
from pathlib import Path
import re
import subprocess
import sys
import zipfile

if len(sys.argv) not in (2, 3) or (len(sys.argv) == 3 and sys.argv[2] != '--dev'):
    raise SystemExit('Usage: package.py VERSION [--dev]')
version = sys.argv[1]
dev = len(sys.argv) == 3
if not re.fullmatch(r'[0-9]+\.[0-9]+\.[0-9]+', version):
    raise SystemExit('Expected a version like 0.3.4')
if subprocess.check_output(['git', 'status', '--porcelain', '--untracked-files=normal']):
    raise SystemExit('Clean the working tree before building')
head = subprocess.check_output(['git', 'rev-parse', 'HEAD'], text=True).strip()
if not dev and f'v{version}' not in subprocess.check_output(['git', 'tag', '--points-at', head], text=True).splitlines():
    raise SystemExit(f'Release builds require HEAD at v{version}. Use --dev for a development build.')
for header in ('usr/themes/LightDiary/index.php', 'usr/plugins/FilmDiary/Plugin.php'):
    if f' * @version {version}' not in Path(header).read_text().splitlines():
        raise SystemExit(f'Unexpected version in {header}')

files = subprocess.check_output([
    'git', 'ls-files', '-z', '--', 'LICENSE', 'CHANGELOG.md', 'README.md',
    'docs/guide.md', 'docs/development.md', 'docs/desktop-*.jpg', 'docs/mobile-*.jpg',
    'usr/themes/LightDiary', 'usr/plugins/FilmDiary'
]).decode().split('\0')[:-1]
if 'LICENSE' not in files or 'README.md' not in files:
    raise SystemExit('Missing distribution documents')
out = Path('dist')
out.mkdir(exist_ok=True)
suffix = f'-dev-{head[:12]}' if dev else ''
package = out / f'LightDiary-Typecho-{version}{suffix}.zip'
# Store without compression to keep the ZIP byte-identical across zlib versions.
with zipfile.ZipFile(package, 'w') as archive:
    for name in sorted(files):
        path = Path(name)
        if path.is_symlink() or not path.is_file():
            raise SystemExit(f'Invalid package file: {name}')
        info = zipfile.ZipInfo(name)
        info.create_system = 3
        info.external_attr = 0o100644 << 16
        archive.writestr(info, path.read_bytes())
digest = hashlib.sha256(package.read_bytes()).hexdigest()
(out / (package.name + '.sha256')).write_text(f'{digest}  {package.name}\n')
print(f'{package.name}: {digest}')
