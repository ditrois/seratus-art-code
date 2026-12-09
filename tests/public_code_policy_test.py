import importlib.util
from pathlib import Path
import tempfile
import unittest

spec = importlib.util.spec_from_file_location('public_policy', Path(__file__).resolve().parents[1]/'tools/check_public_code.py')
policy = importlib.util.module_from_spec(spec)
spec.loader.exec_module(policy)


class PublicCodePolicyTest(unittest.TestCase):
    def test_noncanonical_paths_and_symlinks_fail_closed(self):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory); (root/'app').mkdir()
            (root/'app/link.php').symlink_to('/nonexistent-synthetic-target')
            (root/'internal').mkdir(); (root/'internal/file.php').write_text('synthetic data')
            (root/'app/linked-dir').symlink_to(root/'internal', target_is_directory=True)
            for path in ['../outside.php', '/outside.php', 'app/../outside.php', 'app//test.php', 'app/./test.php', 'app\\test.php', 'app/link.php', 'app/linked-dir/file.php']:
                selected, _, errors = policy.inspect([path], root)
                self.assertFalse(selected)
                self.assertTrue(errors, path)

    def test_only_reviewed_ci_and_readme_are_mapped(self):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory); (root/'docs').mkdir()
            for path in ['README.md', 'docs/public-ci.yml.example', 'docs/public-code-README.md']:
                (root/path).write_text('synthetic mapping test')
            selected, _, errors = policy.inspect(['README.md', 'docs/public-ci.yml.example', 'docs/public-code-README.md', '.github/workflows/deploy-ovh.yml'], root)
        self.assertFalse(errors)
        mapping = policy.candidate_mapping(selected)
        self.assertEqual('docs/public-ci.yml.example', mapping['.github/workflows/ci.yml'])
        self.assertEqual('docs/public-code-README.md', mapping['README.md'])
        self.assertEqual(['.github/workflows/ci.yml'], [p for p in mapping if p.startswith('.github/')])
        self.assertNotIn('docs/public-ci.yml.example', mapping)

    def test_runtime_placeholders_are_reviewed_and_never_include_data(self):
        selected, _, errors = policy.inspect(policy.PLACEHOLDERS)
        self.assertFalse(errors)
        self.assertEqual(sorted(policy.PLACEHOLDERS), selected)
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory); (root/'storage/logs').mkdir(parents=True)
            (root/'storage/logs/.gitignore').write_text('synthetic unreviewed content')
            selected, _, errors = policy.inspect(['storage/logs/.gitignore'], root)
            self.assertFalse(selected)
            self.assertTrue(errors)

    def test_private_files_and_compiled_assets_fail_closed(self):
        for path in ['env', '.env.local', 'github-recovery-codes.txt', 'db.sql', 'data.csv', 'app.zip', 'laravel.log', 'public/adminer.php', 'public/build/manifest.json', 'storage/file.txt']:
            self.assertTrue(policy.forbidden(path), path)

    def test_only_hash_reviewed_synthetic_csv_is_allowed(self):
        self.assertFalse(policy.forbidden('tests/Fixtures/operations.csv'))
        self.assertTrue(policy.forbidden('tests/Fixtures/new-customer-data.csv'))
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            file = root/'tests/Fixtures/operations.csv'; file.parent.mkdir(parents=True)
            file.write_text('changed fixture')
            selected, _, errors = policy.inspect(['tests/Fixtures/operations.csv'], root)
            self.assertFalse(selected)
            self.assertTrue(errors)

    def test_no_private_operations_or_images_are_selected(self):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            selected, excluded, errors = policy.inspect(['ops/ovh/deploy.py', '.github/workflows/deploy-ovh.yml', 'public/favicon.png'], root)
            self.assertEqual([], selected)
            self.assertEqual(3, len(excluded))
            self.assertFalse(errors)

    def test_nonempty_example_secret_is_rejected_without_echoing_value(self):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            (root/'.env.example').write_text('APP_KEY=synthetic-not-for-publication\n')
            _, _, errors = policy.inspect(['.env.example'], root)
            self.assertTrue(errors)
            self.assertNotIn('synthetic-not-for-publication', str(errors))

    def test_modified_favicon_requires_new_artwork_review(self):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory); (root/'public').mkdir()
            (root/'public/favicon.svg').write_text('<svg/>')
            selected, _, errors = policy.inspect(['public/favicon.svg'], root)
            self.assertFalse(selected)
            self.assertTrue(errors)

    def test_hardcoded_live_identifiers_and_legacy_artwork_are_rejected(self):
        for text in ['G-SYNTHETIC01', 'M305.8 81.125', 'M687.3279,276.08691', '270.75986']:
            with tempfile.TemporaryDirectory() as directory:
                root = Path(directory); (root/'resources').mkdir()
                (root/'resources/test.txt').write_text(text)
                _, _, errors = policy.inspect(['resources/test.txt'], root)
                self.assertTrue(errors)

    def test_license_texts_and_reviewed_original_brand_are_selected(self):
        paths = ['LICENSE', 'THIRD_PARTY_NOTICES.md', 'licenses/heroicons-MIT.txt', 'licenses/headlessui-MIT.txt', 'public/favicon.svg']
        selected, _, errors = policy.inspect(paths)
        self.assertFalse(errors)
        self.assertEqual(sorted(paths), selected)


if __name__ == '__main__':
    unittest.main()
