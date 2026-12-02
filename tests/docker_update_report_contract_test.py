from __future__ import annotations

import json
import sys
import tempfile
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

from docker.ops.services.crm import redact_report_text, write_update_report


def main() -> None:
    assert redact_report_text('APP_CRYPTO_KEY=super-secret-value', {'APP_CRYPTO_KEY': 'super-secret-value'}) == 'APP_CRYPTO_KEY=[REDACTED]'
    with tempfile.TemporaryDirectory() as tmp:
        base_dir = Path(tmp)
        tenant_dir = base_dir / 'inteligenciasevilla'
        tenant_dir.mkdir()
        report_path = write_update_report(
            base_dir,
            'latest-test',
            [tenant_dir],
            0,
            1,
            [('inteligenciasevilla', 'migraciones core+módulos: Duplicate column name department')],
            [{
                'tenant': 'inteligenciasevilla',
                'status': 'FAIL',
                'phases': [{
                    'name': 'Migraciones core+módulos',
                    'status': 'FAIL',
                    'duration_ms': 123,
                    'detail': 'Exit: 2\nSTDERR: Duplicate column name department',
                }],
                'runtime': {
                    'container_id': 'container-id',
                    'state': 'running',
                    'health': 'healthy',
                    'migration_failures': {'core': [{'migration': '000140', 'status': 'failed'}]},
                    'compose_ps': 'app running',
                    'docker_logs': '2026-08-09T00:00:00Z php migration error',
                },
            }],
        )
        payload = json.loads(report_path.with_suffix('.json').read_text(encoding='utf-8'))
        markdown = report_path.read_text(encoding='utf-8')
        assert payload['tenants'][0]['runtime']['migration_failures']['core'][0]['migration'] == '000140'
        assert 'Duplicate column name department' in markdown
        assert 'docker logs --timestamps --tail 200' in markdown
        assert report_path.with_suffix('.json').exists()
    print('docker_update_report_contract_test: OK')


if __name__ == '__main__':
    main()
