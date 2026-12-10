"""Offline tests: synthetic settings and mocked gh only, never changes GitHub."""
import base64
import importlib.util
import json
from pathlib import Path
import subprocess
import unittest
from unittest.mock import patch

ROOT = Path(__file__).resolve().parents[1]
spec = importlib.util.spec_from_file_location('cutover', ROOT/'tools/check_cutover_readiness.py')
cutover = importlib.util.module_from_spec(spec); spec.loader.exec_module(cutover)


def protection():
    return {
        'enforce_admins': {'enabled': True},
        'required_status_checks': {'strict': True, 'checks': [{'context': 'tests-build', 'app_id': 15368}]},
        'required_pull_request_reviews': {'required_approving_review_count': 0, 'dismiss_stale_reviews': True,
            'require_code_owner_reviews': False, 'require_last_push_approval': False},
        'required_conversation_resolution': {'enabled': True},
        'allow_force_pushes': {'enabled': False}, 'allow_deletions': {'enabled': False},
    }


def environment():
    return {'can_admins_bypass': False,
        'deployment_branch_policy': {'custom_branch_policies': True, 'protected_branches': False},
        'protection_rules': [{'type': 'required_reviewers', 'prevent_self_review': False,
            'reviewers': [{'type': 'User', 'reviewer': {'login': 'owner'}}]}]}


class CutoverPolicyTest(unittest.TestCase):
    def test_main_keeps_pr_and_real_ci_app_required_with_owner_approved_optional_reviews(self):
        self.assertTrue(cutover.main_protected(protection()))
        for path, value in [
            (('enforce_admins', 'enabled'), False),
            (('required_status_checks', 'strict'), False),
            (('required_status_checks', 'checks'), [{'context': 'tests-build', 'app_id': -1}]),
            (('required_pull_request_reviews', 'required_approving_review_count'), 1),
            (('required_pull_request_reviews', 'dismiss_stale_reviews'), False),
            (('required_pull_request_reviews', 'require_code_owner_reviews'), True),
            (('required_pull_request_reviews', 'require_last_push_approval'), True),
            (('required_conversation_resolution', 'enabled'), False),
            (('allow_force_pushes', 'enabled'), True), (('allow_deletions', 'enabled'), True),
        ]:
            changed = protection(); changed[path[0]][path[1]] = value
            with self.subTest(path=path): self.assertFalse(cutover.main_protected(changed))
        self.assertFalse(cutover.main_protected({}))
        missing_pr_requirement = protection()
        missing_pr_requirement['required_pull_request_reviews'] = None
        self.assertFalse(cutover.main_protected(missing_pr_requirement))

    def test_environment_requires_owner_approved_single_operator_policy_and_only_main(self):
        policies = [{'name': 'main', 'type': 'branch'}]
        self.assertTrue(cutover.environment_protected(environment(), policies, 'owner'))
        for mutate in [
            lambda e: e.update(can_admins_bypass=True),
            lambda e: e.update(protection_rules=[]),
            lambda e: e['protection_rules'][0].update(prevent_self_review=True),
            lambda e: e['protection_rules'][0].pop('prevent_self_review'),
            lambda e: e['protection_rules'][0].update(reviewers=[]),
            lambda e: e['protection_rules'][0]['reviewers'][0]['reviewer'].update(login='other'),
            lambda e: e['deployment_branch_policy'].update(protected_branches=True),
        ]:
            changed = environment(); mutate(changed)
            self.assertFalse(cutover.environment_protected(changed, policies, 'owner'))
        for policies in [[], [{'name': '*', 'type': 'branch'}], [{'name': 'main', 'type': 'tag'}],
                         [{'name': 'main', 'type': 'branch'}, {'name': 'other', 'type': 'branch'}]]:
            self.assertFalse(cutover.environment_protected(environment(), policies, 'owner'))

    def test_all_statuses_and_pages_checked_and_unknown_inventory_is_not_idle(self):
        def pages(path, paginate):
            self.assertTrue(paginate)
            if 'status=queued&' in path:
                return [{'total_count': 2, 'workflow_runs': [{'id': 1, 'status': 'queued'}]},
                        {'total_count': 2, 'workflow_runs': [{'id': 2, 'status': 'queued'}]}]
            return [{'total_count': 0, 'workflow_runs': []}]
        with patch.object(cutover, 'read_api', side_effect=pages) as api:
            self.assertEqual([1, 2], cutover.active_runs('owner/legacy'))
            self.assertEqual(len(cutover.ACTIVE), api.call_count)
        for pages in [[], [{'total_count': 1, 'workflow_runs': []}],
                      [{'total_count': 1, 'workflow_runs': [{'id': 1, 'status': 'unknown'}]}]]:
            with patch.object(cutover, 'read_api', return_value=pages), self.assertRaises(ValueError):
                cutover.active_runs('owner/legacy')

    def test_only_get_requests_and_errors_never_echo_private_response(self):
        response = subprocess.CompletedProcess([], 0, '[{"total_count":0}]', '')
        with patch.object(cutover.subprocess, 'run', return_value=response) as run:
            cutover.read_api('repos/owner/legacy/actions/runs', True)
            self.assertEqual(['gh', 'api', '--method', 'GET', 'repos/owner/legacy/actions/runs',
                              '--paginate', '--slurp'], run.call_args.args[0])
        response = subprocess.CompletedProcess([], 1, 'synthetic-private-body', 'synthetic-private-error')
        with patch.object(cutover.subprocess, 'run', return_value=response), self.assertRaises(ValueError) as error:
            cutover.read_api('repos/owner/legacy')
        self.assertNotIn('synthetic-private', str(error.exception))

    def test_complete_github_observation_is_never_an_activation_permit(self):
        def api(path, paginate=False):
            if path.endswith('/git/ref/heads/main'): return {'object': {'sha': 'a'*40}}
            if '/contents/' in path:
                data = ('* @owner\n' if '/CODEOWNERS?' in path else
                        "    if: github.ref == 'refs/heads/main' && false\n" if '/deploy.yml?' in path else
                        'ACTIVATION_APPROVED = False\n')
                return {'content': base64.b64encode(data.encode()).decode()}
            if path.endswith('/branches/main/protection'): return protection()
            if path.endswith('/environments/ovh-production'): return environment()
            if '/deployment-branch-policies?' in path:
                return [{'branch_policies': [{'name': 'main', 'type': 'branch'}]}]
            if path.endswith('/actions/variables/SERATUS_DEPLOY_ENABLED'): return {'value': 'false'}
            raise AssertionError('Unexpected API request')
        with patch.object(cutover, 'read_api', side_effect=api), patch.object(cutover, 'active_runs', return_value=[]):
            result = cutover.observe('owner/legacy', 'owner')
        self.assertTrue(result['github_preflight_passed'])
        self.assertFalse(result['activation_authorized'])
        for value in ['true', '', None]:
            def enabled(path, paginate=False):
                return {'value': value} if path.endswith('/actions/variables/SERATUS_DEPLOY_ENABLED') else api(path, paginate)
            with patch.object(cutover, 'read_api', side_effect=enabled), patch.object(cutover, 'active_runs', return_value=[]):
                result = cutover.observe('owner/legacy', 'owner')
            self.assertFalse(result['checks']['legacy_source_fenced'])
            self.assertFalse(result['github_preflight_passed'])

    def test_public_files_include_code_owners_and_no_operational_metadata(self):
        spec = importlib.util.spec_from_file_location('manifest', ROOT/'tools/check_public_code.py')
        policy = importlib.util.module_from_spec(spec); spec.loader.exec_module(policy)
        paths = ['.github/CODEOWNERS', 'tools/check_cutover_readiness.py', 'docs/cutover-runbook.md']
        for path in paths: self.assertIn(path, policy.EXACT)
        selected, _, errors = policy.inspect(paths)
        self.assertFalse(errors); self.assertEqual(sorted(paths), selected)
        owners = (ROOT/'.github/CODEOWNERS').read_text()
        for path in ['/.github/', '/tools/', '/docs/cutover-runbook.md']:
            self.assertIn(path, owners)
        self.assertIn('both public deployment code locks must remain false',
                      (ROOT/'docs/cutover-runbook.md').read_text().lower())

    def test_legacy_must_be_different_and_canonical(self):
        self.assertEqual('owner/legacy', cutover.repository('owner/legacy'))
        for value in ['', cutover.REPOSITORY, cutover.REPOSITORY.upper(), 'owner/legacy?write=true', '../owner/repo']:
            with self.assertRaises(ValueError): cutover.repository(value)


if __name__ == '__main__':
    unittest.main()
