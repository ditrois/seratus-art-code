"""Read-only post-handover GitHub readiness. Never deploys or changes settings.

Run locally with an account that can READ the legacy repository's Actions
variable and both repositories' runs. Never give public test/build CI that token.
This is an observation, not an authorization or a cross-repository mutex.
"""
import argparse
import base64
import json
import re
import subprocess
from datetime import datetime, timezone

REPOSITORY = 'ditrois/seratus-art-code'
REPOSITORY_ID = 1489841338
REPOSITORY_NAMES = {REPOSITORY, 'ditrois/seratus-art'}
ACTIVE = ('queued', 'in_progress', 'waiting', 'pending', 'requested')


def read_api(path, paginate=False):
    args = ['gh', 'api', '--method', 'GET', path]
    if paginate:
        args += ['--paginate', '--slurp']
    result = subprocess.run(args, capture_output=True, text=True, timeout=90)
    if result.returncode:
        # gh's error/body may contain private details. Never echo either stream.
        raise ValueError('Required GitHub read unavailable; cannot assume safe')
    return json.loads(result.stdout)


def repository(value):
    if not re.fullmatch(r'[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+', value):
        raise ValueError('Expected an owner/repository name')
    if value.lower() == REPOSITORY.lower():
        raise ValueError('Legacy and new deployment sources must be different')
    return value


def active_runs(repo):
    runs = set()
    for status in ACTIVE:
        pages = read_api('repos/'+repo+'/actions/runs?status='+status+'&per_page=100', True)
        if (not pages or type(pages[0].get('total_count')) is not int
                or sum(len(page['workflow_runs']) for page in pages) != pages[0]['total_count']):
            raise ValueError('Incomplete active-run inventory; cannot assume drained')
        for page in pages:
            for run in page['workflow_runs']:
                if run.get('status') in ACTIVE:
                    runs.add(run['id'])
                elif run.get('status') != 'completed':
                    raise ValueError('Unknown run status; cannot assume drained')
    # Any active run is conservatively blocking; a legacy CI run may later deploy.
    return sorted(runs)


def main_protected(protection):
    checks = protection.get('required_status_checks') or {}
    reviews = protection.get('required_pull_request_reviews') or {}
    return all([
        protection.get('enforce_admins', {}).get('enabled') is True,
        checks.get('strict') is True,
        {'context': 'tests-build', 'app_id': 15368} in checks.get('checks', []),
        # Owner-approved policy: PRs and CI are mandatory, human approval is not.
        reviews.get('required_approving_review_count') == 0,
        reviews.get('dismiss_stale_reviews') is True,
        reviews.get('require_code_owner_reviews') is False,
        reviews.get('require_last_push_approval') is False,
        protection.get('required_conversation_resolution', {}).get('enabled') is True,
        protection.get('allow_force_pushes', {}).get('enabled') is False,
        protection.get('allow_deletions', {}).get('enabled') is False,
    ])


def environment_protected(environment, policies, approver):
    rules = [r for r in environment.get('protection_rules', []) if r.get('type') == 'required_reviewers']
    branch = environment.get('deployment_branch_policy') or {}
    return (
        environment.get('can_admins_bypass') is False
        and branch.get('custom_branch_policies') is True
        and branch.get('protected_branches') is False
        and len(policies) == 1 and policies[0].get('name') == 'main'
        and policies[0].get('type') == 'branch'
        # Explicit owner approval: matching successful main CI now authorizes release.
        and not rules
    )


def legacy_workflow_retired(legacy):
    """Accept an authoritative Actions-off policy, never an endpoint error.

    Deleted workflow filenames need not remain resolvable after docs-only cleanup.
    A readable repository-wide disabled policy is stronger than disabling one
    workflow. With Actions enabled, require complete inventory and the exact
    legacy deploy workflow to remain manually disabled.
    """
    repository(legacy)
    prefix = 'repos/'+legacy
    settings = read_api(prefix+'/actions/permissions')
    if type(settings.get('enabled')) is not bool:
        raise ValueError('Unknown legacy Actions policy; cannot assume retired')
    if settings['enabled'] is False:
        return True
    pages = read_api(prefix+'/actions/workflows?per_page=100', True)
    if (not pages or type(pages[0].get('total_count')) is not int
            or sum(len(page['workflows']) for page in pages) != pages[0]['total_count']):
        raise ValueError('Incomplete legacy workflow inventory; cannot assume retired')
    workflows = [w for page in pages for w in page['workflows']]
    if (any(type(w.get('id')) is not int or w['id'] <= 0 for w in workflows)
            or len({w['id'] for w in workflows}) != len(workflows)):
        raise ValueError('Invalid legacy workflow inventory; cannot assume retired')
    deploy = [w for w in workflows if w.get('path') == '.github/workflows/deploy-ovh.yml']
    return len(deploy) == 1 and deploy[0].get('state') == 'disabled_manually'


def observe(legacy, approver):
    repository(legacy)
    if not re.fullmatch(r'[A-Za-z0-9-]+', approver):
        raise ValueError('Expected a GitHub approver login')
    identity = read_api('repositories/'+str(REPOSITORY_ID))
    if (identity.get('id') != REPOSITORY_ID or identity.get('private') is not False
            or identity.get('full_name') not in REPOSITORY_NAMES):
        raise ValueError('Public code repository identity changed')
    current_repository = identity['full_name']
    legacy_identity = read_api('repos/'+legacy)
    if (type(legacy_identity.get('id')) is not int or legacy_identity['id'] == REPOSITORY_ID
            or legacy_identity.get('private') is not True):
        raise ValueError('Legacy source must remain a different private repository')
    prefix = 'repos/'+current_repository
    commit = read_api(prefix+'/git/ref/heads/main')['object']['sha']
    def source(path):
        data = read_api(prefix+'/contents/'+path+'?ref='+commit)
        return base64.b64decode(data['content'], validate=False).decode('utf-8')
    owners = source('.github/CODEOWNERS')
    workflow = source('.github/workflows/deploy.yml')
    helper = source('tools/seratus_release.py')
    protection = read_api(prefix+'/branches/main/protection')
    environment = read_api(prefix+'/environments/ovh-production')
    policies = [policy for page in read_api(prefix+'/environments/ovh-production/deployment-branch-policies?per_page=100', True)
                for policy in page['branch_policies']]
    old_value = read_api('repos/'+legacy+'/actions/variables/SERATUS_DEPLOY_ENABLED').get('value')
    old_runs, new_runs = active_runs(legacy), active_runs(current_repository)
    checks = {
        'main_protection': main_protected(protection),
        'code_owner_policy_on_main': any(line.split()[:1] == ['*'] and '@'+approver in line.split()[1:]
                                         for line in owners.splitlines()),
        'environment_protection': environment_protected(environment, policies, approver),
        'automatic_ci_completion_trigger': bool(re.search(r'^  workflow_run:\s*$', workflow, re.M))
            and 'github.event.workflow_run.conclusion == \'success\'' in workflow
            and 'github.event.workflow_run.event == \'push\'' in workflow
            and 'github.event.workflow_run.head_branch == \'main\'' in workflow
            and 'github.sha == github.event.workflow_run.head_sha' in workflow,
        'transport_approved_in_code': bool(re.search(r'^ACTIVATION_APPROVED = True\b', helper, re.M)),
        # Missing/unknown variable is NOT equivalent to a fenced old source.
        'legacy_source_fenced': old_value == 'false',
        'legacy_workflow_disabled': legacy_workflow_retired(legacy),
        'legacy_runs_drained': not old_runs,
        'new_runs_drained': not new_runs,
    }
    return {
        'checked_at_utc': datetime.now(timezone.utc).isoformat(),
        'read_only': True, 'main_commit': commit, 'checks': checks,
        'github_preflight_passed': all(checks.values()),
        'activation_authorized': False,
        'active_legacy_run_ids': old_runs, 'active_new_run_ids': new_runs,
        'still_required': ['Fresh server idle/lock/state and independent backup verification',
                           'Staff acceptance and recovery/onboarding sign-off',
                           'Inspect live release/health and natural cron evidence'],
    }


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--legacy-repository', required=True)
    parser.add_argument('--approver', required=True)
    args = parser.parse_args()
    try:
        result = observe(args.legacy_repository, args.approver)
    except (ValueError, KeyError, TypeError, OSError, subprocess.TimeoutExpired):
        print(json.dumps({'read_only': True, 'github_preflight_passed': False,
                          'activation_authorized': False,
                          'reason': 'Required evidence missing or unavailable; do not deploy or change source fences'}))
        return 1
    print(json.dumps(result, indent=2))
    return 0 if result['github_preflight_passed'] else 1


if __name__ == '__main__':
    raise SystemExit(main())
