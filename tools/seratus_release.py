"""Release tested current main automatically; retain a verified manual fallback."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import subprocess
import tarfile
import tempfile
import time
import io

REPOSITORY = 'ditrois/seratus-art-code'
REPOSITORY_ID = 1489841338
REPOSITORY_NAMES = {REPOSITORY, 'ditrois/seratus-art'}
ACTIVATION_APPROVED = True  # Owner-approved cutover; keep independent emergency code stop.
FILES = ('app', 'config', 'database/migrations', 'database/seeders', 'database/factories',
         'lang', 'resources', 'routes', 'vendor', 'public', 'bootstrap/app.php',
         'artisan', 'composer.json', 'composer.lock')
REQUIRED = {'artisan', 'bootstrap/app.php', 'composer.lock', 'vendor/autoload.php',
            'public/index.php', 'public/build/manifest.json'}
MAX_EXPANDED = 512 * 1024**2
MAX_ARCHIVE = 120 * 1024**2
MAX_FILES = 50000


class SupersededCommit(ValueError):
    """A newer protected main exists; an older successful run is a safe no-op."""


def sha(value):
    if not isinstance(value, str) or not re.fullmatch('[a-f0-9]{40}', value):
        raise ValueError('A full lowercase commit SHA is required')
    return value


def request_context(candidate, environ):
    sha(candidate)
    if (environ.get('GITHUB_ACTIONS') != 'true'
            or environ.get('GITHUB_REPOSITORY') not in REPOSITORY_NAMES
            or environ.get('GITHUB_REPOSITORY_ID') != str(REPOSITORY_ID)
            or environ.get('GITHUB_EVENT_NAME') not in ('workflow_dispatch', 'workflow_run')
            or environ.get('GITHUB_REF') != 'refs/heads/main'):
        raise ValueError('Only trusted main deployment contexts are eligible')
    sha(environ.get('GITHUB_SHA'))
    if environ['GITHUB_SHA'] != candidate:
        raise ValueError('Candidate must match the trusted main workflow commit')
    if environ['GITHUB_EVENT_NAME'] == 'workflow_dispatch':
        return None
    try:
        with Path(environ['GITHUB_EVENT_PATH']).open('rb') as source:
            raw = source.read(4 * 1024**2 + 1)
        if len(raw) > 4 * 1024**2:
            raise ValueError('Event data exceeds limit')
        event = json.loads(raw)
        trigger = event['workflow_run']
        if not (trusted_repository(event['repository'])
                and trusted_repository(trigger['head_repository'])
                and trigger['event'] == 'push' and trigger['head_branch'] == 'main'
                and trigger['head_sha'] == candidate
                and trigger['status'] == 'completed' and trigger['conclusion'] == 'success'
                and trigger['path'] == '.github/workflows/ci.yml'
                and all(type(trigger[key]) is int and trigger[key] > 0
                        for key in ('id', 'workflow_id', 'run_attempt'))):
            raise ValueError('Untrusted triggering CI run')
        return trigger
    except (OSError, KeyError, TypeError, ValueError):
        raise ValueError('Trusted successful push/main CI event data is required') from None


def validate_ci(candidate, main, workflow, runs, jobs, trigger=None):
    if sha(candidate) != main:
        raise SupersededCommit('A newer main exists; do not deploy the older commit')
    if (workflow.get('path') != '.github/workflows/ci.yml'
            or type(workflow.get('id')) is not int or workflow['id'] <= 0):
        raise ValueError('Candidate is not current main or the required CI workflow changed')
    matches = [run for run in runs if run.get('head_sha') == candidate
               and run.get('workflow_id') == workflow.get('id')]
    if not matches:
        raise ValueError('Matching CI run is missing')
    latest = max(matches, key=lambda run: run['id'])
    if trigger is not None and any(trigger.get(key) != latest.get(key)
                                   for key in ('id', 'workflow_id', 'run_attempt')):
        raise ValueError('Trigger does not match the latest CI run and attempt')
    if not (latest.get('event') == 'push' and latest.get('head_branch') == 'main'
            and trusted_repository(latest.get('head_repository', {}))
            and latest.get('status') == 'completed' and latest.get('conclusion') == 'success'):
        raise ValueError('Latest matching main CI did not succeed')
    if (len(jobs) != 1 or jobs[0].get('name') != 'tests-build'
            or jobs[0].get('status') != 'completed' or jobs[0].get('conclusion') != 'success'
            or not jobs[0].get('steps')
            or any(step.get('status') != 'completed' or step.get('conclusion') != 'success'
                   for step in jobs[0]['steps'])):
        raise ValueError('Required CI job/steps did not all succeed')
    return latest['id']


def api(path):
    return json.loads(subprocess.check_output(['gh', 'api', path]))


def trusted_repository(data):
    return (type(data.get('id')) is int and data['id'] == REPOSITORY_ID
            and data.get('full_name') in REPOSITORY_NAMES and data.get('private') is False)


def verify(candidate, environ=None):
    trigger = request_context(candidate, os.environ if environ is None else environ)
    if environ is None:
        checked_out = subprocess.check_output(['git', 'rev-parse', 'HEAD'], text=True).strip()
        if checked_out != candidate:
            raise ValueError('Checked-out source does not match the tested candidate')
    current_repository = api('repositories/'+str(REPOSITORY_ID))
    if not trusted_repository(current_repository):
        raise ValueError('Public deployment repository identity changed')
    prefix = 'repos/'+current_repository['full_name']
    main = api(prefix+'/git/ref/heads/main')['object']['sha']
    workflow = api(prefix+'/actions/workflows/ci.yml')
    runs = api(prefix+'/actions/workflows/ci.yml/runs?branch=main&head_sha='+candidate+'&event=push&per_page=100')['workflow_runs']
    matches = [run for run in runs if run.get('head_sha') == candidate and run.get('workflow_id') == workflow.get('id')]
    if not matches:
        raise ValueError('No matching main CI run')
    latest = max(matches, key=lambda run: run['id'])
    jobs = api(prefix+'/actions/runs/'+str(latest['id'])+'/jobs?per_page=100')
    if jobs.get('total_count') != len(jobs['jobs']):
        raise ValueError('Incomplete CI jobs response')
    return validate_ci(candidate, main, workflow, runs, jobs['jobs'], trigger)


def select_current(candidate, environ=None):
    try:
        verify(candidate, environ)
    except SupersededCommit:
        return False
    return True


def digest(file):
    result = hashlib.sha256()
    with file.open('rb') as source:
        for chunk in iter(lambda: source.read(1024**2), b''):
            result.update(chunk)
    return result.hexdigest()


def build(root, target, candidate):
    sha(candidate)
    root, target = Path(root).resolve(), Path(target).resolve()
    if target.exists() or target.is_relative_to(root):
        raise ValueError('Release target must be new and outside the source tree')
    entries = []
    def collect(file, relative):
        if relative in ('public/hot', 'public/storage'):
            return  # No dev URL or uploaded media mount in a code release.
        if any(part == '.git' or part.startswith('.env') for part in Path(relative).parts):
            raise ValueError('Environment and Git material cannot enter a release')
        if file.is_symlink() or not file.resolve().is_relative_to(root):
            raise ValueError('Release links are not permitted')
        if file.is_dir():
            for child in sorted(file.iterdir()):
                collect(child, relative+'/'+child.name)
        elif file.is_file() and file.stat().st_nlink == 1:
            entries.append((file, relative, file.stat().st_size))
        else:
            raise ValueError('Missing or special release input')
    for name in FILES:
        collect(root/name, name)
    if not REQUIRED.issubset({path for _, path, _ in entries}):
        raise ValueError('Required built runtime files missing')
    if len(entries)+1 > MAX_FILES or sum(size for _, _, size in entries) > MAX_EXPANDED-1024:
        raise ValueError('Release exceeds receiver limits')
    # Exclusive creation prevents overwriting another archive. Only a partially
    # created output of this invocation may be removed on failure.
    created = False
    try:
        with target.open('xb') as output:
            created = True
            with tarfile.open(fileobj=output, mode='w:gz', dereference=False) as stream:
                for file, relative, _ in entries:
                    info = stream.gettarinfo(str(file), arcname=relative)
                    if not info.isfile():
                        raise ValueError('Release input changed type')
                    with file.open('rb') as source:
                        stream.addfile(info, source)
                data = json.dumps({'sha': candidate}).encode()
                info = tarfile.TarInfo('.ovh-release.json'); info.mode = 0o640; info.size = len(data)
                stream.addfile(info, io.BytesIO(data))
        if target.stat().st_size > MAX_ARCHIVE:
            raise ValueError('Compressed release exceeds receiver limits')
        return digest(target)
    except BaseException:
        if created:
            target.unlink(missing_ok=True)
        raise


def deploy(candidate, archive):
    if ACTIVATION_APPROVED is not True:
        raise RuntimeError('Deployment is disabled in code; a separately reviewed cutover is required')
    verify(candidate)  # Recheck latest main and CI immediately before transport.
    archive = Path(archive)
    if not archive.is_file() or archive.is_symlink() or archive.stat().st_size > MAX_ARCHIVE:
        raise ValueError('Invalid release archive')
    host = os.environ.get('OVH_DEPLOY_HOST', '')
    known = os.environ.get('OVH_DEPLOY_KNOWN_HOSTS', '')
    key = os.environ.get('OVH_DEPLOY_SSH_KEY', '')
    if not re.fullmatch('[A-Za-z0-9][A-Za-z0-9.-]{0,252}', host) or not known.strip() or not key.strip():
        raise ValueError('Protected deployment configuration is not ready')
    temp = os.environ.get('RUNNER_TEMP')
    if not temp or not Path(temp).is_dir():
        raise ValueError('Runner temporary directory required')
    with tempfile.TemporaryDirectory(prefix='seratus-deploy-', dir=temp) as directory:
        directory = Path(directory); directory.chmod(0o700)
        private = directory/'key'; private.write_text(key); private.chmod(0o600)
        hosts = directory/'known_hosts'; hosts.write_text(known); hosts.chmod(0o600)
        subprocess.run(['ssh-keygen', '-F', host, '-f', str(hosts)], check=True, capture_output=True)
        options = ['ssh', '-i', str(private), '-o', 'IdentitiesOnly=yes', '-o', 'BatchMode=yes',
                   '-o', 'StrictHostKeyChecking=yes', '-o', 'UserKnownHostsFile='+str(hosts),
                   '-o', 'ConnectTimeout=15', '-o', 'ServerAliveInterval=15', 'seratus-deploy@'+host]
        try:
            prior = subprocess.run([*options, 'status '+candidate], capture_output=True, timeout=30)
            if prior.returncode:
                raise ValueError('Status unavailable')
            state = json.loads(prior.stdout)
            if not isinstance(state, dict):
                raise ValueError('Invalid receiver status')
        except (OSError, subprocess.TimeoutExpired, ValueError):
            raise RuntimeError('Existing deployment status unavailable; do not upload or replay') from None
        if (state.get('status') == 'success' and state.get('sha') == candidate
                and state.get('live_sha') == candidate and state.get('asset_checks')):
            return None  # A successful receipt already exists; never resubmit it.
        if state.get('status') != 'unknown' or state.get('sha') != candidate:
            raise RuntimeError('Existing deployment needs inspection; never replay automatically')
        with archive.open('rb') as source:
            try:
                result = subprocess.run([*options, 'deploy '+sha(candidate)+' '+digest(archive)],
                                        stdin=source, capture_output=True, timeout=180)
            except (OSError, subprocess.TimeoutExpired):
                raise RuntimeError('Upload outcome uncertain; inspect status, never replay automatically') from None
        if result.returncode:
            raise RuntimeError('Upload outcome uncertain; inspect status, never replay automatically')
        for _ in range(90):
            try:
                result = subprocess.run([*options, 'status '+candidate], capture_output=True, timeout=30)
            except (OSError, subprocess.TimeoutExpired):
                raise RuntimeError('Status unavailable; remote work may continue, do not replay') from None
            if result.returncode:
                raise RuntimeError('Status unavailable; remote work may continue, do not replay')
            state = json.loads(result.stdout)
            status = state.get('status')
            if status == 'success':
                if state.get('live_sha') != candidate or not state.get('asset_checks'):
                    raise RuntimeError('Success receipt incomplete; inspect without replaying')
                return candidate
            if status == 'failed':
                raise RuntimeError('Remote deployment failed; human recovery review required')
            if status not in ('queued', 'preparing', 'offsite_backup', 'draining', 'migrating'):
                raise RuntimeError('Unknown remote state; inspect without replaying')
            time.sleep(5)
        raise RuntimeError('Remote work may still continue; query status, do not replay or restore blindly')


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('operation', choices=['select', 'verify', 'build', 'deploy'])
    parser.add_argument('commit_sha')
    parser.add_argument('archive', nargs='?')
    args = parser.parse_args()
    if args.operation == 'select':
        selected = select_current(args.commit_sha)
        with Path(os.environ['GITHUB_OUTPUT']).open('a') as output:
            output.write('deploy='+('true' if selected else 'false')+'\n')
        print('Selected tested current main' if selected else 'Skipped superseded commit')
    elif args.operation == 'verify':
        print('Verified matching main CI run '+str(verify(args.commit_sha)))
    elif args.archive is None:
        parser.error('archive path required')
    elif args.operation == 'build':
        print('Release SHA256 '+build(Path.cwd(), Path(args.archive), args.commit_sha))
    else:
        result = deploy(args.commit_sha, args.archive)
        print('Verified deployed commit '+result if result else 'Existing successful receipt; upload skipped')


if __name__ == '__main__':
    try:
        main()
    except SupersededCommit:
        print('Skipped superseded commit; no deployment submitted')
