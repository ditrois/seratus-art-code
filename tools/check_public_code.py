"""Read-only candidate manifest. Never copies code, rewrites Git or publishes."""
import hashlib
import json
import re
import subprocess
from pathlib import Path, PurePosixPath

ROOT = Path(__file__).resolve().parents[1]
PUBLIC_ASSETS = {
    'public/favicon.svg': 'efbd63f0ea0e9b5b0990f544a67a448f09c47a66787fd7d67fca7fab52a9fc0f',
}
FIXTURES = {
    'tests/Fixtures/marketplace.csv': 'd4de414f9f3b35570e65a13c63b47c62d74db44df87386a7abad3279052cc079',
    'tests/Fixtures/operations.csv': 'e1fd442bb515f6622932549621329621afc9261ca7a324d73e09704d42e8de9e',
}
PLACEHOLDERS = {
    'bootstrap/cache/.gitignore': '240a3e0d37d2e86b614063f5347eb02d4f99ca6c254de6b82871ff8d95532a7d',
    'database/.gitignore': 'e758642d95e83e907e010b6e46b07b3f953c7cef11fe5ebefc2a77b9d7b4d5f7',
    'storage/app/.gitignore': '854903e02936ef3c773a96e83c67b3dfe14d5bea3d4d2224adbfc596976c6994',
    'storage/app/public/.gitignore': '240a3e0d37d2e86b614063f5347eb02d4f99ca6c254de6b82871ff8d95532a7d',
    'storage/framework/.gitignore': '2e62e89b0f57a28ffe0a4560a95169392006bfc864d88193103ccd86cf20ab31',
    'storage/framework/cache/.gitignore': '32f79194633ddb34f013c6ee8819d112104ff822357adf308ec385b46a7f42f6',
    'storage/framework/cache/data/.gitignore': '240a3e0d37d2e86b614063f5347eb02d4f99ca6c254de6b82871ff8d95532a7d',
    'storage/framework/sessions/.gitignore': '240a3e0d37d2e86b614063f5347eb02d4f99ca6c254de6b82871ff8d95532a7d',
    'storage/framework/testing/.gitignore': '240a3e0d37d2e86b614063f5347eb02d4f99ca6c254de6b82871ff8d95532a7d',
    'storage/framework/views/.gitignore': '240a3e0d37d2e86b614063f5347eb02d4f99ca6c254de6b82871ff8d95532a7d',
    'storage/logs/.gitignore': '240a3e0d37d2e86b614063f5347eb02d4f99ca6c254de6b82871ff8d95532a7d',
}
EXACT = {
    '.gitignore', '.editorconfig', 'jsconfig.json', '.env.example', 'README.md', 'LICENSE', 'THIRD_PARTY_NOTICES.md', 'artisan',
    'composer.json', 'composer.lock', 'package.json', 'package-lock.json', 'phpunit.xml',
    'vite.config.js', 'vitest.config.js', 'vitest.config.mjs', 'tailwind.config.js', 'postcss.config.js',
    'bootstrap/app.php', 'bootstrap/.gitignore', 'public/index.php', 'public/.htaccess',
    'public/robots.txt', 'public/favicon.svg', 'docs/security-hardening.md', 'docs/public-code-plan.md',
    'tools/check_public_code.py', 'docs/public-ci.yml.example', 'docs/public-code-README.md',
    '.github/workflows/ci.yml', '.github/workflows/deploy.yml',
    'tools/seratus_release.py', 'docs/deployment-readiness.md',
    '.github/CODEOWNERS', 'tools/check_cutover_readiness.py', 'docs/cutover-runbook.md',
    'bootstrap/cache/.gitignore', 'database/.gitignore',
    'storage/app/.gitignore', 'storage/app/public/.gitignore', 'storage/framework/.gitignore',
    'storage/framework/cache/.gitignore', 'storage/framework/cache/data/.gitignore',
    'storage/framework/sessions/.gitignore', 'storage/framework/testing/.gitignore',
    'storage/framework/views/.gitignore', 'storage/logs/.gitignore',
}
REPLACEMENTS = {'docs/public-ci.yml.example': '.github/workflows/ci.yml',
                'docs/public-code-README.md': 'README.md'}
PREFIXES = ('licenses/', 'app/', 'config/', 'database/migrations/', 'database/factories/',
            'database/seeders/', 'lang/', 'resources/', 'routes/', 'tests/')


def forbidden(path):
    name = Path(path).name.lower()
    if path in FIXTURES:
        return False
    if path.startswith('storage/') and name == '.gitignore':
        return False  # Empty-directory placeholders, never application data.
    return (name.startswith('.env') and path != '.env.example'
            or name in ('env', 'adminer.php') or 'recovery' in name
            or bool(re.search(r'\.(?:sql|sqlite3?|db|csv|log|zip|tgz|gz|pem|key|p12|pfx)$', name))
            or path.startswith(('public/build/', 'bootstrap/ssr/', 'storage/', 'vendor/', 'node_modules/')))


def inspect(paths, root=ROOT):
    selected, excluded, errors = [], [], []
    for path in sorted(set(paths)):
        if (not path or '\\' in path or PurePosixPath(path).is_absolute()
                or any(part in ('', '.', '..') for part in path.split('/'))):
            errors.append('Noncanonical candidate path rejected')
            continue
        if path in ('tests/feature-matrix.json', 'tests/import_mysql_dump_test.py'):
            excluded.append(path)  # Private migration evidence / ops-dependent tests.
            continue
        if forbidden(path):
            errors.append('Forbidden tracked code path: '+path)
            continue
        if not (path in EXACT or path.startswith(PREFIXES)):
            excluded.append(path)
            continue
        file = root/path
        parts = PurePosixPath(path).parts
        if (any(root.joinpath(*parts[:n]).is_symlink() for n in range(1, len(parts)+1))
                or not file.resolve().is_relative_to(root.resolve())):
            errors.append('Candidate links are not permitted: '+path)
            continue
        if not file.is_file():
            excluded.append(path)
            continue
        raw = file.read_bytes()
        if path in PLACEHOLDERS and hashlib.sha256(raw).hexdigest() != PLACEHOLDERS[path]:
            errors.append('Runtime placeholder changed; needs review: '+path)
            continue
        if path in PUBLIC_ASSETS and hashlib.sha256(raw).hexdigest() != PUBLIC_ASSETS[path]:
            errors.append('Reviewed public artwork changed; needs rights review: '+path)
            continue
        if path.startswith(('resources/', 'config/', 'public/')):
            text = raw.decode(errors='replace')
            if re.search(r'\bG-[A-Z0-9]{4,20}\b', text):
                errors.append('Hardcoded analytics identifier in candidate source (value withheld)')
            if any(marker in text for marker in ('M305.8 81.125', 'M687.3279,276.08691', '270.75986')):
                errors.append('Legacy third-party logo/illustration geometry returned: '+path)
        if path in FIXTURES and hashlib.sha256(raw).hexdigest() != FIXTURES[path]:
            errors.append('Synthetic fixture changed; needs manual privacy review: '+path)
            continue
        # Images and other binaries need separate rights/privacy review.
        if b'\0' in raw or file.suffix.lower() in ('.png', '.jpg', '.jpeg', '.webp', '.mp4', '.mp3', '.ico'):
            excluded.append(path)
            continue
        if path == '.env.example':
            for line in raw.decode().splitlines():
                if re.match(r'^(?:APP_KEY|.*PASSWORD|.*SECRET.*|.*TOKEN.*|.*ACCESS_KEY.*)=', line):
                    if line.partition('=')[2].strip().strip('\"\'') not in ('', 'null'):
                        errors.append('Nonempty credential example (value withheld)')
        selected.append(path)
    return selected, excluded, errors


def candidate_mapping(selected):
    """Source-to-target mapping only; no copying or writes to the real index."""
    mapping = {path: path for path in selected}
    for source, target in REPLACEMENTS.items():
        if source in mapping:
            del mapping[source]
            mapping[target] = source
    return dict(sorted(mapping.items()))


if __name__ == '__main__':
    paths = subprocess.check_output(['git', 'ls-files', '--cached', '--others', '--exclude-standard', '-z'], cwd=ROOT).decode().split('\0')
    selected, excluded, errors = inspect(p for p in paths if p)
    print(json.dumps({'hygiene_passed': not errors, 'candidate_paths': selected,
                     'candidate_mapping': candidate_mapping(selected),
                     'excluded_paths': excluded, 'errors': errors, 'publication_allowed': False,
                     'publication_blockers': ['Owner publication approval absent', 'Final selected-tree, rights and artifact review required'],
                     'deployment_cutover_authorized': False}, indent=2))
    raise SystemExit(bool(errors))
