"""Offline/synthetic checks only. Never invokes SSH or requests a deployment."""
import copy
import importlib.util
import io
import json
from pathlib import Path
import subprocess
import tarfile
import tempfile
import unittest
from unittest.mock import patch

ROOT = Path(__file__).resolve().parents[1]
spec = importlib.util.spec_from_file_location('seratus_release', ROOT/'tools/seratus_release.py')
release = importlib.util.module_from_spec(spec); spec.loader.exec_module(release)
SHA = 'a'*40


def workflow():
    data = json.loads(subprocess.check_output(['ruby', '-ryaml', '-rjson', '-e',
        'puts JSON.generate(YAML.safe_load(STDIN.read, aliases: false))'],
        input=(ROOT/'.github/workflows/deploy.yml').read_bytes()))
    if 'true' in data:
        data['on'] = data.pop('true')
    return data


def context():
    return {'GITHUB_ACTIONS': 'true', 'GITHUB_REPOSITORY': release.REPOSITORY,
            'GITHUB_EVENT_NAME': 'workflow_dispatch', 'GITHUB_REF': 'refs/heads/main', 'GITHUB_SHA': SHA}


def ci_inputs():
    return {'main': SHA, 'workflow': {'id': 1, 'path': '.github/workflows/ci.yml'},
            'runs': [{'id': 20, 'workflow_id': 1, 'head_sha': SHA, 'event': 'push', 'head_branch': 'main',
                      'head_repository': {'full_name': release.REPOSITORY}, 'status': 'completed', 'conclusion': 'success'}],
            'jobs': [{'name': 'tests-build', 'status': 'completed', 'conclusion': 'success',
                      'steps': [{'status': 'completed', 'conclusion': 'success'}]}]}


def runtime_fixture(root):
    for name in release.FILES:
        path = root/name
        if name in ('bootstrap/app.php', 'artisan', 'composer.json', 'composer.lock'):
            path.parent.mkdir(parents=True, exist_ok=True); path.write_text('synthetic')
        else:
            path.mkdir(parents=True, exist_ok=True)
    for name in release.REQUIRED:
        path = root/name; path.parent.mkdir(parents=True, exist_ok=True); path.write_text('synthetic')


class ManualDeploymentPolicyTest(unittest.TestCase):
    def test_public_manifest_includes_only_the_new_public_preparation_paths(self):
        spec = importlib.util.spec_from_file_location('public_manifest', ROOT/'tools/check_public_code.py')
        policy = importlib.util.module_from_spec(spec); spec.loader.exec_module(policy)
        for path in ['.github/workflows/ci.yml', '.github/workflows/deploy.yml',
                     'tools/seratus_release.py', 'docs/deployment-readiness.md']:
            self.assertIn(path, policy.EXACT)
        self.assertNotIn('.github/workflows/deploy-ovh.yml', policy.EXACT)
        self.assertTrue(policy.forbidden('.env.production'))

    def test_dispatch_only_trusted_main_job_and_read_permissions(self):
        data = workflow()
        self.assertEqual({'workflow_dispatch': {'inputs': {'commit_sha': {
            'description': 'Full current main SHA with successful Public tests and build',
            'required': True, 'type': 'string'}}}}, data['on'])
        self.assertEqual({'contents': 'read', 'actions': 'read'}, data['permissions'])
        self.assertEqual({'group': 'ovh-seratus-production', 'cancel-in-progress': False}, data['concurrency'])
        self.assertEqual({'deploy'}, set(data['jobs']))
        job = data['jobs']['deploy']
        self.assertEqual("github.repository == 'ditrois/seratus-art-code' && github.event_name == 'workflow_dispatch' && github.ref == 'refs/heads/main'", job['if'])
        self.assertEqual('ubuntu-latest', job['runs-on'])
        self.assertEqual({'name': 'ovh-production'}, job['environment'])
        self.assertLessEqual(job['timeout-minutes'], 20)

    def test_actions_are_reviewed_pins_and_checkout_is_workflow_commit(self):
        steps = workflow()['jobs']['deploy']['steps']
        self.assertEqual([
            'actions/checkout@11d5960a326750d5838078e36cf38b85af677262',
            'shivammathur/setup-php@eb7c497e18156a6bbabfef1d3a82760b9eda3962',
            'actions/setup-node@49933ea5288caeca8642d1e84afbd3f7d6820020',
        ], [step['uses'] for step in steps if 'uses' in step])
        self.assertEqual({'ref': '${{ github.sha }}', 'persist-credentials': False}, steps[0]['with'])
        self.assertEqual('python3 tools/seratus_release.py verify "$CANDIDATE_SHA"', steps[1]['run'])
        self.assertNotIn('secrets.', json.dumps(steps[:-1]))
        self.assertEqual('${{ secrets.OVH_DEPLOY_SSH_KEY }}', steps[-1]['env']['OVH_DEPLOY_SSH_KEY'])
        for step in steps:
            self.assertNotIn('${{ inputs.', step.get('run', ''))

    def test_emergency_code_stop_rejects_before_api_key_files_or_ssh(self):
        self.assertIs(release.ACTIVATION_APPROVED, True)
        with patch.object(release, 'ACTIVATION_APPROVED', False), \
             patch.object(release, 'verify') as verify, patch.object(release.subprocess, 'run') as run, \
             patch.object(release.tempfile, 'TemporaryDirectory') as directory:
            with self.assertRaisesRegex(RuntimeError, 'disabled in code'):
                release.deploy(SHA, '/synthetic/no-file.tar.gz')
            verify.assert_not_called(); run.assert_not_called(); directory.assert_not_called()

    def test_mock_transport_submits_once_checks_receipt_and_cleans_key(self):
        # Synthetic placeholder only, and every external command is mocked.
        for outcome in ['success', 'upload-error', 'status-error', 'wrong-sha', 'failed', 'unknown']:
            with self.subTest(outcome=outcome), tempfile.TemporaryDirectory() as directory:
                root = Path(directory); archive = root/'input.tar.gz'; archive.write_bytes(b'synthetic archive')
                keys = root/'runner'; keys.mkdir()
                env = {'RUNNER_TEMP': str(keys), 'OVH_DEPLOY_HOST': 'example.invalid',
                       'OVH_DEPLOY_KNOWN_HOSTS': 'synthetic host identity', 'OVH_DEPLOY_SSH_KEY': 'synthetic placeholder'}
                state = {'status': 'success', 'live_sha': SHA, 'asset_checks': [{'path': '/synthetic.js'}]}
                if outcome == 'wrong-sha': state['live_sha'] = 'b'*40
                if outcome == 'failed': state['status'] = 'failed'
                if outcome == 'unknown': state['status'] = 'unexpected'
                replies = [subprocess.CompletedProcess([], 0),
                           subprocess.CompletedProcess([], 1 if outcome == 'upload-error' else 0),
                           subprocess.CompletedProcess([], 1 if outcome == 'status-error' else 0, json.dumps(state).encode())]
                with patch.object(release, 'ACTIVATION_APPROVED', True), patch.object(release, 'verify') as verify, \
                     patch.dict(release.os.environ, env, clear=True), patch.object(release.subprocess, 'run', side_effect=replies) as run:
                    if outcome == 'success':
                        self.assertEqual(SHA, release.deploy(SHA, archive))
                    else:
                        with self.assertRaises(RuntimeError): release.deploy(SHA, archive)
                    verify.assert_called_once_with(SHA)
                    sends = [call for call in run.call_args_list if call.args[0][-1].startswith('deploy ')]
                    self.assertEqual(1, len(sends))
                    self.assertIn('StrictHostKeyChecking=yes', sends[0].args[0])
                self.assertEqual([], list(keys.iterdir()))

    def test_mock_upload_timeout_never_replays_and_still_cleans_key(self):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory); archive = root/'input.tar.gz'; archive.write_bytes(b'synthetic archive')
            keys = root/'runner'; keys.mkdir()
            env = {'RUNNER_TEMP': str(keys), 'OVH_DEPLOY_HOST': 'example.invalid',
                   'OVH_DEPLOY_KNOWN_HOSTS': 'synthetic host identity', 'OVH_DEPLOY_SSH_KEY': 'synthetic placeholder'}
            with patch.object(release, 'ACTIVATION_APPROVED', True), patch.object(release, 'verify'), \
                 patch.dict(release.os.environ, env, clear=True), patch.object(release.subprocess, 'run',
                 side_effect=[subprocess.CompletedProcess([], 0), subprocess.TimeoutExpired('mock-command', 1)]) as run:
                with self.assertRaisesRegex(RuntimeError, 'uncertain'):
                    release.deploy(SHA, archive)
                self.assertEqual(2, run.call_count)
            self.assertEqual([], list(keys.iterdir()))

    def test_only_manual_matching_main_context_qualifies(self):
        release.request_context(SHA, context())
        for key, value in [('GITHUB_ACTIONS', 'false'), ('GITHUB_REPOSITORY', 'other/repo'),
                           ('GITHUB_EVENT_NAME', 'pull_request'), ('GITHUB_EVENT_NAME', 'pull_request_target'),
                           ('GITHUB_REF', 'refs/heads/other'), ('GITHUB_SHA', 'b'*40)]:
            with self.subTest(key=key, value=value), self.assertRaises(ValueError):
                release.request_context(SHA, {**context(), key: value})
        for value in ['', 'a'*7, 'A'*40, 'x'*40, SHA+'\n', SHA+'; invalid']:
            with self.assertRaises(ValueError):
                release.sha(value)

    def test_current_main_ci_and_all_steps_must_succeed(self):
        data = ci_inputs()
        self.assertEqual(20, release.validate_ci(SHA, **data))
        mutations = [
            lambda d: d.update(main='b'*40),
            lambda d: d['workflow'].update(path='.github/workflows/other.yml'),
            lambda d: d.update(runs=[]),
            lambda d: d['runs'][0].update(event='pull_request'),
            lambda d: d['runs'][0].update(head_branch='other'),
            lambda d: d['runs'][0]['head_repository'].update(full_name='other/fork'),
            lambda d: d['runs'][0].update(status='in_progress'),
            lambda d: d['runs'][0].update(conclusion='failure'),
            lambda d: d.update(jobs=[]),
            lambda d: d['jobs'][0].update(name='not-tests'),
            lambda d: d['jobs'][0].update(conclusion='skipped'),
            lambda d: d['jobs'][0]['steps'][0].update(conclusion='skipped'),
            lambda d: d['jobs'][0].update(steps=[]),
        ]
        for mutate in mutations:
            candidate = copy.deepcopy(data); mutate(candidate)
            with self.subTest(case=mutations.index(mutate)), self.assertRaises(ValueError):
                release.validate_ci(SHA, **candidate)

    def test_older_success_cannot_hide_a_newer_failed_run(self):
        data = ci_inputs()
        data['runs'].append({**data['runs'][0], 'id': 21, 'conclusion': 'failure'})
        with self.assertRaises(ValueError):
            release.validate_ci(SHA, **data)

    def test_verify_uses_read_only_api_and_matching_workflow_jobs(self):
        data = ci_inputs()
        replies = [{'object': {'sha': SHA}}, data['workflow'], {'workflow_runs': data['runs']},
                   {'total_count': 1, 'jobs': data['jobs']}]
        with patch.object(release, 'api', side_effect=replies) as api:
            self.assertEqual(20, release.verify(SHA, context()))
            self.assertEqual(4, api.call_count)
            self.assertTrue(all(call.args[0].startswith('repos/'+release.REPOSITORY+'/') for call in api.call_args_list))
        replies[-1] = {'total_count': 2, 'jobs': data['jobs']}
        with patch.object(release, 'api', side_effect=replies), self.assertRaises(ValueError):
            release.verify(SHA, context())

    def test_release_contains_runtime_and_sha_not_private_data_or_uploads(self):
        with tempfile.TemporaryDirectory() as directory:
            base = Path(directory); root = base/'source'; root.mkdir(); runtime_fixture(root)
            (root/'.env').write_text('synthetic-private')
            (root/'.git').mkdir(); (root/'node_modules').mkdir()
            (root/'database/private.sqlite').write_text('synthetic-private')
            (root/'public/hot').write_text('synthetic-dev-url')
            media = base/'media'; media.mkdir(); (media/'private.txt').write_text('synthetic-private')
            (root/'public/storage').symlink_to(media, target_is_directory=True)
            output = base/'release.tar.gz'; self.assertEqual(64, len(release.build(root, output, SHA)))
            with tarfile.open(output) as stream:
                names = stream.getnames()
                self.assertTrue(release.REQUIRED.issubset(names))
                self.assertEqual({'sha': SHA}, json.load(stream.extractfile('.ovh-release.json')))
                self.assertFalse(any('.env' in p or p.startswith(('.git', 'node_modules', 'public/storage', 'public/hot')) or p.endswith('.sqlite') for p in names))

    def test_release_rejects_links_nested_env_missing_runtime_and_overwrite(self):
        for case in ['link', 'env', 'missing', 'existing', 'inside', 'size']:
            with self.subTest(case=case), tempfile.TemporaryDirectory() as directory:
                base = Path(directory); root = base/'source'; root.mkdir(); runtime_fixture(root)
                output = base/'release.tar.gz'
                if case == 'link':
                    (root/'app/link').symlink_to(base/'unrelated-file')
                elif case == 'env':
                    (root/'app/.env').write_text('synthetic-private')
                elif case == 'missing':
                    (root/'vendor/autoload.php').unlink()
                elif case == 'existing':
                    output.write_bytes(b'keep')
                elif case == 'inside':
                    output = root/'release.tar.gz'
                if case == 'size':
                    with patch.object(release, 'MAX_EXPANDED', 64), self.assertRaises(ValueError):
                        release.build(root, output, SHA)
                else:
                    with self.assertRaises(ValueError):
                        release.build(root, output, SHA)
                if case == 'existing':
                    self.assertEqual(b'keep', output.read_bytes())
                else:
                    self.assertFalse(output.exists())


if __name__ == '__main__':
    unittest.main()
