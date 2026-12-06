import importlib.util
from pathlib import Path
import tempfile
import unittest

spec = importlib.util.spec_from_file_location('cve_check', Path(__file__).resolve().parents[1] / 'check-cve-build-dependencies.py')
check = importlib.util.module_from_spec(spec)
spec.loader.exec_module(check)


class ReportedCveTest(unittest.TestCase):
    def test_reported_versions_are_rejected(self):
        for name, version, cve in [('lodash', '4.17.21', 'CVE-2026-4800'), ('ws', '7.5.9', 'CVE-2024-37890'), ('rollup', '3.10.1', 'CVE-2024-47068')]:
            self.assertEqual(check.advisory(name, version), cve)

    def test_patched_floors_and_other_ws_rollup_branches(self):
        for name, version in [('lodash', '4.18.0'), ('ws', '7.5.10'), ('ws', '8.17.1'), ('rollup', '3.29.5'), ('rollup', '4.22.4')]:
            self.assertIsNone(check.advisory(name, version))
        for name, version in [('ws', '8.17.0'), ('rollup', '4.22.3'), ('rollup', '2.79.1')]:
            self.assertIsNotNone(check.advisory(name, version))

    def test_pnpm_package_records_not_importer_versions(self):
        with tempfile.TemporaryDirectory() as tmp:
            path = Path(tmp) / 'pnpm-lock.yaml'
            path.write_text("lockfileVersion: '6.0'\npackages:\n  /lodash@4.17.21:\n    dev: true\n  /ws@7.5.10:\n  /rollup@3.29.5:\n  /@types/ws@7.4.7:\n")
            self.assertEqual(check.entries(path), [('lodash', '4.17.21'), ('ws', '7.5.10'), ('rollup', '3.29.5')])

    def test_yarn_grouped_selectors_and_unrelated_packages(self):
        with tempfile.TemporaryDirectory() as tmp:
            path = Path(tmp) / 'yarn.lock'
            path.write_text('# yarn lockfile v1\n\nlodash@^4.17.15, lodash@^4.17.21:\n  version "4.18.1"\n\nlodash.debounce@^4.0.8:\n  version "4.0.8"\n\nws@^8.20.0:\n  version "8.23.0"\n')
            self.assertEqual(set(check.entries(path)), {('lodash', '4.18.1'), ('ws', '8.23.0')})
