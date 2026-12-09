"""Contract for the reviewed inactive/public workflow; no remote services used."""
import copy
import json
from pathlib import Path
import re
import subprocess
import tempfile
import unittest
from unittest.mock import patch

ROOT = Path(__file__).resolve().parents[1]
TEMPLATE = ROOT/'docs/public-ci.yml.example'
WORKFLOW = ROOT/'.github/workflows/ci.yml'
ACTIONS = {
    'actions/checkout@11d5960a326750d5838078e36cf38b85af677262',
    'shivammathur/setup-php@eb7c497e18156a6bbabfef1d3a82760b9eda3962',
    'actions/setup-node@49933ea5288caeca8642d1e84afbd3f7d6820020',
    'ruby/setup-ruby@7eaac3fe3108dfb746bef3a3c1a21344d57923c7',
}
RUNS = {
    'mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions storage/framework/testing storage/framework/views storage/logs',
    'composer install --no-interaction --prefer-dist --no-scripts --no-plugins\nnpm ci --ignore-scripts',
    "composer validate --strict --no-check-publish --no-plugins --no-scripts\npython3 tools/check_public_code.py\npython3 -m unittest discover -s tests -p 'public_*_test.py'",
    'npm run test:coverage\nnpm run test:ui',
    'npm run build',
    'composer test:coverage',
    'test -s public/build/assets/third-party-licenses.md\ntest -s public/build/assets/seratus-notices.txt\ntest -s bootstrap/ssr/assets/third-party-licenses.md\ntest -s bootstrap/ssr/assets/seratus-notices.txt',
}


def read_workflow():
    path = TEMPLATE if TEMPLATE.is_file() else WORKFLOW
    # Ruby's standard YAML parser is also used by the existing private CI.
    result = subprocess.check_output(['ruby', '-ryaml', '-rjson', '-e',
        'puts JSON.generate(YAML.safe_load(File.read(ARGV[0]), aliases: false))', str(path)])
    data = json.loads(result)
    if 'true' in data:  # Ruby YAML 1.1 parses the unquoted key "on" as boolean.
        data['on'] = data.pop('true')
    return data


def validate(data):
    errors = []
    def require(ok, message):
        if not ok:
            errors.append(message)
    require(set(data) == {'name', 'on', 'permissions', 'concurrency', 'jobs'}, 'Unexpected top-level configuration')
    require(data.get('on') == {'pull_request': None, 'push': {'branches': ['main']}}, 'Only PR and main push events allowed')
    require(data.get('permissions') == {'contents': 'read'}, 'Checkout must be read-only')
    require(data.get('concurrency') == {'group': 'public-ci-${{ github.workflow }}-${{ github.event.pull_request.number || github.ref }}', 'cancel-in-progress': True}, 'Bounded concurrency required')
    require(set(data.get('jobs', {})) == {'tests-build'}, 'Only one test/build job allowed')
    job = data.get('jobs', {}).get('tests-build', {})
    require(set(job) == {'if', 'runs-on', 'timeout-minutes', 'env', 'steps'}, 'Unexpected job configuration')
    require(job.get('if') == "github.repository == 'ditrois/seratus-art-code' && github.event.repository.private == false", 'Public candidate repository guard required')
    require(job.get('runs-on') == 'ubuntu-latest', 'Only GitHub-hosted Ubuntu allowed')
    require(job.get('timeout-minutes') == 15, 'Bounded test runtime required')
    require(job.get('env') == {
        'APP_ENV': 'testing', 'APP_DEBUG': 'false', 'DB_CONNECTION': 'sqlite', 'DB_DATABASE': ':memory:',
        'CACHE_STORE': 'array', 'CACHE_DRIVER': 'array', 'SESSION_DRIVER': 'array', 'QUEUE_CONNECTION': 'sync',
        'MAIL_MAILER': 'array', 'SERATUS_INTEGRATIONS_ENABLED': 'false', 'SERATUS_ANALYTICS_ENABLED': 'false',
        'SERATUS_ANALYTICS_MEASUREMENT_ID': '', 'INERTIA_SSR_ENABLED': 'false',
    }, 'Only synthetic offline application configuration allowed')
    actions, runs = [], []
    for step in job.get('steps', []):
        if 'uses' in step:
            require(set(step) == {'name', 'uses', 'with'}, 'Unexpected action options')
            actions.append(step['uses'])
            options = {
                'actions/checkout': {'persist-credentials': False},
                'shivammathur/setup-php': {'php-version': '8.5', 'extensions': 'pdo_sqlite, dom, xml, xmlwriter, mbstring, zip', 'coverage': 'pcov'},
                'actions/setup-node': {'node-version': '22'},
                'ruby/setup-ruby': {'ruby-version': '3.4'},
            }
            require(step.get('with') == options.get(step['uses'].partition('@')[0]), 'Unexpected action inputs')
        else:
            require(set(step) == {'name', 'run'}, 'Unexpected script options')
            runs.append(step.get('run', '').strip())
    require(set(actions) == ACTIONS and len(actions) == len(ACTIONS), 'Only reviewed immutable actions allowed')
    require(set(runs) == RUNS and len(runs) == len(RUNS), 'Only reviewed local test/build commands allowed')
    require(not re.search(r'secrets\s*\.|secrets\s*\[', json.dumps(data), re.I), 'No configured project secrets allowed')
    # Sequence is intentional: installation precedes tests; builds precede notice checks.
    require([step.get('uses', step.get('run', '').strip()) for step in job.get('steps', [])] == [
        'actions/checkout@11d5960a326750d5838078e36cf38b85af677262',
        'shivammathur/setup-php@eb7c497e18156a6bbabfef1d3a82760b9eda3962',
        'actions/setup-node@49933ea5288caeca8642d1e84afbd3f7d6820020',
        'ruby/setup-ruby@7eaac3fe3108dfb746bef3a3c1a21344d57923c7',
        *[next(run for run in RUNS if run.startswith(prefix)) for prefix in [
            'mkdir ', 'composer install ', 'composer validate ', 'npm run test:coverage', 'npm run build',
            'composer test:coverage', 'test -s public/']],
    ], 'Reviewed execution order required')
    return errors


class PublicCiPolicyTest(unittest.TestCase):
    def test_reviewed_workflow(self):
        self.assertEqual([], validate(read_workflow()))

    def test_mapped_public_workflow_without_private_template(self):
        source = TEMPLATE if TEMPLATE.is_file() else WORKFLOW
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory); mapped = root/'ci.yml'
            mapped.write_bytes(source.read_bytes())
            with patch.dict(globals(), {'TEMPLATE': root/'not-present.example', 'WORKFLOW': mapped}):
                self.assertEqual([], validate(read_workflow()))

    def test_dangerous_workflow_changes_fail_closed(self):
        cases = [
            lambda d: d['on'].update({'pull_request_target': None}),
            lambda d: d['on'].update({'schedule': [{'cron': '* * * * *'}]}),
            lambda d: d['permissions'].update({'contents': 'write'}),
            lambda d: d['jobs']['tests-build'].update({'runs-on': 'self-hosted'}),
            lambda d: d['jobs']['tests-build'].update({'environment': 'production'}),
            lambda d: d['jobs']['tests-build']['env'].update({'OVH_KEY': '${{ secrets.OVH_DEPLOY_SSH_KEY }}'}),
            lambda d: d['jobs']['tests-build']['env'].update({'SERATUS_INTEGRATIONS_ENABLED': 'true'}),
            lambda d: d['jobs']['tests-build']['steps'][0]['with'].update({'persist-credentials': True}),
            lambda d: d['jobs']['tests-build']['steps'][0].update({'uses': 'actions/checkout@v4'}),
            lambda d: d['jobs']['tests-build']['steps'].append({'name': 'unexpected', 'run': 'php artisan schedule:run'}),
            lambda d: d['jobs']['tests-build']['steps'].append({'name': 'unexpected', 'uses': 'actions/upload-artifact@v4', 'with': {'path': '.'}}),
            lambda d: d['jobs']['tests-build']['steps'].reverse(),
        ]
        for mutate in cases:
            with self.subTest(case=cases.index(mutate)):
                data = copy.deepcopy(read_workflow()); mutate(data)
                self.assertTrue(validate(data))


if __name__ == '__main__':
    unittest.main()
