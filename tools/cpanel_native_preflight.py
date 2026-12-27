"""Authenticated source inspection for safe native retry (no build or source DDL)."""
from pathlib import Path
import re
import subprocess

from tools.migration_inspect import inspect_migrations, migration_manifest
from tools.repair_php_deployment import DeploymentConfig, DeploymentFailure

HOME = '/home/archite4'
DOCUMENT_ROOT = HOME + '/public_html/php.architex.co.za'
RUNTIME_ROOT = HOME + '/public_html/.a777-runtime-active'
TARGET_URL = 'https://php.architex.co.za'
DATABASE = 'archite4_dev_rel1'
# Live ledger: on 2026-12-25 archite4_dev_rel1 had 69 applied up to 0070; the
# approved PR #93 live deploy that day then ran 0071-0074, so live holds 73 up to
# 0074_verification_revocation. The repo now has 74, so 1 is pending (0075).
# The deploy-time check still compares these with the live ledger's own
# pendingCount and refuses on any mismatch. Update both numbers with evidence
# from the live ledger whenever migrations are added or live is migrated.
EXPECTED_MANIFEST_COUNT = 74
EXPECTED_PENDING_COUNT = 1


def require(condition):
    if not condition:
        raise DeploymentFailure('Independent read-only source preflight refused.')


def readonly_source_preflight(source):
    """Capture the approved checkout, not caller-supplied JSON attestations.

    inspect_migrations returns only after its authenticated helper identity/cleanup
    and absence readback succeed. Exceptions must propagate before native build.
    """
    source = Path(source).resolve()

    def inspect(client, expected, config_sha):
        require(isinstance(expected, str) and re.fullmatch(r'[a-f0-9]{40}', expected))
        require(isinstance(config_sha, str) and re.fullmatch(r'[a-f0-9]{64}', config_sha))

        def clean_checkout():
            def git(*args):
                return subprocess.check_output(
                    ['git', '-C', str(source), *args], stderr=subprocess.DEVNULL
                ).decode('ascii').strip()
            require(Path(git('rev-parse', '--show-toplevel')).resolve() == source)
            require(git('rev-parse', 'HEAD') == expected)
            require(git('status', '--porcelain', '--untracked-files=all') == '')

        clean_checkout()  # Before any helper upload.
        manifest = migration_manifest(source / 'app/database/migrations')
        require(len(manifest) == EXPECTED_MANIFEST_COUNT)
        pending = sorted(manifest)[-EXPECTED_PENDING_COUNT:]
        config = DeploymentConfig(
            release=source / 'app', target_url=TARGET_URL,
            document_root=DOCUMENT_ROOT, account_home=HOME,
        )
        result = inspect_migrations(config, client, database=DATABASE)
        require(isinstance(result, dict))
        identity = result.get('databaseIdentity')
        require(isinstance(identity, dict))
        require(all(identity.get(k) == v for k, v in {
            'database': DATABASE, 'runtimeConfigSha256': config_sha,
            'runtimeRoot': RUNTIME_ROOT, 'accountHome': HOME,
            'authenticatedAccount': 'archite4', 'targetUrl': TARGET_URL,
            'documentRoot': DOCUMENT_ROOT, 'inventorySource': 'UAPI Mysql/list_databases',
        }.items()))
        require(identity.get('independentlyConfirmed') is True)
        require(result.get('targetDatabaseMatches') is True)
        require(result.get('ledgerExists') is True and result.get('ledgerChecksumsMatch') is True)
        require(result.get('ddlAuthorized') is False)
        require(type(result.get('pendingCount')) is int and result['pendingCount'] == EXPECTED_PENDING_COUNT)
        require(result.get('pendingVersions') == pending)
        clean_checkout()
        require(migration_manifest(source / 'app/database/migrations') == manifest)
        return {'commit': expected, 'runtimeConfigSha256': config_sha,
                'sourceDatabase': DATABASE, 'readOnly': True,
                'sourceDatabaseDdlTouched': False, 'pendingMigrationCount': EXPECTED_PENDING_COUNT}

    return inspect
